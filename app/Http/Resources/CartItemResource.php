<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CartItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $unitPrice = (float) $this->product->price;

        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'quantity' => $this->quantity,
            'unit_price' => number_format($unitPrice, 2, '.', ''),
            'subtotal' => number_format($unitPrice * $this->quantity, 2, '.', ''),
            'product' => [
                'id' => $this->product->id,
                'name' => $this->product->name,
                'slug' => $this->product->slug,
                'price' => $this->product->price,
                'stock' => $this->product->quantity,
                'is_active' => $this->product->is_active,
                'image_url' => $this->product->image_url
                    ? asset('storage/' . $this->product->image_url)
                    : null,
            ],
        ];
    }
}
