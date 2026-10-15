<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('sale_batch_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('sale_line_id')->constrained('sale_lines')->cascadeOnDelete();
            $table->foreignId('inventory_batch_item_id')->constrained('inventory_batch_items')->cascadeOnDelete();
            $table->unsignedInteger('qty_allocated')->default(0);
            $table->decimal('unit_landed_cost', 12, 4)->default(0);
            $table->decimal('unit_purchase_cost', 12, 4)->default(0);
            $table->decimal('unit_transport_cost', 12, 4)->default(0);
            $table->decimal('unit_labor_cost', 12, 4)->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'inventory_batch_item_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sale_batch_allocations');
    }
};
