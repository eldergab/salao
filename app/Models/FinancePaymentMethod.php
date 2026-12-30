<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinancePaymentMethod extends Model
{
    protected $fillable = ['name', 'type', 'installments_limit', 'active'];

    protected function casts(): array
    {
        return [
            'installments_limit' => 'integer',
            'active' => 'boolean',
        ];
    }

    public function salon(): BelongsTo
    {
        return $this->belongsTo(Salon::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(FinanceTransaction::class, 'payment_method_id');
    }
}
