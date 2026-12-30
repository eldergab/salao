<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinanceAccount extends Model
{
    protected $fillable = [
        'name', 'type', 'bank_name', 'agency',
        'account_number', 'pix_key', 'opening_balance_cents',
        'opening_balance_date', 'active', 'notes'
    ];

    protected function casts(): array
    {
        return [
            'opening_balance_cents' => 'integer',
            'opening_balance_date' => 'date',
            'active' => 'boolean',
        ];
    }

    public function salon(): BelongsTo
    {
        return $this->belongsTo(Salon::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(FinanceTransaction::class, 'account_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(FinanceAccountEntry::class, 'account_id');
    }

    public function getCurrentBalanceCentsAttribute(): int
    {
        $credits = $this->entries()
            ->where('direction', 'credit')
            ->sum('amount_cents');

        $debits = $this->entries()
            ->where('direction', 'debit')
            ->sum('amount_cents');

        return (int) $this->opening_balance_cents
            + (int) $credits
            - (int) $debits;
    }

}