<?php

namespace App\Notifications;

use App\Enums\PaymentType;
use App\Enums\WhatsAppMessage;
use App\Models\Order;
use Illuminate\Notifications\Messages\MailMessage;

class PaymentReminder extends BuyerNotification
{
    /**
     * Checked again when the queued email is sent, so a buyer who paid in the meantime,
     * or whose seller was suspended, gets nothing.
     */
    public function shouldSend(Order $notifiable, string $channel): bool
    {
        return $notifiable->duePayment() !== null && ! $notifiable->sellerIsSuspended();
    }

    public function toMail(Order $notifiable): MailMessage
    {
        $type = $notifiable->duePayment() ?? PaymentType::Full;
        $amount = rupiah($notifiable->amountFor($type));

        return $this->message($notifiable)
            ->subject(__('Reminder: :amount due for order :code', ['amount' => $amount, 'code' => $notifiable->code]))
            ->line(__('The :payment of :amount for your order :code from :store is still due.', [
                'payment' => label_in_sentence($type->label()),
                'amount' => $amount,
                'code' => $notifiable->code,
                'store' => $notifiable->batch->store->name,
            ]))
            ->line(__('Already paid by transfer? Upload the proof on your order page so the seller can check it.'))
            ->action(__('Pay :amount', ['amount' => $amount]), $this->trackingUrl($notifiable));
    }

    public function toWhatsApp(Order $notifiable): string
    {
        return WhatsAppMessage::PaymentDue->textFor($notifiable);
    }
}
