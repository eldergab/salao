<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceTransfer extends Model
{
    protected $fillable = [
        'source_account_id', 'destination_account_id',
        'created_by', 'reference', 'amount_cents',
        'transferred_at', 'description'
    ];

    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'transferred_at' => 'datetime',
            'reversed_at' => 'datetime',
        ];
    }

    public function salon(): BelongsTo
    {
        return $this->belongsTo(Salon::class);
    }

    public function sourceAccount(): BelongsTo
    {
        return $this->belongsTo(FinanceAccount::class, 'source_account_id');
    }

    public function destinationAccount(): BelongsTo
    {
        return $this->belongsTo(FinanceAccount::class, 'destination_account_id');
    }


    public function reversedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }
}
