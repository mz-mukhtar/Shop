<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_lines', function (Blueprint $t): void {
            $t->unsignedBigInteger('discount_minor')->nullable();
        });
        Schema::table('customers', function (Blueprint $t): void {
            $t->unsignedInteger('lock_version')->default(1);
        });
        Schema::table('expenses', function (Blueprint $t): void {
            $t->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->foreignId('reversal_of')->nullable()->unique()->constrained('expenses')->restrictOnDelete();
            $t->timestamp('posted_at')->nullable();
            $t->string('policy_version', 32)->nullable();
            $t->index(['tenant_id', 'expense_date', 'id']);
        });
    }

    public function down(): void
    {
        throw new LogicException('Restore a verified backup to recover expense history.');
    }
};
