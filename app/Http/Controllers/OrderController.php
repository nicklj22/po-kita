<?php

namespace App\Http\Controllers;

use App\Enums\DeliveryMethod;
use App\Enums\FulfillmentStatus;
use App\Http\Requests\UpdateTrackingNumberRequest;
use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function show(Order $order): View
    {
        $order->expireIfOverdue();

        return view('orders.show', [
            'order' => $order->load(['batch', 'review', 'items' => fn ($items) => $items->oldest('id'), 'refunds' => fn ($refunds) => $refunds->oldest('id')]),
            'payments' => $order->payments()->oldest()->oldest('id')->get(),
            'events' => $order->events()->with('user')->latest('created_at')->latest('id')->get(),
        ]);
    }

    public function update(UpdateTrackingNumberRequest $request, Order $order): RedirectResponse
    {
        if ($order->delivery_method === DeliveryMethod::Pickup
            || ! in_array($order->fulfillment_status, [FulfillmentStatus::Shipped, FulfillmentStatus::Completed], true)) {
            throw ValidationException::withMessages(['tracking_number' => __('Only an order that has shipped has a tracking number.')]);
        }

        $order->update(['tracking_number' => $request->validated('tracking_number')]);

        return back()->with('status', $order->tracking_number === null
            ? __('Tracking number removed.')
            : __('Tracking number saved.'));
    }
}
