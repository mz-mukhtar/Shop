<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['products', 'suppliers', 'users', 'inventory_batches', 'inventory_batch_items'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->unique(['tenant_id', 'id'], $name.'_tenant_identity'));
        }
        Schema::table('inventory_batches', function (Blueprint $table): void {
            $table->string('posting_status', 20)->default('legacy');
            $table->string('source_kind', 32)->default('legacy');
            $table->string('currency', 3)->nullable();
            $table->string('policy_version', 32)->nullable();
            $table->timestamp('available_at', 6)->nullable();
            $table->foreignId('actor_id')->nullable();
            $table->foreign(['tenant_id', 'actor_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
            $table->index(['tenant_id', 'posting_status', 'available_at', 'id'], 'batches_fifo');
            $table->decimal('transport_total', 12, 2)->nullable()->default(null)->change();
            $table->decimal('labor_total', 12, 2)->nullable()->default(null)->change();
        });
        Schema::table('inventory_batch_items', function (Blueprint $table): void {
            $table->string('unit_snapshot', 8)->nullable();
            $table->string('stock_status', 20)->default('legacy');
            foreach (['purchase', 'transport', 'labor'] as $component) {
                $table->bigInteger($component.'_original_cost4')->nullable();
                $table->bigInteger($component.'_remaining_cost4')->nullable();
            }
            $table->unique(['tenant_id', 'id', 'product_id'], 'batch_item_product_identity');
            $table->index(['tenant_id', 'product_id', 'stock_status', 'batch_id'], 'items_availability');
            foreach (['qty_received', 'qty_remaining'] as $column) {
                $table->unsignedInteger($column)->nullable()->default(null)->change();
            }
            foreach (['unit_purchase_cost', 'unit_transport_cost', 'unit_labor_cost', 'landed_unit_cost'] as $column) {
                $table->decimal($column, 12, 4)->nullable()->default(null)->change();
            }
        });
        Schema::create('tenant_operations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('operation_key');
            $table->foreignId('actor_id');
            $table->string('kind', 40);
            $table->string('payload_hash', 64);
            $table->unsignedBigInteger('result_id')->nullable();
            $table->timestamp('created_at', 6);
            $table->unique(['tenant_id', 'operation_key']);
            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'actor_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
        });
        Schema::create('inventory_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id');
            $table->foreignId('actor_id');
            $table->foreignId('batch_id')->nullable();
            $table->string('status', 20)->default('draft');
            $table->json('payload_json');
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamp('posted_at', 6)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'supplier_id'])->references(['tenant_id', 'id'])->on('suppliers')->restrictOnDelete();
            $table->foreign(['tenant_id', 'actor_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
            $table->foreign(['tenant_id', 'batch_id'])->references(['tenant_id', 'id'])->on('inventory_batches')->restrictOnDelete();
            $table->index(['tenant_id', 'status', 'id']);
        });
        Schema::create('stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id');
            $table->foreignId('batch_item_id');
            $table->foreignId('operation_id');
            $table->foreignId('actor_id');
            $table->string('reason', 40);
            $table->bigInteger('quantity_delta_milli');
            foreach (['purchase', 'transport', 'labor'] as $component) {
                $table->bigInteger($component.'_delta_cost4');
            }
            $table->timestamp('posted_at', 6);
            $table->string('policy_version', 32);
            $table->foreign(['tenant_id', 'batch_item_id', 'product_id'], 'movement_batch_product')->references(['tenant_id', 'id', 'product_id'])->on('inventory_batch_items')->restrictOnDelete();
            $table->foreign(['tenant_id', 'operation_id'])->references(['tenant_id', 'id'])->on('tenant_operations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'actor_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'operation_id', 'batch_item_id']);
            $table->index(['tenant_id', 'product_id', 'id']);
        });
        Schema::create('stock_counts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id');
            $table->foreignId('reviewer_id')->nullable();
            $table->string('status', 24)->default('draft');
            $table->unsignedInteger('lock_version')->default(1);
            $table->text('notes')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'actor_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
            $table->foreign(['tenant_id', 'reviewer_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
        });
        Schema::create('stock_count_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('stock_count_id');
            $table->foreignId('product_id');
            $table->string('unit_snapshot', 8);
            $table->bigInteger('expected_milli');
            $table->bigInteger('actual_milli')->nullable();
            $table->string('stock_fingerprint', 64);
            $table->foreign(['tenant_id', 'stock_count_id'])->references(['tenant_id', 'id'])->on('stock_counts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'product_id'])->references(['tenant_id', 'id'])->on('products')->restrictOnDelete();
            $table->unique(['tenant_id', 'stock_count_id', 'product_id']);
        });
    }

    public function down(): void
    {
        throw new LogicException('Posted inventory history requires a verified restore or forward fix.');
    }
};
