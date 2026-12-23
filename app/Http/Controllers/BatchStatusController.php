<?php

namespace App\Http\Controllers;

use App\Enums\BatchStatus;
use App\Enums\FulfillmentStatus;
use App\Http\Requests\UpdateBatchStatusRequest;
use App\Models\Batch;
use App\Notifications\OrderCancelled;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Notification;

class BatchStatusController extends Controller
{
    public function __invoke(UpdateBatchStatusRequest $request, Batch $batch): RedirectResponse
    {
        $status = BatchStatus::from($request->validated('status'));
        $batch->updateStatus($status);

        if ($status === BatchStatus::Cancelled) {
            // Orders that are on their way or already with the buyer go on as they were.
            $orders = $batch->activeOrders()
                ->whereIn('fulfillment_status', [FulfillmentStatus::Pending, FulfillmentStatus::Processing, FulfillmentStatus::Ready])
                ->get();

            // After the response, because without a queue worker every email is sent right here, one by one.
            defer(fn () => Notification::send($orders, new OrderCancelled));
        }

        return to_route('batches.show', $batch)
            ->with('status', __('The batch is now :status.', ['status' => strtolower($batch->status->label())]));
    }
}
