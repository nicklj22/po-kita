<?php

namespace App\Http\Controllers;

use App\Http\Requests\UploadPaymentProofRequest;
use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class OrderRefundController extends Controller
{
    /**
     * Saves the seller's proof that the money is back with the buyer.
     */
    public function __invoke(UploadPaymentProofRequest $request, Order $order): RedirectResponse
    {
        $proof = $request->validated('proof');
        $path = $proof instanceof UploadedFile ? $proof->store('refunds', 'private') : false;

        if ($path === false) {
            return back()->withErrors(['proof' => __('The proof could not be saved. Please try again.')]);
        }

        try {
            $refund = $order->markRefunded($path);
        } catch (ValidationException $exception) {
            Storage::disk('private')->delete($path);

            throw $exception;
        }

        return back()->with('status', __('Refund of :amount for order :code saved.', ['amount' => rupiah($refund->amount), 'code' => $order->code]));
    }
}
