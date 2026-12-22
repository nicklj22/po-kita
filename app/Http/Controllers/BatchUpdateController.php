<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\BatchUpdate;
use App\Notifications\BatchAnnouncement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;

class BatchUpdateController extends Controller
{
    /**
     * Shows the news on the order pages of the batch and emails it to the buyers who gave an address.
     */
    public function store(Request $request, Batch $batch): RedirectResponse
    {
        $update = $batch->updates()->create($request->validate(
            ['message' => ['required', 'string', 'max:1000']],
            attributes: ['message' => __('message')],
        ));

        $orders = $batch->ordersToEmail();

        // After the response, because without a queue worker every email is sent right here, one by one.
        defer(fn () => Notification::send($orders, new BatchAnnouncement($update)));

        return to_route('batches.show', $batch)->with('status', trans_choice(
            '{0} News posted on the order pages.|{1} News posted on the order pages and emailed to 1 buyer.|[2,*] News posted on the order pages and emailed to :count buyers.',
            $orders->count(),
        ));
    }

    public function destroy(Batch $batch, BatchUpdate $update): RedirectResponse
    {
        $update->delete();

        return to_route('batches.show', $batch)->with('status', __('News removed.'));
    }
}
