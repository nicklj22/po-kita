<?php

namespace App\Notifications;

use App\Enums\FulfillmentStatus;
use App\Models\Order;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Sent when the seller cancels one order, or the whole PO with every order in it.
 */
class OrderCancelled extends BuyerNotification
{
    public function toMail(Order $notifiable): MailMessage
    {
        return $this->message($notifiable)
            ->subject(__('Order :code was cancelled', ['code' => $notifiable->code]))
            ->lines($this->news($notifiable))
            ->action(__('View your order'), $this->trackingUrl($notifiable));
    }

    public function toWhatsApp(Order $notifiable): string
    {
        return implode(' ', [__('Hi :name,', ['name' => $notifiable->customer_name]), ...$this->news($notifiable), __('Your order page:'), $this->trackingUrl($notifiable)]);
    }

    /**
     * @return list<string>
     */
    private function news(Order $order): array
    {
        $store = $order->batch->store->name;

        $news = [$order->fulfillment_status === FulfillmentStatus::Cancelled
            ? __(':store cancelled your order :code.', ['store' => $store, 'code' => $order->code])
            : __(':store cancelled :title, so your order :code stops too.', ['store' => $store, 'title' => $order->batch->title, 'code' => $order->code])];

        if ($order->amountKept() > 0) {
            $news[] = __('You paid :amount. :store sends it back to you, and the transfer proof will be on your order page.', ['amount' => rupiah($order->amountKept()), 'store' => $store]);
        }

        if ($order->hasWaitingProof()) {
            $news[] = __('The seller still checks the last transfer proof you sent. If that money arrived, you get it back too.');
        } elseif ($order->amount_paid === 0) {
            $news[] = __('You have not paid anything, so please don\'t send money for it.');
        }

        return $news;
    }
}
