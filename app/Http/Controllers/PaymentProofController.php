<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentProofController extends Controller
{
    public function __invoke(Payment $payment): StreamedResponse
    {
        abort_if($payment->proof_path === null, 404);

        return Storage::disk('private')->response($payment->proof_path, headers: ['X-Content-Type-Options' => 'nosniff']);
    }
}
