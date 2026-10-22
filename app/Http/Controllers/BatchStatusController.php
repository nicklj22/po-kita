<?php

namespace App\Http\Controllers;

use App\Enums\BatchStatus;
use App\Http\Requests\UpdateBatchStatusRequest;
use App\Models\Batch;
use Illuminate\Http\RedirectResponse;

class BatchStatusController extends Controller
{
    public function __invoke(UpdateBatchStatusRequest $request, Batch $batch): RedirectResponse
    {
        $batch->updateStatus(BatchStatus::from($request->validated('status')));

        return to_route('batches.show', $batch)
            ->with('status', __('The batch is now :status.', ['status' => strtolower($batch->status->label())]));
    }
}
