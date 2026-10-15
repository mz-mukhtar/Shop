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
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('tenant_id')->nullable()->after('id')->constrained('tenants')->nullOnDelete();
            $table->string('username')->nullable()->after('name');
            $table->string('phone')->nullable()->after('email');
            $table->boolean('is_otp_verified')->default(false)->after('email_verified_at');
            $table->enum('role', ['super_admin', 'owner', 'manager', 'cashier', 'storekeeper', 'accountant'])->default('cashier')->after('is_otp_verified');
            $table->json('permissions_json')->nullable()->after('role');
            $table->index(['tenant_id', 'role']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'role']);
            $table->dropForeign(['tenant_id']);
            $table->dropColumn(['tenant_id', 'username', 'phone', 'is_otp_verified', 'role', 'permissions_json']);
        });
    }
};
