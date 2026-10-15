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
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->nullable()->constrained('subscription_plans')->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('logo')->nullable();
            $table->string('banner')->nullable();
            $table->text('description')->nullable();
            $table->string('category')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->json('working_hours')->nullable();
            $table->boolean('is_public_in_directory')->default(true);
            $table->enum('status', ['pending', 'active', 'suspended'])->default('pending');
            $table->enum('tax_mode', ['none', 'vat_15', 'tot_2', 'tot_10', 'custom'])->default('none');
            $table->decimal('tax_rate', 8, 4)->default(0);
            $table->boolean('tax_inclusive')->default(false)->comment('false = tax added on top of the price');
            $table->decimal('default_target_markup', 8, 4)->default(0);
            $table->decimal('default_transport_cost', 12, 2)->default(0);
            $table->decimal('default_labor_cost', 12, 2)->default(0);
            $table->json('parameter_schema_json')->nullable();
            $table->timestamps();

            $table->index(['status', 'is_public_in_directory']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
