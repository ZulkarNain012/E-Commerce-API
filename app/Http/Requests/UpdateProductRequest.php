<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $product = $this->route('product');

        return [
            'category_id' => 'sometimes|required|integer|exists:categories,id',

            'name' => 'sometimes|required|string|max:255',

            'slug' => 'sometimes|required|string|max:255|unique:products,slug,' . $product->id,

            'description' => 'sometimes|nullable|string',

            'price' => 'sometimes|required|numeric|min:0',

            'quantity' => 'sometimes|required|integer|min:0',

            'is_active' => 'sometimes|boolean',
        ];
    }
}