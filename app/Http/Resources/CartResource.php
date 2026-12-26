<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CartResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $items = $this->relationLoaded('items') ? $this->items : collect();

        $total = $items->sum(
            fn ($item) => (float) $item->product->price * $item->quantity
        );

        return [
            'id' => $this->id,
            'items' => CartItemResource::collection($items),
            'total' => number_format($total, 2, '.', ''),
        ];
    }
}
