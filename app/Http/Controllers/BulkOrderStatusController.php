<?php

namespace App\Http\Controllers;

use App\Enums\FulfillmentStatus;
use App\Http\Requests\BulkOrderStatusRequest;
use App\Models\Batch;
use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class BulkOrderStatusController extends Controller
{
    /**
     * Moves each selected order on its own, so one order that cannot move does not hold back the rest.
     */
    public function __invoke(BulkOrderStatusRequest $request, Batch $batch): RedirectResponse
    {
        $status = $request->enum('status', FulfillmentStatus::class);
        $moved = 0;
        $skipped = [];

        foreach ($batch->orders()->whereKey($request->input('orders'))->oldest('id')->get() as $order) {
            /** @var Order $order */
            try {
                $order->updateFulfillmentStatus($status);
                $moved++;
            } catch (ValidationException $exception) {
                $skipped[] = ['code' => $order->code, 'reason' => $exception->getMessage()];
            }
        }

        return back()
            ->with('status', trans_choice('{0} No orders moved to :status.|{1} 1 order moved to :status.|[2,*] :count orders moved to :status.', $moved, [
                'status' => $status->label(),
            ]))
            ->with('skipped', $skipped);
    }
}
