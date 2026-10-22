<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\RedirectResponse;

class FinalPaymentRequestController extends Controller
{
    public function __invoke(Order $order): RedirectResponse
    {
        $order->requestFinalPayment();

        return back()->with('status', __('Order :code is ready. The buyer can now pay the remaining :amount.', [
            'code' => $order->code,
            'amount' => rupiah($order->amountDue()),
        ]));
    }
}
