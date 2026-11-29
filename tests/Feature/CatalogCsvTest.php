<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\CatalogCsv;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CatalogCsvTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function signIn(?User $actor = null): User
    {
        $actor ??= User::factory()->owner()->create();
        $this->withSession(['auth_version' => $actor->session_version])->actingAs($actor);

        return $actor;
    }

    private function file(array $rows = [], ?array $headers = null): UploadedFile
    {
        $stream = fopen('php://temp', 'w+');
        fputcsv($stream, $headers ?? CatalogCsv::HEADERS, ',', '"', '');
        foreach ($rows ?: [['IMPORT-1', '', '', 'Imported coffee', 'Description', 'pcs', '12.34']] as $row) {
            fputcsv($stream, $row, ',', '"', '');
        }
        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);

        return UploadedFile::fake()->createWithContent('catalog.csv', $contents);
    }

    private function preview(UploadedFile $file): int
    {
        $this->post('/shop/catalog-imports/preview', ['file' => $file])->assertRedirect();

        return DB::table('catalog_imports')->latest('id')->value('id');
    }

    public function test_preview_confirmation_and_commit_are_atomic_single_use_and_create_only_unpublished_metadata(): void
    {
        $actor = $this->signIn();
        $id = $this->preview($this->file());
        $this->assertDatabaseCount('products', 0);
        $this->get('/shop/catalog-imports?preview='.$id)->assertInertia(fn (Assert $page) => $page->component('Shop/CatalogImport')->where('preview.status', 'preview')->has('preview.rows', 1)->has('preview.errors', 0));
        $this->postJson('/shop/catalog-imports/'.$id.'/commit', ['confirm' => false])->assertUnprocessable();
        $this->post('/shop/catalog-imports/'.$id.'/commit', ['confirm' => true])->assertRedirect();
        $this->post('/shop/catalog-imports/'.$id.'/commit', ['confirm' => true])->assertRedirect();
        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseHas('products', ['tenant_id' => $actor->tenant_id, 'sku' => 'IMPORT-1', 'is_published_publicly' => false]);
        $this->assertDatabaseCount('inventory_batch_items', 0);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseHas('catalog_imports', ['id' => $id, 'status' => 'committed']);
    }

    public function test_invalid_headers_utf8_nul_size_and_empty_csv_are_rejected(): void
    {
        $this->signIn();
        foreach ([$this->file(headers: ['tenant_id', 'purchase_cost']), UploadedFile::fake()->createWithContent('invalid.csv', "\xff\x00"), UploadedFile::fake()->create('large.csv', 2049), UploadedFile::fake()->createWithContent('empty.csv', implode(',', CatalogCsv::HEADERS)."\n")] as $file) {
            $this->postJson('/shop/catalog-imports/preview', ['file' => $file])->assertUnprocessable();
        }
        $this->assertDatabaseCount('catalog_imports', 0);
    }

    public function test_duplicate_rows_invalid_prices_cross_tenant_category_are_reported_without_creating_products(): void
    {
        $other = User::factory()->owner()->create();
        $category = app(TenantContext::class)->runForUser($other, fn () => Category::factory()->create());
        $this->signIn();
        $id = $this->preview($this->file([
            ['DUP', '', '', 'One', '', 'pcs', '1.00'], ['dup', '', '', 'Two', '', 'pcs', '1.00'],
            ['OTHER', '', $category->slug, 'Foreign category', '', 'pcs', '1.00'], ['PRICE', '', '', 'Invalid price', '', 'pcs', '1.001'],
        ]));
        $this->get('/shop/catalog-imports?preview='.$id)->assertInertia(fn (Assert $page) => $page->has('preview.errors', 3));
        $this->postJson('/shop/catalog-imports/'.$id.'/commit', ['confirm' => true])->assertConflict();
        $this->assertDatabaseCount('products', 0);
    }

    public function test_commit_revalidates_quota_identifiers_category_and_rolls_back_all_rows_on_late_conflict(): void
    {
        $actor = $this->signIn();
        $id = $this->preview($this->file([['FIRST', '', '', 'First', '', 'pcs', '1.00'], ['SECOND', '', '', 'Second', '', 'pcs', '1.00']]));
        app(TenantContext::class)->runForUser($actor, fn () => Product::factory()->create(['sku' => 'SECOND', 'barcode' => null, 'category_id' => null]));
        $this->postJson('/shop/catalog-imports/'.$id.'/commit', ['confirm' => true])->assertUnprocessable();
        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseMissing('products', ['sku' => 'FIRST']);
        $this->assertDatabaseHas('catalog_imports', ['id' => $id, 'status' => 'preview']);
        $snapshot = $actor->tenant->plan_snapshot_json;
        $snapshot['max_products'] = 1;
        $actor->tenant->forceFill(['plan_snapshot_json' => $snapshot])->save();
        $this->postJson('/shop/catalog-imports/'.$id.'/commit', ['confirm' => true])->assertConflict();
    }

    public function test_preview_expires_and_is_bound_to_tenant_actor_and_session_version(): void
    {
        $actor = $this->signIn();
        $id = $this->preview($this->file());
        $other = User::factory()->owner()->create();
        $this->signIn($other);
        $this->get('/shop/catalog-imports?preview='.$id)->assertNotFound();
        $this->postJson('/shop/catalog-imports/'.$id.'/commit', ['confirm' => true])->assertNotFound();
        $this->signIn($actor);
        DB::table('catalog_imports')->where('id', $id)->update(['session_version' => 999]);
        $this->get('/shop/catalog-imports?preview='.$id)->assertForbidden();
        DB::table('catalog_imports')->where('id', $id)->update(['session_version' => $actor->session_version, 'expires_at' => now()->subSecond()]);
        $this->postJson('/shop/catalog-imports/'.$id.'/commit', ['confirm' => true])->assertConflict();
    }

    public function test_export_stream_survives_context_cleanup_and_escapes_formula_injection_without_private_fields(): void
    {
        $actor = $this->signIn();
        app(TenantContext::class)->runForUser($actor, fn () => Product::factory()->create(['sku' => 'SAFE', 'barcode' => null, 'name' => '=HYPERLINK("danger")', 'description' => " \t@SUM(1)", 'category_id' => null, 'parameters_json' => ['purchase_cost' => 'secret']]));
        $other = User::factory()->owner()->create();
        app(TenantContext::class)->runForUser($other, fn () => Product::factory()->create(['name' => 'FOREIGN SECRET']));
        $response = $this->get('/shop/catalog-imports/export')->assertOk();
        $body = $response->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $body);
        $this->assertStringContainsString("' \t@SUM", $body);
        $this->assertStringNotContainsString('purchase_cost', $body);
        $this->assertStringNotContainsString('FOREIGN SECRET', $body);
        $this->assertStringNotContainsString('tenant_id', $body);
        $this->assertNull(app(TenantContext::class)->get());
        $this->get('/shop/catalog-imports/template')->assertOk();
        $cashier = User::factory()->create(['tenant_id' => $actor->tenant_id, 'role' => 'cashier']);
        $this->signIn($cashier);
        $this->get('/shop/catalog-imports')->assertForbidden();
        $this->get('/shop/catalog-imports/export')->assertForbidden();
    }

    public function test_category_archival_after_preview_and_row_limit_reject_import_safely(): void
    {
        $owner = $this->signIn();
        $category = app(TenantContext::class)->runForUser($owner, fn () => Category::factory()->create());
        $id = $this->preview($this->file([['CATEGORY', '', $category->slug, 'Named category', '', 'pcs', '1.00']]));
        DB::table('categories')->where('id', $category->id)->update(['archived_at' => now()]);
        $this->postJson('/shop/catalog-imports/'.$id.'/commit', ['confirm' => true])->assertUnprocessable();
        config(['catalog.import_max_rows' => 1]);
        $this->postJson('/shop/catalog-imports/preview', ['file' => $this->file([['ONE', '', '', 'One', '', 'pcs', '1'], ['TWO', '', '', 'Two', '', 'pcs', '1']])])->assertUnprocessable();
        $this->assertDatabaseCount('products', 0);
    }

    public function test_expired_read_only_exports_follow_p06_without_enabling_imports_or_growth(): void
    {
        $owner = $this->signIn();
        $owner->tenant->forceFill(['assignment_ends_at' => now()->subSecond()])->save();
        $this->get('/shop/catalog-imports/export')->assertOk();
        $this->get('/shop/catalog-imports')->assertForbidden();
        $this->get('/shop/products')->assertInertia(fn (Assert $page) => $page->where('permissions.export', true)->where('permissions.import', false)->where('permissions.manage', false));
        $accountant = User::factory()->create(['tenant_id' => $owner->tenant_id, 'role' => 'accountant']);
        $this->signIn($accountant);
        $this->get('/shop/catalog-imports/export')->assertOk();
        $manager = User::factory()->create(['tenant_id' => $owner->tenant_id, 'role' => 'manager']);
        $this->signIn($manager);
        $this->get('/shop/catalog-imports/export')->assertForbidden();
    }
}
