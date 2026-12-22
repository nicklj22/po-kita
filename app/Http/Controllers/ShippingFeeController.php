<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ShippingFeeController extends Controller
{
    public function __invoke(Request $request, Order $order): RedirectResponse
    {
        $input = $request->validate(
            ['shipping_fee' => ['required', 'integer', 'min:0', 'max:10000000']],
            attributes: ['shipping_fee' => __('shipping fee')],
        );

        $order->setShippingFee((int) $input['shipping_fee']);

        return back()->with('status', __('Shipping fee for order :code saved.', ['code' => $order->code]));
    }
}
