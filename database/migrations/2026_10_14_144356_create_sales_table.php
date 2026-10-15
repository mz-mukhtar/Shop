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
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reference_no');
            $table->timestamp('sold_at');
            $table->enum('customer_type', ['walk_in', 'registered'])->default('walk_in');
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('tax_amount', 12, 2)->default(0);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->enum('tax_mode', ['none', 'vat_15', 'tot_2', 'tot_10', 'custom'])->default('none');
            $table->decimal('tax_rate', 8, 4)->default(0);
            $table->boolean('tax_inclusive')->default(false);
            $table->enum('payment_method', ['cash', 'card', 'mobile_money', 'credit'])->default('cash');
            $table->decimal('total_cogs', 12, 2)->default(0);
            $table->decimal('gross_profit', 12, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'reference_no']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sales');
    }
};
