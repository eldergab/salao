<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $fillable = [
        'salon_id',
        'name',
        'sku',
        'quantity',
        'minimum_quantity',
        'cost_cents',
        'sale_cents',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'minimum_quantity' => 'decimal:3',
            'active' => 'boolean',
        ];
    }

    /**
     * Gera um SKU automaticamente depois que o produto recebe seu ID.
     * O ID é único no sistema, portanto o SKU também será único.
     */
    protected static function booted(): void
    {
        static::created(function (Product $product): void {
            if (trim((string) $product->sku) !== '') {
                return;
            }

            $sku = 'LUM-' . str_pad(
                (string) $product->getKey(),
                6,
                '0',
                STR_PAD_LEFT
            );

            $product->forceFill(['sku' => $sku])->saveQuietly();
        });
    }
}
