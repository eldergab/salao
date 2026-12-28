<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CatalogProduct extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['verified' => 'boolean'];

    public function toApi(): array
    {
        return [
            'id' => $this->id, 'gtin' => $this->gtin, 'name' => $this->name, 'brand' => $this->brand, 'category' => $this->category,
            'ncm' => $this->ncm, 'image_url' => $this->image_url, 'source' => $this->source, 'verified' => $this->verified,
        ];
    }
}
