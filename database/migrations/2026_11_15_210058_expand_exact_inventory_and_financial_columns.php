<?php

use App\Services\LegacyNumericConversion;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('numeric_conversion_audits')) {
            Schema::create('numeric_conversion_audits', function (Blueprint $table): void {
                $table->id();
                $table->string('source_table', 64);
                $table->unsignedBigInteger('source_id');
                $table->string('source_column', 64);
                $table->string('target_column', 64);
                $table->string('source_hash', 64);
                $table->text('source_text');
                $table->string('status', 20);
                $table->string('reason')->nullable();
                $table->string('policy_version', 32);
                $table->unique(['source_table', 'source_id', 'source_column'], 'numeric_source_unique');
            });
        }
        foreach (LegacyNumericConversion::columns() as $name => $columns) {
            foreach ($columns as [$column]) {
                if (! Schema::hasColumn($name, $column)) {
                    Schema::table($name, fn (Blueprint $table) => $table->bigInteger($column)->nullable());
                }
            }
        }
        (new LegacyNumericConversion)->run();
    }

    public function down(): void
    {
        throw new LogicException('Exact numeric history requires a verified restore or forward fix; destructive rollback is unavailable.');
    }
};
