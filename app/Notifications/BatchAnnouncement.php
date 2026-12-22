<?php

namespace App\Notifications;

use App\Models\BatchUpdate;
use App\Models\Order;
use Illuminate\Notifications\Messages\MailMessage;

class BatchAnnouncement extends BuyerNotification
{
    public function __construct(public BatchUpdate $update)
    {
        parent::__construct();
    }

    public function toMail(Order $notifiable): MailMessage
    {
        return $this->message($notifiable)
            ->subject(__('News about :title', ['title' => $notifiable->batch->title]))
            ->line(__(':store posted news about your order :code:', ['store' => $notifiable->batch->store->name, 'code' => $notifiable->code]))
            ->lines(array_filter(array_map(trim(...), explode("\n", $this->update->message))))
            ->action(__('View your order'), $this->trackingUrl($notifiable));
    }
}
