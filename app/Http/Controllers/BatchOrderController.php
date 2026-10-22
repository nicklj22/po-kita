<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BatchOrderController extends Controller
{
    public function __invoke(Request $request, Batch $batch): View
    {
        $filters = array_filter($request->only(['payment', 'fulfillment', 'search']), is_string(...));

        return view('batches.orders', [
            'batch' => $batch,
            'filters' => $filters,
            'hasOrders' => $batch->orders()->exists(),
            'orders' => $batch->orders()
                ->filter($filters)
                ->with('items')
                ->latest('id')
                ->paginate(25)
                ->withQueryString(),
        ]);
    }
}
