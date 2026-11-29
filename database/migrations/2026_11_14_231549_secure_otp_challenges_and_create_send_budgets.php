<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('otp_codes', function (Blueprint $table): void {
            $table->string('code', 255)->change();
            $table->dropIndex('otp_codes_code_index');
            $table->string('delivery_status', 12)->default('failed');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('invalidated_at')->nullable();
        });
        DB::table('otp_codes')->whereNull('verified_at')->update(['invalidated_at' => now()]);
        Schema::create('otp_send_budgets', function (Blueprint $table): void {
            $table->string('key', 64)->primary();
            $table->json('send_timestamps');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        throw new LogicException('Forward-only OTP security migration: use a reviewed forward fix or restore a matched backup.');
    }
};
