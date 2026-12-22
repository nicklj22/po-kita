<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use Illuminate\Http\Response;

class BatchQrCodeController extends Controller
{
    /**
     * A PNG, because Instagram does not take SVG files.
     */
    public function __invoke(Batch $batch): Response
    {
        return response(qr_png(route('batches.public', $batch)), headers: ['Content-Type' => 'image/png']);
    }
}
