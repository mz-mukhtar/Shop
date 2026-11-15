<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_active')->default(false);
            $table->unsignedInteger('session_version')->default(1);
            $table->timestamp('last_login_at')->nullable();
        });
        Schema::create('account_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('email', 254);
            $table->string('purpose', 20);
            $table->char('token_hash', 64)->unique();
            $table->unsignedInteger('session_version');
            $table->string('delivery_status', 12)->default('pending');
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->unique(['user_id', 'purpose']);
        });
        Schema::create('account_link_budgets', function (Blueprint $table): void {
            $table->char('key', 64)->primary();
            $table->json('send_timestamps');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        throw new LogicException('Account credential migrations are forward-only; restore a reviewed backup instead.');
    }
};
