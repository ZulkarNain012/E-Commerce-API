<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Order;

class OrderPolicy
{
    /**
     * View orders list
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * View a particular order
     */
    public function view(User $user, Order $order): bool
    {
        // Admin can view every order
        if ($user->role === 'admin') {
            return true;
        }

        // Customer can view only their own order
        return (int) $user->id === (int) $order->user_id;
    }

    /**
     * Only admin can update order status
     */
    public function updateStatus(User $user, Order $order): bool
    {
        return $user->role === 'admin';
    }

    /**
     * Only the owning customer can cancel their order
     */
    public function cancel(User $user, Order $order): bool
    {
        return $user->role === 'customer' && (int) $user->id === (int) $order->user_id;
    }
}
