<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MerchantProduct extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['price' => 'float', 'stock' => 'float', 'active' => 'boolean'];

    public function catalogProduct()
    {
        return $this->belongsTo(CatalogProduct::class);
    }

    /**
     * A foto vive no catálogo central (uma única cópia para todas as lojas) —
     * só usa a foto própria da loja se ela tiver colocado uma manualmente.
     */
    public function effectiveImage(): ?string
    {
        return $this->image_url ?: $this->catalogProduct?->image_url;
    }

    public function effectiveCategory(): ?string
    {
        return $this->category ?: $this->catalogProduct?->category;
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id, 'gtin' => $this->gtin, 'sku' => $this->sku, 'name' => $this->name,
            'description' => $this->description, 'category' => $this->effectiveCategory(), 'unit' => $this->unit,
            'price' => $this->price, 'stock' => $this->stock, 'image_url' => $this->effectiveImage(), 'active' => $this->active,
        ];
    }
}
