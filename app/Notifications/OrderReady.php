<?php

namespace App\Notifications;

use App\Enums\PaymentType;
use App\Models\Order;
use Illuminate\Notifications\Messages\MailMessage;

class OrderReady extends BuyerNotification
{
    /**
     * An order can be marked ready before anything is paid, so the amount asked for is the payment that is due now.
     */
    public function toMail(Order $notifiable): MailMessage
    {
        $message = $this->message($notifiable)
            ->subject(__('Order :code is ready', ['code' => $notifiable->code]))
            ->line(__(':store has your order :code ready.', ['store' => $notifiable->batch->store->name, 'code' => $notifiable->code]));

        $due = $notifiable->duePayment();

        if ($due !== null) {
            $amount = rupiah($notifiable->amountFor($due));

            return $message
                ->line($due === PaymentType::Dp
                    ? __('The :amount down payment is still due. The seller ships your order once it is fully paid.', ['amount' => $amount])
                    : __(':amount is still due. The seller ships your order once it is paid.', ['amount' => $amount]))
                ->action(__('Pay :amount', ['amount' => $amount]), $this->trackingUrl($notifiable));
        }

        if ($notifiable->amountDue() <= 0) {
            $message->line(__('It is fully paid, so it is ready to ship.'));
        }

        return $message->action(__('View your order'), $this->trackingUrl($notifiable));
    }
}
