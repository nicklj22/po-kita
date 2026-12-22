<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;

class PaymentPolicy
{
    /**
     * Determine whether the user can see a transfer proof and approve or reject it.
     */
    public function review(User $user, Payment $payment): bool
    {
        return $payment->order->batch->store_id === $user->store?->id;
    }
}
