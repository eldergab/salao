<?php

use App\Models\CatalogProduct;
use App\Models\MerchantProduct;
use App\Services\CatalogService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchant_products', function (Blueprint $t) {
            $t->unsignedBigInteger('catalog_product_id')->nullable()->after('gtin')->index();
            $t->foreign('catalog_product_id')->references('id')->on('catalog_products')->nullOnDelete();
        });

        // Liga os produtos já cadastrados ao catálogo central, aproveitando o que cada
        // loja já tinha digitado (nome/foto) para alimentar o catálogo pela 1ª vez.
        $catalog = new CatalogService();
        MerchantProduct::whereNotNull('gtin')->where('gtin', '!=', '')->whereNull('catalog_product_id')
            ->chunkById(200, function ($produtos) use ($catalog) {
                foreach ($produtos as $p) {
                    $linked = $catalog->ensure($p->gtin, $p->name, $p->category, $p->image_url);
                    if ($linked) {
                        $p->update(['catalog_product_id' => $linked->id]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('merchant_products', function (Blueprint $t) {
            $t->dropForeign(['catalog_product_id']);
            $t->dropColumn('catalog_product_id');
        });
    }
};
