<?php

namespace App\Notifications;

use App\Enums\DeliveryMethod;
use App\Enums\PaymentType;
use App\Enums\WhatsAppMessage;
use App\Models\Order;
use Illuminate\Notifications\Messages\MailMessage;

class OrderReady extends BuyerNotification
{
    /**
     * An order can be marked ready before anything is paid, so the amount asked for is the payment that is due now.
     * While a transfer proof waits for the seller, nothing is asked for.
     */
    public function toMail(Order $notifiable): MailMessage
    {
        $message = $this->message($notifiable)
            ->subject(__('Order :code is ready', ['code' => $notifiable->code]))
            ->line(__(':store has your order :code ready.', ['store' => $notifiable->batch->store->name, 'code' => $notifiable->code]));

        $due = $notifiable->hasWaitingProof() ? null : $notifiable->duePayment();
        $pickup = $notifiable->delivery_method === DeliveryMethod::Pickup;

        if ($due !== null) {
            $amount = rupiah($notifiable->amountFor($due));

            return $message
                ->line(match (true) {
                    $due === PaymentType::Dp && $pickup => __('The :amount down payment is still due. You can pick your order up once it is fully paid.', ['amount' => $amount]),
                    $due === PaymentType::Dp => __('The :amount down payment is still due. The seller ships your order once it is fully paid.', ['amount' => $amount]),
                    $pickup => __(':amount is still due. You can pick your order up once it is paid.', ['amount' => $amount]),
                    default => __(':amount is still due. The seller ships your order once it is paid.', ['amount' => $amount]),
                })
                ->action(__('Pay :amount', ['amount' => $amount]), $this->trackingUrl($notifiable));
        }

        if ($notifiable->amountDue() <= 0) {
            $message->line($pickup
                ? __('It is fully paid. Pick it up: :place.', ['place' => rtrim($notifiable->batch->pickup_location ?? '', '.')])
                : __('It is fully paid, so it is ready to ship.'));
        }

        return $message->action(__('View your order'), $this->trackingUrl($notifiable));
    }

    public function toWhatsApp(Order $notifiable): string
    {
        return WhatsAppMessage::Ready->textFor($notifiable);
    }
}
