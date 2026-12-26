<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AddCartItemRequest;
use App\Http\Requests\UpdateCartItemRequest;
use App\Http\Resources\CartResource;
use App\Http\Traits\ApiResponse;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CartController extends Controller
{
    use ApiResponse;

    public function show(Request $request): JsonResponse
    {
        $cart = Cart::firstOrCreate([
            'user_id' => $request->user()->id,
        ]);

        $cart->load('items.product');

        return $this->successResponse(
            new CartResource($cart),
            'Cart fetched successfully'
        );
    }

    public function addItem(AddCartItemRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $user = $request->user();

        [$cart, $created] = DB::transaction(function () use ($user, $validated) {
            $cart = Cart::firstOrCreate([
                'user_id' => $user->id,
            ]);

            $product = Product::findOrFail($validated['product_id']);

            if (! $product->is_active) {
                throw ValidationException::withMessages([
                    'product_id' => ['This product is currently unavailable.'],
                ]);
            }

            $existingItem = CartItem::where('cart_id', $cart->id)
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->first();

            $newQuantity = ($existingItem?->quantity ?? 0) + $validated['quantity'];

            if ($newQuantity > $product->quantity) {
                throw ValidationException::withMessages([
                    'quantity' => ['Requested quantity exceeds available stock.'],
                ]);
            }

            if ($existingItem) {
                $existingItem->update(['quantity' => $newQuantity]);
                $created = false;
            } else {
                CartItem::create([
                    'cart_id' => $cart->id,
                    'product_id' => $product->id,
                    'quantity' => $newQuantity,
                ]);
                $created = true;
            }

            return [$cart, $created];
        });

        $cart->load('items.product');

        return $this->successResponse(
            new CartResource($cart),
            $created ? 'Item added to cart' : 'Cart item quantity updated',
            $created ? 201 : 200
        );
    }

    public function updateItem(UpdateCartItemRequest $request, CartItem $cartItem): JsonResponse
    {
        $this->authorize('update', $cartItem);

        $validated = $request->validated();

        DB::transaction(function () use ($cartItem, $validated) {
            $item = CartItem::where('id', $cartItem->id)
                ->lockForUpdate()
                ->firstOrFail();

            $product = Product::findOrFail($item->product_id);

            if (! $product->is_active) {
                throw ValidationException::withMessages([
                    'product_id' => ['This product is currently unavailable.'],
                ]);
            }

            if ($validated['quantity'] > $product->quantity) {
                throw ValidationException::withMessages([
                    'quantity' => ['Requested quantity exceeds available stock.'],
                ]);
            }

            $item->update(['quantity' => $validated['quantity']]);
        });

        $cart = $cartItem->cart->load('items.product');

        return $this->successResponse(
            new CartResource($cart),
            'Cart item updated successfully'
        );
    }

    public function removeItem(CartItem $cartItem): Response
    {
        $this->authorize('delete', $cartItem);

        $cartItem->delete();

        return response()->noContent();
    }

    public function clear(Request $request): Response
    {
        $cart = $request->user()->cart;

        if ($cart) {
            $cart->items()->delete();
        }

        return response()->noContent();
    }
}
