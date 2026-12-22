<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Refund;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RefundProofController extends Controller
{
    /**
     * For the seller, and for the buyer through a signed link. The route finds the refund within the order only.
     */
    public function __invoke(Order $order, Refund $refund): StreamedResponse
    {
        return Storage::disk('private')->response($refund->proof_path, headers: ['X-Content-Type-Options' => 'nosniff']);
    }
}
