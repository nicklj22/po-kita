<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Services\Midtrans;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MidtransNotificationController extends Controller
{
    /**
     * The notification body is only a hint: the status applied comes from the Get Status API.
     */
    public function __invoke(Request $request, Midtrans $midtrans): Response
    {
        abort_unless($midtrans->hasValidSignature($request), 403);

        $payment = Payment::query()->where('gateway_order_id', $request->string('order_id')->value())->firstOrFail();

        $payment->applyGatewayStatus($midtrans->status((string) $payment->gateway_order_id) ?? abort(404));

        return response('OK');
    }
}
