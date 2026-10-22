<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use Illuminate\View\View;

class BatchRecapController extends Controller
{
    public function __invoke(Batch $batch): View
    {
        return view('batches.recap', [
            'batch' => $batch,
            'recap' => $batch->recap(),
            'committedCount' => $batch->orders()->committed()->count(),
            'waitingCount' => $batch->unpaidOrders()->count(),
        ]);
    }
}
