<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Preenche o SKU dos produtos antigos que ainda não possuem código.
        DB::table('products')
            ->where(function ($query) {
                $query->whereNull('sku')->orWhere('sku', '');
            })
            ->orderBy('id')
            ->chunkById(200, function ($products) {
                foreach ($products as $product) {
                    $sku = 'LUM-' . str_pad(
                        (string) $product->id,
                        6,
                        '0',
                        STR_PAD_LEFT
                    );

                    DB::table('products')
                        ->where('id', $product->id)
                        ->where(function ($query) {
                            $query->whereNull('sku')->orWhere('sku', '');
                        })
                        ->update(['sku' => $sku]);
                }
            });
    }

    public function down(): void
    {
        // Não remove os códigos gerados: isso preserva a identificação
        // dos produtos mesmo se esta migration for revertida.
    }
};
