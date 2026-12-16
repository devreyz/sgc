<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductBriefResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'icon_url' => $this->when($this->resource->relationLoaded('globalProduct'), fn () => $this->icon_url),
            'sku' => $this->sku,
            'sale_price' => 0,
            'current_stock' => $this->current_stock,
            'unit' => $this->unit,
        ];
    }
}
