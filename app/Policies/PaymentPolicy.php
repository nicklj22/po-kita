<?php

namespace App\Policies;

use App\Enums\PaymentChannel;
use App\Models\Payment;
use App\Models\User;

class PaymentPolicy
{
    /**
     * Determine whether the user can see a transfer proof and approve or reject it.
     * Midtrans payments are confirmed by the server only.
     */
    public function review(User $user, Payment $payment): bool
    {
        return $payment->method === PaymentChannel::Manual
            && $payment->order->batch->store_id === $user->store?->id;
    }
}
