<?php

namespace App\Http\Controllers;

use App\Enums\PaymentChannel;
use App\Models\Order;
use App\Services\Midtrans;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\URL;
use RuntimeException;

class MidtransPaymentController extends Controller
{
    /**
     * Gets a Snap token for the payment that is due; the tracking page then opens Snap with it.
     */
    public function __invoke(Order $order, Midtrans $midtrans): RedirectResponse
    {
        abort_unless($midtrans->enabled(), 404);

        $payment = $order->startPayment(PaymentChannel::Midtrans);
        $trackingUrl = URL::signedRoute('orders.track', $order);

        if ($payment->snap_token === null) {
            try {
                $payment->snap_token = $midtrans->snapToken($payment, $trackingUrl);
                $payment->save();
            } catch (ConnectionException|RequestException|RuntimeException $exception) {
                report($exception);
                $payment->markFailed();

                return redirect($trackingUrl)->withErrors([
                    'payment' => __('Midtrans did not respond. Try again in a minute, or pay by transfer.'),
                ]);
            }
        }

        return redirect($trackingUrl)->with('snap_token', $payment->snap_token);
    }
}
