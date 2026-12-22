<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BatchOrderController extends Controller
{
    public function __invoke(Request $request, Batch $batch): View|RedirectResponse
    {
        $filters = array_filter($request->only(['payment', 'fulfillment', 'search']), is_string(...));

        $batch->expireOverdueOrders();

        $orders = $batch->orders()
            ->filter($filters)
            ->with('items')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        // Moving every order on the last page of a filtered list empties that page.
        if ($orders->isEmpty() && $orders->currentPage() > 1) {
            $request->session()->reflash();

            return redirect()->to($orders->url($orders->lastPage()));
        }

        return view('batches.orders', [
            'batch' => $batch,
            'filters' => $filters,
            'hasOrders' => $batch->orders()->exists(),
            'orders' => $orders,
        ]);
    }
}
