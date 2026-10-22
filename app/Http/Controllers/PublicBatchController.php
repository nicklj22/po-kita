<?php

namespace App\Http\Controllers;

use App\Enums\BatchStatus;
use App\Models\Batch;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PublicBatchController extends Controller
{
    /**
     * A draft is visible only to its seller, as a preview.
     */
    public function __invoke(Request $request, Batch $batch): View
    {
        abort_if($batch->status === BatchStatus::Draft && ! $request->user()?->can('update', $batch), 404);

        return view('public.batch', ['batch' => $batch->load(['store.user', 'products' => fn ($products) => $products->orderBy('id')])]);
    }
}
