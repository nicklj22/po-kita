<?php

namespace App\Notifications;

use App\Enums\BatchStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Notifications\Messages\MailMessage;

class PaymentConfirmed extends BuyerNotification
{
    public PaymentStatus $paymentStatus;

    public FulfillmentStatus $fulfillmentStatus;

    public int $amountDue;

    public bool $batchCancelled;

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
    }

    public function toMail(Order $notifiable): MailMessage
    {
        $store = $notifiable->batch->store->name;
        $trackingUrl = $this->trackingUrl($notifiable);

        $message = $this->message($notifiable)
            ->subject(__('Payment received for order :code', ['code' => $notifiable->code]))
            ->line(__(':store received your :payment of :amount for order :code.', [
                'store' => $store,
                'payment' => strtolower($this->payment->type->label()),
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
                ->line(__('Your order is already ready, so the rest, :amount, is due now. The seller ships it once it is paid.', ['amount' => $amount]))
                ->action(__('Pay :amount', ['amount' => $amount]), $trackingUrl);
        } elseif ($this->paymentStatus === PaymentStatus::DpPaid) {
            $message->line(__('The rest, :amount, is due once the seller marks your order ready. You will get an email then.', [
                'amount' => rupiah($this->amountDue),
            ]));
        } else {
            $message->line(__('Your order is fully paid.'));
        }

        return $message->action(__('View your order'), $trackingUrl);
    }
}
