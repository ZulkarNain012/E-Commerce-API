<?php

namespace App\Policies;

use App\Models\CartItem;
use App\Models\User;

class CartItemPolicy
{
    public function update(User $user, CartItem $cartItem): bool
    {
        return (int) $user->id === (int) $cartItem->cart->user_id;
    }

    public function delete(User $user, CartItem $cartItem): bool
    {
        return (int) $user->id === (int) $cartItem->cart->user_id;
    }
}
