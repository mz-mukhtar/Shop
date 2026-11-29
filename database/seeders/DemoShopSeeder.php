<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\InventoryBatch;
use App\Models\InventoryBatchItem;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleBatchAllocation;
use App\Models\SaleLine;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use App\TaxMode;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class DemoShopSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! app()->environment('local', 'testing') || ! in_array(config('app.env'), ['local', 'testing'], true)) {
            throw new RuntimeException('Demo seeding is restricted to local and testing environments.');
        }

        DB::transaction(function (): void {
            DB::table('platform_controls')->where('key', 'bootstrap')->lockForUpdate()->firstOrFail();
            if (Tenant::query()->exists() || User::query()->exists()) {
                throw new RuntimeException('Demo seeding requires a fresh disposable database without shops or users.');
            }

            $this->seedAbdiPumps();
            $this->seedSelamHardware();
        });
    }

    private function seedAbdiPumps(): void
    {
        $tenant = Tenant::query()->updateOrCreate(
            ['slug' => 'abdi-pumps'],
            [
                'name' => 'Abdi Pump & Machinery',
                'description' => 'Water pumps, submersibles, and irrigation machinery in Merkato, Addis Ababa.',
                'category' => 'Machinery & Pumps',
                'phone' => '+251 911 452 031',
                'email' => 'abdi@ethionext.et',
                'address' => 'Merkato, Addis Ababa',
                'working_hours' => [
                    'Mon-Fri' => '8:00 - 18:00',
                    'Sat' => '8:30 - 13:00',
                    'Sun' => 'closed',
                ],
                'status' => 'active',
                'tax_mode' => TaxMode::Vat15->value,
                'tax_rate' => 15,
                'tax_inclusive' => false,
                'default_target_markup' => 13,
                'is_public_in_directory' => true,
            ],
        );

        app(TenantContext::class)->runForTenant($tenant, function () use ($tenant): void {
            $this->seedAbdiPumpsData($tenant);
        });
    }

    private function seedAbdiPumpsData(Tenant $tenant): void
    {
        $owner = $this->seedStaff(
            $tenant,
            [
                'name' => 'Abdi Bekele',
                'username' => 'abdi',
                'email' => 'owner@abdi-pumps.local',
                'phone' => '+251 911 452 031',
                'role' => 'owner',
            ],
            [
                ['name' => 'Getachew Assefa', 'email' => 'manager@abdi-pumps.local', 'role' => 'manager'],
                ['name' => 'Marta Girma', 'email' => 'cashier@abdi-pumps.local', 'role' => 'cashier'],
                ['name' => 'Yonas Tesfaye', 'email' => 'store@abdi-pumps.local', 'role' => 'storekeeper'],
            ],
        );

        $supplier = Supplier::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'name' => 'Zhejiang Shengjie Pump Co.'],
            [
                'contact_person' => 'Li Wei',
                'phone' => '+86 138 0013 5000',
                'email' => 'sales@zjshengjie.com',
                'address' => 'Wenling, Zhejiang, China',
            ],
        );

        $pumps = Category::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'slug' => 'water-pumps'],
            ['name' => 'Water Pumps', 'description' => 'Submersible and surface pumps.'],
        );

        $irrigation = Category::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'slug' => 'irrigation'],
            ['name' => 'Irrigation', 'description' => 'Sprinklers, pipes, and fittings.'],
        );

        $products = [
            [
                'sku' => 'AP-QD3-001',
                'name' => 'QD 3 HP Submersible Pump',
                'category_id' => $pumps->id,
                'unit' => 'pcs',
                'selling_price' => 18900.00,
                'low_stock_threshold' => 4,
                'parameters_json' => [
                    'Horsepower' => '3 HP',
                    'Brand' => 'Pedrollo',
                    'Voltage' => '220V',
                ],
                'qty_received' => 12,
                'unit_purchase_cost' => 14200.00,
            ],
            [
                'sku' => 'AP-QDX15-001',
                'name' => 'QDX 1.5 HP Submersible Pump',
                'category_id' => $pumps->id,
                'unit' => 'pcs',
                'selling_price' => 11450.00,
                'low_stock_threshold' => 3,
                'parameters_json' => [
                    'Horsepower' => '1.5 HP',
                    'Brand' => 'Pedrollo',
                    'Voltage' => '220V',
                ],
                'qty_received' => 9,
                'unit_purchase_cost' => 8600.00,
            ],
            [
                'sku' => 'AP-4SPM1-001',
                'name' => '4SPM 1 HP Deep Well Pump',
                'category_id' => $pumps->id,
                'unit' => 'pcs',
                'selling_price' => 15600.00,
                'low_stock_threshold' => 3,
                'parameters_json' => [
                    'Horsepower' => '1 HP',
                    'Brand' => 'Grundfos',
                    'Voltage' => '380V',
                ],
                'qty_received' => 6,
                'unit_purchase_cost' => 12150.00,
            ],
        ];

        $batch = InventoryBatch::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'batch_code' => 'AP-2026-001'],
            [
                'supplier_id' => $supplier->id,
                'received_date' => '2026-09-28',
                'reference_no' => 'IMP-8891',
                'transport_total' => 4200.00,
                'labor_total' => 1500.00,
                'target_markup_percent' => 13,
                'notes' => 'Initial pump shipment, sea freight plus customs clearing.',
            ],
        );

        $totalUnits = 0;
        foreach ($products as $product) {
            $totalUnits += $product['qty_received'];
        }

        foreach ($products as $product) {
            $model = Product::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'sku' => $product['sku']],
                [
                    'category_id' => $product['category_id'],
                    'name' => $product['name'],
                    'description' => $product['name'].' available at Abdi Pump & Machinery, Merkato.',
                    'unit' => $product['unit'],
                    'image_url' => null,
                    'selling_price' => $product['selling_price'],
                    'low_stock_threshold' => $product['low_stock_threshold'],
                    'parameters_json' => $product['parameters_json'],
                    'is_published_publicly' => true,
                ],
            );

            InventoryBatchItem::query()->updateOrCreate(
                ['batch_id' => $batch->id, 'product_id' => $model->id],
                [
                    'tenant_id' => $tenant->id,
                    'qty_received' => $product['qty_received'],
                    'qty_remaining' => $product['qty_received'],
                    'unit_purchase_cost' => $product['unit_purchase_cost'],
                    'unit_transport_cost' => 0,
                    'unit_labor_cost' => 0,
                    'landed_unit_cost' => 0,
                    'suggested_selling_price' => 0,
                ],
            );
        }

        $this->applyOverheadsToBatch($batch, $totalUnits);

        $this->seedCustomer($tenant, 'Kidist Lemma', '+251 912 887 402', 2300.00);

        $this->seedWalkInSale($tenant, $owner, 'QD 3 HP Submersible Pump', 1, 18900.00);

        Expense::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'title' => 'Shop rent - September', 'expense_date' => '2026-09-05'],
            ['category' => 'Rent', 'amount' => 8000.00, 'notes' => 'Merkato shop, monthly rent.'],
        );
    }

    private function seedSelamHardware(): void
    {
        $tenant = Tenant::query()->updateOrCreate(
            ['slug' => 'selam-shop'],
            [
                'name' => 'Selam Hardware & Mini-Mart',
                'description' => 'Everyday hardware, tools, and mini-mart goods in Bole, Addis Ababa.',
                'category' => 'Hardware & Retail',
                'phone' => '+251 913 220 447',
                'email' => 'selam@ethionext.et',
                'address' => 'Bole Medhanialem, Addis Ababa',
                'working_hours' => [
                    'Mon-Sat' => '7:30 - 20:30',
                    'Sun' => '9:00 - 14:00',
                ],
                'status' => 'active',
                'tax_mode' => TaxMode::Tot2->value,
                'tax_rate' => 2,
                'tax_inclusive' => false,
                'default_target_markup' => 20,
                'is_public_in_directory' => true,
            ],
        );

        app(TenantContext::class)->runForTenant($tenant, function () use ($tenant): void {
            $this->seedSelamHardwareData($tenant);
        });
    }

    private function seedSelamHardwareData(Tenant $tenant): void
    {
        $owner = $this->seedStaff(
            $tenant,
            [
                'name' => 'Selam Haile',
                'username' => 'selam',
                'email' => 'owner@selam-shop.local',
                'phone' => '+251 913 220 447',
                'role' => 'owner',
            ],
            [
                ['name' => 'Dawit Mekonnen', 'email' => 'manager@selam-shop.local', 'role' => 'manager'],
                ['name' => 'Hanna Alemu', 'email' => 'cashier@selam-shop.local', 'role' => 'cashier'],
            ],
        );

        $supplier = Supplier::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'name' => 'Punjab Hardware Imports'],
            [
                'contact_person' => 'Rajesh Kumar',
                'phone' => '+91 98765 43210',
                'email' => 'rajesh@punjabimports.in',
                'address' => 'Ludhiana, Punjab, India',
            ],
        );

        $tools = Category::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'slug' => 'hand-tools'],
            ['name' => 'Hand Tools', 'description' => 'Hammers, spanners, saws, and more.'],
        );

        $mart = Category::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'slug' => 'mini-mart'],
            ['name' => 'Mini-Mart', 'description' => 'Daily household essentials.'],
        );

        $items = [
            [
                'sku' => 'SH-HAM-001',
                'name' => 'Claw Hammer 16oz',
                'category_id' => $tools->id,
                'unit' => 'pcs',
                'selling_price' => 320.00,
                'low_stock_threshold' => 6,
                'parameters_json' => ['Weight' => '16 oz', 'Handle Material' => 'Fiberglass', 'Brand' => 'Stanley'],
                'qty_received' => 40,
                'unit_purchase_cost' => 240.00,
            ],
            [
                'sku' => 'SH-SPANNER-001',
                'name' => 'Adjustable Spanner 10"',
                'category_id' => $tools->id,
                'unit' => 'pcs',
                'selling_price' => 450.00,
                'low_stock_threshold' => 5,
                'parameters_json' => ['Size' => '10 inch', 'Material' => 'Chrome Vanadium'],
                'qty_received' => 30,
                'unit_purchase_cost' => 330.00,
            ],
            [
                'sku' => 'SH-NAIL-001',
                'name' => 'Common Nails 3 inch (per kg)',
                'category_id' => $tools->id,
                'unit' => 'kg',
                'selling_price' => 110.00,
                'low_stock_threshold' => 20,
                'parameters_json' => ['Length' => '3 inch', 'Packaging' => 'Bulk per kg'],
                'qty_received' => 25,
                'unit_purchase_cost' => 78.00,
            ],
            [
                'sku' => 'SH-SUGAR-001',
                'name' => 'White Sugar 1kg',
                'category_id' => $mart->id,
                'unit' => 'pcs',
                'selling_price' => 130.00,
                'low_stock_threshold' => 15,
                'parameters_json' => ['Volume' => '1 kg', 'Brand' => 'Finchaa'],
                'qty_received' => 8,
                'unit_purchase_cost' => 102.00,
            ],
            [
                'sku' => 'SH-OIL-001',
                'name' => 'Cooking Oil 5L',
                'category_id' => $mart->id,
                'unit' => 'pcs',
                'selling_price' => 1450.00,
                'low_stock_threshold' => 6,
                'parameters_json' => ['Volume' => '5 litres', 'Type' => 'Refined sunflower'],
                'qty_received' => 24,
                'unit_purchase_cost' => 1150.00,
            ],
        ];

        $batch = InventoryBatch::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'batch_code' => 'SH-2026-014'],
            [
                'supplier_id' => $supplier->id,
                'received_date' => '2026-10-02',
                'reference_no' => 'PH-9912',
                'transport_total' => 1800.00,
                'labor_total' => 700.00,
                'target_markup_percent' => 20,
                'notes' => 'Mixed hardware and mini-mart restock.',
            ],
        );

        $totalUnits = 0;
        foreach ($items as $item) {
            $totalUnits += $item['qty_received'];
        }

        foreach ($items as $item) {
            $product = Product::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'sku' => $item['sku']],
                [
                    'category_id' => $item['category_id'],
                    'name' => $item['name'],
                    'description' => $item['name'].' stocked by Selam Hardware & Mini-Mart.',
                    'unit' => $item['unit'],
                    'image_url' => null,
                    'selling_price' => $item['selling_price'],
                    'low_stock_threshold' => $item['low_stock_threshold'],
                    'parameters_json' => $item['parameters_json'],
                    'is_published_publicly' => true,
                ],
            );

            InventoryBatchItem::query()->updateOrCreate(
                ['batch_id' => $batch->id, 'product_id' => $product->id],
                [
                    'tenant_id' => $tenant->id,
                    'qty_received' => $item['qty_received'],
                    'qty_remaining' => $item['qty_received'],
                    'unit_purchase_cost' => $item['unit_purchase_cost'],
                    'unit_transport_cost' => 0,
                    'unit_labor_cost' => 0,
                    'landed_unit_cost' => 0,
                    'suggested_selling_price' => 0,
                ],
            );
        }

        $this->applyOverheadsToBatch($batch, $totalUnits);

        Customer::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'name' => 'Tigist Wolde'],
            ['phone' => '+251 914 556 012', 'credit_balance' => 750.00],
        );

        $this->seedWalkInSale($tenant, $owner, 'Claw Hammer 16oz', 2, 320.00);

        Expense::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'title' => 'Electricity - September', 'expense_date' => '2026-09-12'],
            ['category' => 'Utilities', 'amount' => 1250.00],
        );
    }

    /**
     * Spread a batch's transport and labor overhead evenly across every received unit.
     */
    private function applyOverheadsToBatch(InventoryBatch $batch, int $totalUnits): void
    {
        if ($totalUnits <= 0) {
            return;
        }

        $transportPerUnit = (float) $batch->transport_total / $totalUnits;
        $laborPerUnit = (float) $batch->labor_total / $totalUnits;

        $batch->items()->get()->each(function (InventoryBatchItem $item) use ($transportPerUnit, $laborPerUnit, $batch): void {
            $landed = (float) $item->unit_purchase_cost + $transportPerUnit + $laborPerUnit;
            $suggested = round($landed * (1 + (float) $batch->target_markup_percent / 100), 2);

            $item->update([
                'unit_transport_cost' => round($transportPerUnit, 4),
                'unit_labor_cost' => round($laborPerUnit, 4),
                'landed_unit_cost' => round($landed, 4),
                'suggested_selling_price' => $suggested,
            ]);
        });
    }

    /**
     * Seed the owner plus any additional staff for a tenant.
     *
     * @param  array<string, mixed>  $ownerData
     * @param  array<int, array<string, string>>  $staff
     */
    private function seedStaff(Tenant $tenant, array $ownerData, array $staff = []): User
    {
        $owner = User::query()->updateOrCreate(
            ['email' => $ownerData['email']],
            [
                'tenant_id' => $tenant->id,
                'name' => $ownerData['name'],
                'username' => $ownerData['username'],
                'phone' => $ownerData['phone'],
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
                'is_otp_verified' => true,
                'role' => $ownerData['role'],
            ],
        );

        foreach ($staff as $member) {
            User::query()->updateOrCreate(
                ['email' => $member['email']],
                [
                    'tenant_id' => $tenant->id,
                    'name' => $member['name'],
                    'username' => explode('@', $member['email'])[0],
                    'phone' => null,
                    'password' => Hash::make('password'),
                    'email_verified_at' => now(),
                    'is_otp_verified' => true,
                    'role' => $member['role'],
                ],
            );
        }

        return $owner;
    }

    private function seedCustomer(Tenant $tenant, string $name, string $phone, float $creditBalance): Customer
    {
        return Customer::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'name' => $name],
            ['phone' => $phone, 'credit_balance' => $creditBalance],
        );
    }

    /**
     * Create a simple completed walk-in sale with a FIFO batch allocation.
     */
    private function seedWalkInSale(Tenant $tenant, User $cashier, string $productName, int $qty, float $unitPrice): void
    {
        $product = Product::query()
            ->where('tenant_id', $tenant->id)
            ->where('name', $productName)
            ->first();

        if ($product === null) {
            return;
        }

        $batchItem = InventoryBatchItem::query()
            ->where('product_id', $product->id)
            ->where('qty_remaining', '>', $qty)
            ->orderBy('id')
            ->first();

        if ($batchItem === null) {
            return;
        }

        $sale = Sale::query()->create([
            'tenant_id' => $tenant->id,
            'customer_id' => null,
            'user_id' => $cashier->id,
            'reference_no' => 'INV-'.strtoupper(Str::random(8)),
            'sold_at' => now()->subDay(),
            'customer_type' => 'walk_in',
            'subtotal' => $unitPrice * $qty,
            'tax_amount' => 0,
            'discount_amount' => 0,
            'total' => $unitPrice * $qty,
            'tax_mode' => $tenant->tax_mode,
            'tax_rate' => $tenant->tax_rate,
            'tax_inclusive' => $tenant->tax_inclusive,
            'payment_method' => 'cash',
            'total_cogs' => $batchItem->landed_unit_cost * $qty,
            'gross_profit' => ($unitPrice - $batchItem->landed_unit_cost) * $qty,
            'notes' => 'Walk-in sale recorded during Phase 1 seeding.',
        ]);

        $line = SaleLine::query()->create([
            'tenant_id' => $tenant->id,
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'description' => $product->name,
            'qty' => $qty,
            'unit_price' => $unitPrice,
            'unit_cost' => $batchItem->landed_unit_cost,
            'line_total' => $unitPrice * $qty,
            'line_tax' => 0,
            'line_cogs' => $batchItem->landed_unit_cost * $qty,
            'line_profit' => ($unitPrice - $batchItem->landed_unit_cost) * $qty,
            'is_custom_item' => false,
            'parameters_json' => $product->parameters_json,
        ]);

        SaleBatchAllocation::query()->create([
            'tenant_id' => $tenant->id,
            'sale_line_id' => $line->id,
            'inventory_batch_item_id' => $batchItem->id,
            'qty_allocated' => $qty,
            'unit_landed_cost' => $batchItem->landed_unit_cost,
            'unit_purchase_cost' => $batchItem->unit_purchase_cost,
            'unit_transport_cost' => $batchItem->unit_transport_cost,
            'unit_labor_cost' => $batchItem->unit_labor_cost,
        ]);

        $batchItem->decrement('qty_remaining', $qty);
    }
}
