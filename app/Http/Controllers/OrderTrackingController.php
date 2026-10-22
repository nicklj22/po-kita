<?php

namespace App\Http\Controllers;

use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentChannel;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Midtrans;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class OrderTrackingController extends Controller
{
    /**
     * Buyers have no account, so the signed link is their only key to the order.
     * Opening it also confirms pending Midtrans payments, because a laptop gets no webhooks.
     * The page waits at most 5 seconds per attempt, and an attempt whose check failed is skipped for a minute,
     * so refreshing while Midtrans is slow or down neither waits each time nor logs each time.
     */
    public function __invoke(Order $order, Midtrans $midtrans): View
    {
        if ($midtrans->enabled()) {
            $order->payments()
                ->where('method', PaymentChannel::Midtrans)
                ->where('status', PaymentAttemptStatus::Pending)
                ->get()
                ->reject(fn (Payment $payment) => Cache::has("midtrans-check-failed:{$payment->id}"))
                ->each(fn (Payment $payment) => rescue(
                    fn () => $midtrans->sync($payment, timeout: 5),
                    fn () => Cache::put("midtrans-check-failed:{$payment->id}", true, now()->addMinute()),
                ));

            $order->refresh();
        }

        return view('orders.track', [
            'order' => $order->load('batch.store.paymentMethods', 'batch.store.user', 'items', 'payments'),
            'midtrans' => $midtrans->enabled(),
        ]);
    }
}
