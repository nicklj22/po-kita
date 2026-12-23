<?php

namespace App\Notifications;

use App\Models\BatchUpdate;
use App\Models\Order;
use Illuminate\Notifications\Messages\MailMessage;

class BatchAnnouncement extends BuyerNotification
{
    /**
     * News goes to each channel on its own, because one buyer can have several orders with the same number but different emails.
     */
    public function __construct(public BatchUpdate $update, public string $channel = 'mail')
    {
        parent::__construct();
    }

    public function via(Order $notifiable): array
    {
        return [$this->channel];
    }

    public function toMail(Order $notifiable): MailMessage
    {
        return $this->message($notifiable)
            ->subject(__('News about :title', ['title' => $notifiable->batch->title]))
            ->line(__(':store posted news about your order :code:', ['store' => $notifiable->batch->store->name, 'code' => $notifiable->code]))
            ->lines(array_filter(array_map(trim(...), explode("\n", $this->update->message))))
            ->action(__('View your order'), $this->trackingUrl($notifiable));
    }

    public function toWhatsApp(Order $notifiable): string
    {
        return __('Hi :name, :store posted news about your order :code:', ['name' => $notifiable->customer_name, 'store' => $notifiable->batch->store->name, 'code' => $notifiable->code])
            ."\n\n".str_replace("\r", '', $this->update->message)."\n\n".__('Your order page:').' '.$this->trackingUrl($notifiable);
    }
}
