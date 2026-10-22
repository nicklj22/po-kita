<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateTrackingNumberRequest;
use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function show(Order $order): View
    {
        return view('orders.show', [
            'order' => $order->load(['batch', 'items']),
            'payments' => $order->payments()->oldest()->oldest('id')->get(),
        ]);
    }

    public function update(UpdateTrackingNumberRequest $request, Order $order): RedirectResponse
    {
        $order->update(['tracking_number' => $request->validated('tracking_number')]);

        return back()->with('status', $order->tracking_number === null
            ? __('Tracking number removed.')
            : __('Tracking number saved.'));
    }
}
