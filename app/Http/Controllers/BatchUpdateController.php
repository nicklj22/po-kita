<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\BatchUpdate;
use App\Notifications\BatchAnnouncement;
use App\Notifications\Channels\WhatsAppChannel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;

class BatchUpdateController extends Controller
{
    /**
     * Shows the news on the order pages of the batch, emails it to the buyers who gave an address, and sends it
     * on WhatsApp when a gateway is set up.
     */
    public function store(Request $request, Batch $batch): RedirectResponse
    {
        $update = $batch->updates()->create($request->validate(
            ['message' => ['required', 'string', 'max:1000']],
            attributes: ['message' => __('message')],
        ));

        $emails = $batch->ordersToEmail();
        $chats = $batch->ordersToMessage();

        // After the response, because without a queue worker every email is sent right here, one by one.
        defer(function () use ($emails, $chats, $update) {
            Notification::send($emails, new BatchAnnouncement($update));
            Notification::send($chats, new BatchAnnouncement($update, WhatsAppChannel::class));
        });

        return to_route('batches.show', $batch)->with('status', trans_choice(
            '{0} News posted on the order pages.|{1} News posted on the order pages and emailed to 1 buyer.|[2,*] News posted on the order pages and emailed to :count buyers.',
            $emails->count(),
        ).($chats->isEmpty() ? '' : ' '.trans_choice('{1} It goes to 1 buyer on WhatsApp.|[2,*] It goes to :count buyers on WhatsApp.', $chats->count())));
    }

    public function destroy(Batch $batch, BatchUpdate $update): RedirectResponse
    {
        $update->delete();

        return to_route('batches.show', $batch)->with('status', __('News removed.'));
    }
}
