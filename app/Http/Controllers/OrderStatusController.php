<?php

namespace App\Http\Controllers;

use App\Enums\FulfillmentStatus;
use App\Http\Requests\UpdateOrderStatusRequest;
use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class OrderStatusController extends Controller
{
    public function __invoke(UpdateOrderStatusRequest $request, Order $order): RedirectResponse
    {
        $status = $request->enum('status', FulfillmentStatus::class);

        DB::transaction(function () use ($request, $order, $status) {
            $order->updateFulfillmentStatus($status);

            if ($status === FulfillmentStatus::Shipped && $request->filled('tracking_number')) {
                $order->update(['tracking_number' => $request->validated('tracking_number')]);
            }
        });

        return back()->with('status', __('Order :code is now :status.', [
            'code' => $order->code,
            'status' => strtolower($status->label()),
        ]));
    }
}
