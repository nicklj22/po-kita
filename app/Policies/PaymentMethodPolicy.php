<?php

namespace App\Policies;

use App\Enums\BatchStatus;
use App\Models\Batch;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\Midtrans;
use Illuminate\Auth\Access\Response;

class PaymentMethodPolicy
{
    /**
     * Determine whether the user can update the payment method.
     */
    public function update(User $user, PaymentMethod $paymentMethod): bool
    {
        return $paymentMethod->store_id === $user->store?->id;
    }

    /**
     * Determine whether the user can delete the payment method. Opening a batch needs an account when
     * Midtrans is off, so the last one stays while a batch is open.
     */
    public function delete(User $user, PaymentMethod $paymentMethod): Response
    {
        if (! $this->update($user, $paymentMethod)) {
            return Response::deny();
        }

        $buyersNeedIt = ! app(Midtrans::class)->enabled()
            && PaymentMethod::where('store_id', $paymentMethod->store_id)->count() === 1
            && Batch::where('store_id', $paymentMethod->store_id)->where('status', BatchStatus::Open)->where('closes_at', '>', now())->exists();

        return $buyersNeedIt
            ? Response::deny(__('A batch is open and its buyers pay by transfer, so keep at least one account. Add another account before you delete this one.'))
            : Response::allow();
    }
}
