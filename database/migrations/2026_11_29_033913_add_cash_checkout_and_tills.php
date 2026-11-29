<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_tills', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $t->string('name', 80);
            $t->unique(['tenant_id', 'name']);
        });
        Schema::create('cash_sessions', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $t->foreignId('till_id')->constrained('cash_tills')->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->timestamp('opened_at');
            $t->timestamp('closed_at')->nullable();
            $t->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->bigInteger('opening_minor');
            foreach (['expected_minor', 'counted_minor', 'variance_minor'] as $field) {
                $t->bigInteger($field)->nullable();
            }
            $t->index(['tenant_id', 'user_id', 'closed_at']);
        });
        Schema::create('cash_entries', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $t->foreignId('session_id')->constrained('cash_sessions')->restrictOnDelete();
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('operation_id')->unique()->constrained('tenant_operations')->restrictOnDelete();
            $t->string('kind', 32);
            $t->bigInteger('amount_minor');
            $t->string('reason')->nullable();
            $t->timestamp('posted_at');
        });
        Schema::table('sales', function (Blueprint $t): void {
            $t->foreignId('session_id')->nullable()->constrained('cash_sessions')->restrictOnDelete();
            $t->string('policy_version', 32)->nullable();
            $t->char('currency', 3)->nullable();
            $t->index(['tenant_id', 'sold_at']);
        });
        Schema::table('sale_lines', function (Blueprint $t): void {
            $t->string('policy_version', 32)->nullable();
            $t->string('unit_snapshot', 16)->nullable();
            $t->string('sku_snapshot')->nullable();
            $t->string('adjustment_reason')->nullable();
            foreach (['normal_price_minor', 'net_minor', 'allocated_cost4', 'rounding_bridge_cost4', 'tax_rate_percent4'] as $field) {
                $t->bigInteger($field)->nullable();
            }
            $t->string('tax_treatment', 16)->nullable();
        });
        Schema::table('sale_batch_allocations', function (Blueprint $t): void {
            $t->string('policy_version', 32)->nullable();
            $t->string('unit_snapshot', 16)->nullable();
            $t->unsignedInteger('sequence')->nullable();
            foreach (['purchase_cost4', 'transport_cost4', 'labor_cost4', 'posted_cogs_minor'] as $field) {
                $t->bigInteger($field)->nullable();
            }
        });
        Schema::create('cash_payments', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $t->foreignId('sale_id')->unique()->constrained('sales')->restrictOnDelete();
            $t->foreignId('cash_entry_id')->unique()->constrained('cash_entries')->restrictOnDelete();
            $t->bigInteger('tender_minor');
            $t->bigInteger('change_minor');
            $t->bigInteger('retained_minor');
        });
    }

    public function down(): void
    {
        throw new LogicException('Restore a verified backup to recover posted retail history.');
    }
};
