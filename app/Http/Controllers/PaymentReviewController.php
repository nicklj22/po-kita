<?php

namespace App\Http\Controllers;

use App\Enums\FulfillmentStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentChannel;
use App\Enums\PaymentStatus;
use App\Http\Requests\RejectPaymentRequest;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PaymentReviewController extends Controller
{
    public function index(Request $request): View
    {
        $storeId = $request->user()->store->id;

        return view('payments.index', [
            'proofs' => Payment::query()
                ->where('method', PaymentChannel::Manual)
                ->where('status', PaymentAttemptStatus::Pending)
                ->whereRelation('order.batch', 'store_id', $storeId)
                ->with('order.batch')
                ->oldest()
                ->oldest('id')
                ->get(),
            'downPaymentOrders' => Order::query()
                ->where('payment_status', PaymentStatus::DpPaid)
                ->whereIn('fulfillment_status', [FulfillmentStatus::Pending, FulfillmentStatus::Processing])
                ->whereRelation('batch', 'store_id', $storeId)
                ->with('batch')
                ->oldest()
                ->oldest('id')
                ->get(),
            // A buyer can pay one part twice, by transfer and through Midtrans. Refunded and completed orders are settled.
            'overpaidOrders' => Order::query()
                ->whereColumn('amount_paid', '>', 'subtotal')
                ->where('payment_status', '!=', PaymentStatus::Refunded)
                ->where('fulfillment_status', '!=', FulfillmentStatus::Completed)
                ->whereRelation('batch', 'store_id', $storeId)
                ->with('batch')
                ->oldest()
                ->oldest('id')
                ->get(),
        ]);
    }

    public function approve(Request $request, Payment $payment): RedirectResponse
    {
        if (! $payment->approve($request->user())) {
            return back()->withErrors(['payment' => __('The proof for order :code was already checked, so nothing changed.', ['code' => $payment->order->code])]);
        }

        return back()->with('status', __('Payment for order :code approved.', ['code' => $payment->order->code]));
    }

    public function reject(RejectPaymentRequest $request, Payment $payment): RedirectResponse
    {
        if (! $payment->reject($request->user(), $request->string('reason')->value())) {
            return back()->withErrors(['payment' => __('The proof for order :code was already checked, so nothing changed.', ['code' => $payment->order->code])]);
        }

        return back()->with('status', __('Proof for order :code rejected. The buyer sees your reason and can upload a new one.', ['code' => $payment->order->code]));
    }
}
