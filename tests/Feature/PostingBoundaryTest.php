<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsCashSales;
use Tests\TestCase;

class PostingBoundaryTest extends TestCase
{
    use BuildsCashSales;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate:fresh', ['--force' => true, '--no-interaction' => true]);
    }

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false;
        RefreshDatabaseState::$inMemoryConnections = [];
        parent::tearDown();
    }

    public function test_report_links_and_delayed_stream_share_the_original_boundary(): void
    {
        $owner = User::factory()->owner()->create();
        $product = $this->stock($owner);
        $session = $this->open($owner, $owner);
        $op = fn (string $path, array $input) => $this->postJson('/shop/'.$path, $input + ['operation_key' => (string) Str::uuid()])->assertOk();
        $expense = ['reason' => 'Packaging', 'amount' => '1', 'date' => now('Africa/Addis_Ababa')->toDateString()];
        for ($i = 0; $i < 26; $i++) {
            $id = $op('expenses', $expense + ['title' => 'Supplies '.$i])->json('id');
        }
        $page = $this->get('/shop/reports')->viewData('page')['props'];
        $params = http_build_query(array_intersect_key($page['period'], array_flip(['from', 'to', 'snapshot'])));
        $export = $this->get('/shop/reports/export?'.$params)->assertOk();
        $original = DB::getDefaultConnection();
        if ($original === 'mysql') {
            config(['database.connections.report_writer' => config('database.connections.mysql')]);
            DB::setDefaultConnection('report_writer');
        }
        try {
            $cart = ['session' => $session, 'lines' => [['product_id' => $product->id, 'quantity' => '1', 'unit' => 'pcs']]];
            $quote = $this->postJson('/shop/sales/quote', $cart)->assertOk()->json('token');
            $sale = $op('sales/checkout', $cart + ['token' => $quote, 'tender' => '100'])->json('id');
            $op('settings/returns', ['mode' => 'one', 'staff' => []]);
            $refund = $op('returns/request/'.$sale, ['session' => $session, 'reason' => 'Returned', 'evidence' => 'Inspected', 'items' => [['line' => DB::table('sale_lines')->value('id'), 'quantity' => '1', 'disposition' => 'resellable']]])->json('id');
            $op('returns/approve/'.$refund, ['version' => 1]);
            $op('returns/post/'.$refund, ['version' => 1]);
            $op('expenses/'.$id, ['reason' => 'Duplicate']);
        } finally {
            DB::setDefaultConnection($original);
        }
        $csv = $export->streamedContent();
        $this->assertStringContainsString('expenses,26.00,ETB', $csv);
        $this->assertSame(26, substr_count($csv, ',expense,'));
        $this->get($page['records']['next_page_url'])->assertInertia(fn (Assert $p) => $p->has('records.data', 1)->where('totals.refunds', 0)->where('totals.gross', 0));
        $this->get('/shop/expenses?id='.$id.'&'.$params)->assertInertia(fn (Assert $p) => $p->where('records.data.0.reversed_by', null)->has('reportUrl'));
        $this->get('/shop/sales/'.$sale.'?'.$params)->assertNotFound();
        $this->get('/shop/returns?return='.$refund.'&'.$params)->assertNotFound();
        $this->get('/shop/reports')->assertInertia(fn (Assert $p) => $p->where('totals.refunds', 10000)->where('totals.gross', 10000)->where('totals.expenses', 2500));
        $owner->forceFill(['permissions_json' => ['schema_version' => 1, 'denied' => ['costs.view', 'reports.export']]])->save();
        $this->loginAs($owner->fresh());
        $this->get('/shop/reports?'.$params)->assertInertia(fn (Assert $p) => $p->missing('totals.net_cogs'));
        $this->get('/shop/reports/export?'.$params)->assertForbidden();
    }
}
