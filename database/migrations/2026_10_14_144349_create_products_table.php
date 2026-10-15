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
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('sku');
            $table->string('barcode')->nullable();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('unit')->default('pcs');
            $table->string('image_url')->nullable();
            $table->decimal('selling_price', 12, 2)->default(0);
            $table->unsignedInteger('low_stock_threshold')->default(0);
            $table->json('parameters_json')->nullable();
            $table->boolean('is_published_publicly')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'sku']);
            $table->index('barcode');
            $table->index(['tenant_id', 'is_published_publicly']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
