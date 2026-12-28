<?php

use App\Http\Controllers\Api\V1\Merchant\MerchantController;
use App\Http\Controllers\Api\V1\Merchant\ProductController;
use App\Http\Controllers\Api\V1\Merchant\SaleController;
use App\Http\Middleware\EnsureMerchant;
use Illuminate\Support\Facades\Route;

// ---- COMERCIANTE (versão C): loja, produtos, PDV e pedidos ----
Route::prefix('v1/merchant')->middleware(['auth:sanctum', EnsureMerchant::class])->group(function () {
    Route::get('/me', [MerchantController::class, 'show']);
    Route::put('/me', [MerchantController::class, 'update']);
    Route::get('/pix', [MerchantController::class, 'pix']);

    Route::get('/products', [ProductController::class, 'index']);
    Route::get('/products/code/{code}', [ProductController::class, 'byCode'])->where('code', '.+');
    Route::post('/products', [ProductController::class, 'store']);
    Route::post('/products/import', [ProductController::class, 'import']);
    Route::get('/catalog/{gtin}', [ProductController::class, 'catalog'])->where('gtin', '[0-9]{8,14}');
    Route::get('/catalog-search', [ProductController::class, 'catalogSearch']);
    Route::put('/products/{product}', [ProductController::class, 'update']);
    Route::delete('/products/{product}', [ProductController::class, 'destroy']);

    Route::post('/delivery-quote', [SaleController::class, 'quote']);
    Route::post('/sales', [SaleController::class, 'store']);
    Route::get('/orders', [SaleController::class, 'index']);
    Route::get('/orders/{order}', [SaleController::class, 'show']);
    Route::post('/orders/{order}/confirm-payment', [SaleController::class, 'confirmPayment']);
    Route::post('/orders/{order}/status', [SaleController::class, 'status']);
    Route::post('/orders/{order}/cancel', [SaleController::class, 'cancel']);
    Route::post('/orders/{order}/redispatch', [SaleController::class, 'redispatch']);
});

// ---- CLIENTE (versão A): "Seus preços" ----
Route::prefix('v1/shop')->middleware(['auth:sanctum', \App\Http\Middleware\EnsureRole::class . ':cliente'])->group(function () {
    Route::get('/merchants', [\App\Http\Controllers\Api\V1\Shop\ShopController::class, 'merchants']);
    Route::get('/merchants/{merchant}/products', [\App\Http\Controllers\Api\V1\Shop\ShopController::class, 'products']);
    Route::post('/merchants/{merchant}/quote', [\App\Http\Controllers\Api\V1\Shop\ShopController::class, 'quote']);
    Route::get('/orders', [\App\Http\Controllers\Api\V1\Shop\ShopController::class, 'index']);
    Route::post('/orders', [\App\Http\Controllers\Api\V1\Shop\ShopController::class, 'store']);
    Route::get('/orders/{order}', [\App\Http\Controllers\Api\V1\Shop\ShopController::class, 'show']);
    Route::post('/orders/{order}/informed', [\App\Http\Controllers\Api\V1\Shop\ShopController::class, 'informed']);
    Route::post('/orders/{order}/cancel', [\App\Http\Controllers\Api\V1\Shop\ShopController::class, 'cancel']);
});
