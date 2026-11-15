<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['categories', 'suppliers', 'products'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->timestamp('archived_at')->nullable();
                $table->unsignedInteger('lock_version')->default(1);
                $table->index(['tenant_id', 'archived_at']);
            });
        }
        Schema::table('products', fn (Blueprint $table) => $table->string('image_path')->nullable());
        Schema::create('catalog_imports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('session_version');
            $table->string('status', 20)->default('preview');
            $table->json('rows_json');
            $table->json('errors_json');
            $table->json('product_ids_json')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('committed_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'user_id', 'status']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Catalog rollback is intentionally forward-only: preserve catalog history and reviewed import records.');
    }
};
