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
        Schema::create('inventory_batch_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('batch_id')->constrained('inventory_batches')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->unsignedInteger('qty_received')->default(0);
            $table->unsignedInteger('qty_remaining')->default(0);
            $table->decimal('unit_purchase_cost', 12, 4)->default(0);
            $table->decimal('unit_transport_cost', 12, 4)->default(0);
            $table->decimal('unit_labor_cost', 12, 4)->default(0);
            $table->decimal('landed_unit_cost', 12, 4)->default(0);
            $table->decimal('suggested_selling_price', 12, 2)->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'product_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_batch_items');
    }
};
