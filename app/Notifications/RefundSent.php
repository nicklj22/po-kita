<?php

namespace App\Notifications;

use App\Models\Order;
use App\Models\Refund;
use Illuminate\Notifications\Messages\MailMessage;

class RefundSent extends BuyerNotification
{
    public function __construct(public Refund $refund)
    {
        parent::__construct();
    }

    public function toMail(Order $notifiable): MailMessage
    {
        return $this->message($notifiable)
            ->subject(__('Refund for order :code', ['code' => $notifiable->code]))
            ->line(__(':store sent :amount back to you for order :code.', ['store' => $notifiable->batch->store->name, 'amount' => rupiah($this->refund->amount), 'code' => $notifiable->code]))
            ->line(__('The transfer proof is on your order page.'))
            ->action(__('View your order'), $this->trackingUrl($notifiable));
    }
}
