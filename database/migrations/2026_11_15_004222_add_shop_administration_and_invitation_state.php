<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_platform_admin')->default(false);
        });
        Schema::table('tenants', function (Blueprint $table): void {
            $table->timestamp('assignment_starts_at')->nullable();
            $table->timestamp('assignment_ends_at')->nullable();
            $table->json('plan_snapshot_json')->nullable();
        });
        Schema::table('account_links', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->string('role', 20)->nullable();
        });
        Schema::create('staff_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('email', 254);
            $table->string('role', 20);
            $table->string('status', 20)->default('pending');
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'status', 'expires_at']);
        });
        Schema::create('shop_provisionings', function (Blueprint $table): void {
            $table->uuid('operation_key')->primary();
            $table->char('payload_hash', 64);
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->timestamps();
        });
        Schema::create('administration_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('subject_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 60);
            $table->json('details');
            $table->timestamp('created_at');
            $table->index(['tenant_id', 'id']);
        });
        Schema::create('platform_controls', function (Blueprint $table): void {
            $table->string('key', 30)->primary();
        });
        DB::table('platform_controls')->insert(['key' => 'bootstrap']);
    }

    public function down(): void
    {
        throw new LogicException('Administration history and identity grants require reviewed forward repair or backup restore.');
    }
};
