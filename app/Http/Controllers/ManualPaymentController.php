<?php

namespace App\Http\Controllers;

use App\Enums\PaymentChannel;
use App\Http\Requests\UploadPaymentProofRequest;
use App\Models\Order;
use App\Notifications\ProofUploaded;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

class ManualPaymentController extends Controller
{
    /**
     * Saves the buyer's transfer proof for the seller to check.
     */
    public function __invoke(UploadPaymentProofRequest $request, Order $order): RedirectResponse
    {
        $proof = $request->validated('proof');
        $path = $proof instanceof UploadedFile ? $proof->store('proofs', 'private') : false;

        if ($path === false) {
            return back()->withErrors(['proof' => __('The proof could not be saved. Please try again.')]);
        }

        try {
            $payment = $order->startPayment(PaymentChannel::Manual, $path);
        } catch (ValidationException $exception) {
            Storage::disk('private')->delete($path);

            throw $exception;
        }

        $order->batch->store->user->notify(new ProofUploaded($payment));

        return redirect(URL::signedRoute('orders.track', $order))->with('status', 'proof-sent');
    }
}
