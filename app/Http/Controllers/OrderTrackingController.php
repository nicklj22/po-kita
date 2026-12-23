<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\View\View;

class OrderTrackingController extends Controller
{
    /**
     * Buyers have no account, so the signed link is their only key to the order.
     */
    public function __invoke(Order $order): View
    {
        $order->expireIfOverdue();

        return view('orders.track', [
            'order' => $order->load('batch.store.paymentMethods', 'batch.store.user', 'payments', 'review')->load([
                'batch.updates' => fn ($updates) => $updates->latest('id'),
                'items' => fn ($items) => $items->oldest('id'),
                'refunds' => fn ($refunds) => $refunds->oldest('id'),
            ]),
            'events' => $order->events()->latest('created_at')->latest('id')->get(),
        ]);
    }
}
