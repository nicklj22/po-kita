<?php

namespace App\Notifications;

use App\Enums\WhatsAppMessage;
use App\Models\Order;
use Illuminate\Notifications\Messages\MailMessage;

class OrderShipped extends BuyerNotification
{
    public function toMail(Order $notifiable): MailMessage
    {
        $message = $this->message($notifiable)
            ->subject(__('Order :code has shipped', ['code' => $notifiable->code]))
            ->line(__(':store has shipped your order :code.', ['store' => $notifiable->batch->store->name, 'code' => $notifiable->code]));

        if ($notifiable->tracking_number !== null) {
            $message->line(__('Tracking number: :number', ['number' => $notifiable->tracking_number]));
        }

        return $message->action(__('View your order'), $this->trackingUrl($notifiable));
    }

    public function toWhatsApp(Order $notifiable): string
    {
        return WhatsAppMessage::Shipped->textFor($notifiable);
    }
}
