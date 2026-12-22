<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Notifications\Messages\MailMessage;

class ItemsUnavailable extends BuyerNotification
{
    /**
     * Keeps the items as they were when the seller saved them, because the queue may send the email later.
     */
    public function __construct(public string $items)
    {
        parent::__construct();
    }

    public function toMail(Order $notifiable): MailMessage
    {
        $store = $notifiable->batch->store->name;
        $message = $this->message($notifiable)
            ->subject(__('Part of your order :code is not available', ['code' => $notifiable->code]))
            ->line(__(':store could not get: :items.', ['store' => $store, 'items' => $this->items]))
            ->line(__('The new total of your order is :total.', ['total' => rupiah($notifiable->total())]));

        if ($notifiable->refundOwed() > 0) {
            $message->line(__('You paid more than that, so :store sends the difference back to you.', ['store' => $store]));
        }

        return $message->action(__('View your order'), $this->trackingUrl($notifiable));
    }
}
