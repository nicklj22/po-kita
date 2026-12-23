<?php

namespace App\Notifications;

use App\Enums\BatchStatus;
use App\Enums\DeliveryMethod;
use App\Enums\FulfillmentStatus;
use App\Enums\PaymentStatus;
use App\Enums\WhatsAppMessage;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Notifications\Messages\MailMessage;

class PaymentConfirmed extends BuyerNotification
{
    public PaymentStatus $paymentStatus;

    public FulfillmentStatus $fulfillmentStatus;

    public int $amountDue;

    public bool $batchCancelled;

    public bool $awaitsShippingFee;

    public bool $pickup;

    /**
     * Keeps the order as it was when this payment was recorded, because the queue may send
     * the email after a later payment, and the queued order is loaded again when it is sent.
     */
    public function __construct(public Payment $payment, Order $order)
    {
        parent::__construct();

        $this->paymentStatus = $order->payment_status;
        $this->fulfillmentStatus = $order->fulfillment_status;
        $this->amountDue = $order->amountDue();
        $this->batchCancelled = $order->batch->status === BatchStatus::Cancelled;
        $this->awaitsShippingFee = $order->awaitsShippingFee();
        $this->pickup = $order->delivery_method === DeliveryMethod::Pickup;
    }

    public function toMail(Order $notifiable): MailMessage
    {
        $store = $notifiable->batch->store->name;
        $trackingUrl = $this->trackingUrl($notifiable);

        $message = $this->message($notifiable)
            ->subject(__('Payment received for order :code', ['code' => $notifiable->code]))
            ->line(__(':store received your :payment of :amount for order :code.', [
                'store' => $store,
                'payment' => label_in_sentence($this->payment->type->label()),
                'amount' => rupiah($this->payment->amount),
                'code' => $notifiable->code,
            ]));

        if ($this->fulfillmentStatus === FulfillmentStatus::Cancelled) {
            $message->line(__('This order was cancelled, so :store will send this money back to you.', ['store' => $store]));
        } elseif ($this->batchCancelled) {
            $message->line(__('This PO was cancelled, so :store will send this money back to you.', ['store' => $store]));
        } elseif ($this->paymentStatus === PaymentStatus::DpPaid && $this->fulfillmentStatus === FulfillmentStatus::Ready) {
            $amount = rupiah($this->amountDue);

            return $message
                ->line($this->pickup
                    ? __('Your order is already ready, so the rest, :amount, is due now. You can pick it up once it is paid.', ['amount' => $amount])
                    : __('Your order is already ready, so the rest, :amount, is due now. The seller ships it once it is paid.', ['amount' => $amount]))
                ->action(__('Pay :amount', ['amount' => $amount]), $trackingUrl);
        } elseif ($this->paymentStatus === PaymentStatus::DpPaid) {
            $message->line($this->awaitsShippingFee
                ? __('The rest, :amount plus the shipping fee, is due once the seller marks your order ready. You will get an email then.', ['amount' => rupiah($this->amountDue)])
                : __('The rest, :amount, is due once the seller marks your order ready. You will get an email then.', ['amount' => rupiah($this->amountDue)]));
        } elseif ($this->awaitsShippingFee) {
            $message->line(__('Only the shipping fee is left. You will get an email with the amount once your order is ready.'));
        } elseif ($this->pickup && $this->fulfillmentStatus === FulfillmentStatus::Ready) {
            $message->line(__('It is fully paid. Pick it up: :place.', ['place' => rtrim($notifiable->batch->pickup_location ?? '', '.')]));
        } else {
            $message->line(__('Your order is fully paid.'));
        }

        return $message->action(__('View your order'), $trackingUrl);
    }

    public function toWhatsApp(Order $notifiable): string
    {
        $store = $notifiable->batch->store->name;

        $rest = match (true) {
            $this->fulfillmentStatus === FulfillmentStatus::Cancelled => __('This order was cancelled, so :store will send this money back to you.', ['store' => $store]).' '.__('Your order page:'),
            $this->batchCancelled => __('This PO was cancelled, so :store will send this money back to you.', ['store' => $store]).' '.__('Your order page:'),
            $this->paymentStatus === PaymentStatus::DpPaid && $this->fulfillmentStatus === FulfillmentStatus::Ready => __(':amount is still due.', ['amount' => rupiah($this->amountDue)]).' '.__('Pay and send the proof here:'),
            default => null,
        };

        return $rest === null
            ? WhatsAppMessage::PaymentReceived->textFor($notifiable)
            : __('Hi :name, :store received your payment for order :code.', ['name' => $notifiable->customer_name, 'store' => $store, 'code' => $notifiable->code])." {$rest} ".$this->trackingUrl($notifiable);
    }
}
