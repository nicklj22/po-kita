<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\RedirectResponse;

class OrderRefundController extends Controller
{
    public function __invoke(Order $order): RedirectResponse
    {
        $order->markRefunded();

        return back()->with('status', __('Order :code is marked refunded.', ['code' => $order->code]));
    }
}
