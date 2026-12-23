<?php

namespace App\Policies;

use App\Enums\BatchStatus;
use App\Enums\PaymentStatus;
use App\Models\Batch;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;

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
     * Determine whether the user can delete the payment method. Opening a batch needs an account,
     * so the last one stays while a batch is open or its buyers still have something to pay.
     */
    public function delete(User $user, PaymentMethod $paymentMethod): Response
    {
        if (! $this->update($user, $paymentMethod)) {
            return Response::deny();
        }

        $buyersNeedIt = PaymentMethod::where('store_id', $paymentMethod->store_id)->count() === 1
            && ($this->hasOpenBatch($paymentMethod->store_id) || $this->hasOrdersToPay($paymentMethod->store_id));

        return $buyersNeedIt
            ? Response::deny(__('Buyers still pay you by transfer, so keep at least one account. Add another account before you delete this one.'))
            : Response::allow();
    }

    private function hasOpenBatch(int $storeId): bool
    {
        return Batch::where('store_id', $storeId)->where('status', BatchStatus::Open)->where('closes_at', '>', now())->exists();
    }

    private function hasOrdersToPay(int $storeId): bool
    {
        return Order::query()
            ->active()
            // A fully paid order without a shipping fee gets one later, and the buyer still pays that.
            ->where(fn (Builder $orders) => $orders
                ->whereIn('payment_status', [PaymentStatus::Unpaid, PaymentStatus::DpPaid])
                ->orWhereNull('shipping_fee'))
            ->whereHas('batch', fn (Builder $batches) => $batches
                ->where('store_id', $storeId)
                ->whereIn('status', [BatchStatus::Open, BatchStatus::Closed, BatchStatus::Fulfilling]))
            ->exists();
    }
}
