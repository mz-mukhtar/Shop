<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Services\CatalogCsv;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class CatalogConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Catalog races require independent MariaDB processes.');
        }
        Artisan::call('migrate:fresh', ['--force' => true, '--no-interaction' => true]);
    }

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false;
        RefreshDatabaseState::$inMemoryConnections = [];
        parent::tearDown();
    }

    /** @param list<array<string,mixed>> $inputs @return list<array<string,mixed>> */
    private function race(array $inputs): array
    {
        $start = storage_path('catalog-start-'.bin2hex(random_bytes(8)));
        $workers = [];
        $readyFiles = [];
        foreach ($inputs as $i => $input) {
            $ready = $start.'.ready-'.$i;
            $readyFiles[] = $ready;
            $worker = new Process([PHP_BINARY, base_path('tests/fixtures/catalog-worker.php')], base_path());
            $worker->setInput(json_encode($input + compact('ready', 'start'), JSON_THROW_ON_ERROR));
            $worker->setTimeout(25);
            $worker->start();
            $workers[] = $worker;
        }
        try {
            $deadline = microtime(true) + 20;
            while (count(array_filter($readyFiles, 'is_file')) !== count($inputs)) {
                if (microtime(true) > $deadline) {
                    throw new \RuntimeException('Catalog workers did not reach barrier.');
                }usleep(1000);
                clearstatcache();
            }touch($start);
            $results = [];
            foreach ($workers as $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
                $result = json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR);
                $this->assertNull($result['context']);
                $results[] = $result;
            }

            return $results;
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }foreach ([$start, ...$readyFiles] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }

    private function owner(int $limit = 1): User
    {
        $owner = User::factory()->owner()->create();
        $snapshot = $owner->tenant->plan_snapshot_json;
        $snapshot['max_products'] = $limit;
        $owner->tenant->forceFill(['plan_snapshot_json' => $snapshot])->save();

        return $owner;
    }

    private function payload(string $sku): array
    {
        return ['name' => 'Concurrent product', 'sku' => $sku, 'barcode' => null, 'category_id' => null, 'unit' => 'pcs', 'selling_price' => '12.34'];
    }

    public function test_two_creates_cannot_exceed_the_final_product_slot(): void
    {
        $owner = $this->owner();
        $results = $this->race([['action' => 'create', 'actor' => $owner->id, 'payload' => $this->payload('FIRST')], ['action' => 'create', 'actor' => $owner->id, 'payload' => $this->payload('SECOND')]]);
        $this->assertCount(1, array_filter($results, fn ($r) => $r['ok']));
        $this->assertDatabaseCount('products', 1);
    }

    public function test_concurrent_duplicate_sku_submissions_create_one_product(): void
    {
        $owner = $this->owner(10);
        $input = ['action' => 'create', 'actor' => $owner->id, 'payload' => $this->payload('DUPLICATE')];
        $results = $this->race([$input, $input]);
        $this->assertCount(1, array_filter($results, fn ($r) => $r['ok']));
        $this->assertDatabaseCount('products', 1);
    }

    public function test_import_and_manual_creation_share_the_same_capacity_lock(): void
    {
        $owner = $this->owner();
        $file = UploadedFile::fake()->createWithContent('catalog.csv', implode(',', CatalogCsv::HEADERS)."\nIMPORT,,,Imported,,pcs,12.34\n");
        $preview = app(TenantContext::class)->runForUser($owner, fn () => app(CatalogCsv::class)->preview($owner, $file));
        $results = $this->race([['action' => 'import', 'actor' => $owner->id, 'preview' => $preview], ['action' => 'create', 'actor' => $owner->id, 'payload' => $this->payload('MANUAL')]]);
        $this->assertCount(1, array_filter($results, fn ($r) => $r['ok']));
        $this->assertDatabaseCount('products', 1);
    }

    public function test_concurrent_archive_and_publication_reject_the_stale_version(): void
    {
        $owner = $this->owner();
        $product = app(TenantContext::class)->runForUser($owner, fn () => Product::factory()->unpublished()->create());
        $results = $this->race([['action' => 'archive', 'actor' => $owner->id, 'product' => $product->id], ['action' => 'edit', 'actor' => $owner->id, 'product' => $product->id, 'payload' => $this->payload($product->sku) + ['lock_version' => 1, 'is_published_publicly' => true]]]);
        $this->assertCount(1, array_filter($results, fn ($r) => $r['ok']));
        $row = DB::table('products')->sole();
        $this->assertSame(2, (int) $row->lock_version);
        $this->assertFalse($row->archived_at !== null && (bool) $row->is_published_publicly);
    }

    public function test_concurrent_imports_cannot_consume_the_same_remaining_capacity(): void
    {
        $owner = $this->owner();
        $ids = [];
        foreach (['FIRST', 'SECOND'] as $sku) {
            $file = UploadedFile::fake()->createWithContent('catalog.csv', implode(',', CatalogCsv::HEADERS)."\n".$sku.",,,Imported,,pcs,12.34\n");
            $ids[] = app(TenantContext::class)->runForUser($owner, fn () => app(CatalogCsv::class)->preview($owner, $file));
        }
        $results = $this->race(array_map(fn (int $id): array => ['action' => 'import', 'actor' => $owner->id, 'preview' => $id], $ids));
        $this->assertCount(1, array_filter($results, fn (array $result): bool => $result['ok']));
        $this->assertDatabaseCount('products', 1);
        $this->assertSame(1, DB::table('catalog_imports')->where('status', 'committed')->count());
    }
}
