<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function viewAnyAdmin(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, Order $order): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($order->user_id === null) {
            return false;
        }

        return (int) $order->user_id === (int) $user->id;
    }

    public function update(User $user, Order $order): bool
    {
        return $user->isAdmin();
    }

    public function confirmPayment(User $user, Order $order): bool
    {
        return $user->isAdmin();
    }

    public function cancel(User $user, Order $order): bool
    {
        return $user->isAdmin();
    }

    public function markShipped(User $user, Order $order): bool
    {
        return $user->isAdmin();
    }

    public function markDelivered(User $user, Order $order): bool
    {
        return $user->isAdmin();
    }

    public function updateTracking(User $user, Order $order): bool
    {
        return $user->isAdmin();
    }

    public function updateInternalNotes(User $user, Order $order): bool
    {
        return $user->isAdmin();
    }

    public function revokeGuestToken(User $user, Order $order): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Order $order): bool
    {
        return false;
    }

    public function forceDelete(User $user, Order $order): bool
    {
        return false;
    }
}
