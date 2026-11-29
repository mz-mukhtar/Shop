<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('return_settings_events', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->json('previous');
            $t->json('selected');
            $t->timestamp('changed_at');
            $t->index(['tenant_id', 'id']);
        });
        Schema::create('customer_returns', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $t->foreignId('sale_id')->constrained()->restrictOnDelete();
            $t->string('mode', 8);
            $t->string('policy_version', 32);
            $t->string('status', 24);
            $t->unsignedInteger('version')->default(1);
            foreach (['requester_id', 'approver_id', 'poster_id'] as $actor) {
                $t->foreignId($actor)->nullable()->constrained('users')->restrictOnDelete();
            }
            $t->foreignId('cash_entry_id')->nullable()->unique()->constrained('cash_entries')->restrictOnDelete();
            $t->json('request_data');
            $t->json('proposal');
            $t->char('approved_hash', 64)->nullable();
            foreach (['refund_minor', 'tax_minor', 'reversed_cogs_minor', 'bridge_cost4'] as $field) {
                $t->bigInteger($field)->default(0);
            }
            $t->timestamp('requested_at');
            $t->timestamp('approved_at')->nullable();
            $t->timestamp('posted_at')->nullable();
            $t->index(['tenant_id', 'sale_id', 'status']);
        });
        Schema::create('return_allocations', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $t->foreignId('return_id')->constrained('customer_returns')->restrictOnDelete();
            $t->foreignId('sale_line_id')->constrained()->restrictOnDelete();
            $t->foreignId('allocation_id')->constrained('sale_batch_allocations')->restrictOnDelete();
            $t->foreignId('destination_id')->nullable()->constrained('inventory_batch_items')->restrictOnDelete();
            $t->string('disposition', 20);
            $t->string('attribution', 20);
            foreach (['quantity_milli', 'purchase_cost4', 'labor_cost4', 'transport_cost4', 'posted_cogs_minor', 'gross_minor', 'tax_minor'] as $field) {
                $t->unsignedBigInteger($field);
            }
            $t->index(['tenant_id', 'allocation_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('return_allocations');
        Schema::dropIfExists('customer_returns');
        Schema::dropIfExists('return_settings_events');
    }
};
