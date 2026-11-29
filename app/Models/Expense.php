<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\ExpenseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    /** @use HasFactory<ExpenseFactory> */
    use BelongsToTenant, HasFactory;

    protected static function booted(): void
    {
        $protect = static function (self $record): void {
            abort_if($record->getRawOriginal('policy_version') !== null, 409, 'retail.immutable');
        };
        static::updating($protect);
        static::deleting($protect);
    }

    protected $fillable = [
        'tenant_id',
        'category',
        'title',
        'amount',
        'expense_date',
        'notes',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'expense_date' => 'date',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
