<?php

namespace App\Enums;

use App\Models\Order;
use Illuminate\Support\Facades\URL;

/**
 * Messages a seller sends a buyer on WhatsApp, written in the language the buyer ordered in.
 */
enum WhatsAppMessage
{
    case PaymentDue;
    case PaymentReceived;
    case Ready;
    case Shipped;
    case Cancelled;
    case RefundOwed;
    case OrderLink;

    /**
     * What fits the order right now: money to send back, at most one message about its step, and always the order link.
     *
     * @return list<self>
     */
    public static function forOrder(Order $order): array
    {
        $step = match (true) {
            $order->fulfillment_status === FulfillmentStatus::Cancelled => self::Cancelled,
            $order->batch->status === BatchStatus::Cancelled => null,
            $order->fulfillment_status === FulfillmentStatus::Ready => self::Ready,
            $order->fulfillment_status === FulfillmentStatus::Shipped => self::Shipped,
            ! in_array($order->fulfillment_status, [FulfillmentStatus::Pending, FulfillmentStatus::Processing], true) => null,
            $order->amount_paid > 0 => self::PaymentReceived,
            $order->duePayment() !== null && ! $order->hasWaitingProof() => self::PaymentDue,
            default => null,
        };

        $refund = $order->refundOwed() > 0 && $step !== self::Cancelled && ! $order->awaitsShippingFee() ? self::RefundOwed : null;

        return array_values(array_filter([$refund, $step, self::OrderLink]));
    }

    public function label(): string
    {
        return match ($this) {
            self::PaymentDue => __('Ask for the payment'),
            self::PaymentReceived => __('Payment received'),
            self::Ready => __('Order ready'),
            self::Shipped => __('Order shipped'),
            self::Cancelled => __('Order cancelled'),
            self::RefundOwed => __('Ask where to send the refund'),
            self::OrderLink => __('Order link'),
        };
    }

    public function textFor(Order $order): string
    {
        $locale = $order->locale;
        $due = $order->duePayment();
        $values = [
            'name' => $order->customer_name,
            'code' => $order->code,
            'store' => $order->batch->store->name,
            'amount' => rupiah($due === null ? $order->amountDue() : $order->amountFor($due)),
            'paid' => rupiah($order->amount_paid),
            'refund' => rupiah($order->refundOwed()),
            'place' => rtrim($order->batch->pickup_location ?? '', '.'),
            'number' => $order->tracking_number,
        ];

        $sentences = match ($this) {
            self::PaymentDue => [__('Hi :name, your order :code from :store is waiting for a payment of :amount.', $values, $locale), __('Pay and send the proof here:', [], $locale)],
            self::PaymentReceived => [__('Hi :name, :store received your payment for order :code. Thank you!', $values, $locale), __('Follow your order here:', [], $locale)],
            self::Ready => [__('Hi :name, your order :code from :store is ready.', $values, $locale), ...match (true) {
                // While the seller still has to check a proof, asking again would make the buyer pay twice.
                $due !== null && ! $order->hasWaitingProof() => [__(':amount is still due.', $values, $locale), __('Pay and send the proof here:', [], $locale)],
                $order->delivery_method === DeliveryMethod::Pickup => [__('Pick it up: :place.', $values, $locale), __('Your order page:', [], $locale)],
                $due !== null => [__('Follow your order here:', [], $locale)],
                default => [__('It ships soon.', [], $locale), __('Follow your order here:', [], $locale)],
            }],
            self::Shipped => [__('Hi :name, your order :code from :store is on its way.', $values, $locale), $order->tracking_number === null ? null : __('Tracking number: :number.', $values, $locale), __('Follow your order here:', [], $locale)],
            self::Cancelled => [
                __('Hi :name, your order :code from :store was cancelled.', $values, $locale),
                match (true) {
                    $order->payment_status === PaymentStatus::Refunded => __('Your :paid was sent back.', $values, $locale),
                    $order->amount_paid > 0 => __('We send your :paid back. Reply with your bank or e-wallet account number.', $values, $locale),
                    default => null,
                },
                __('Your order page:', [], $locale),
            ],
            self::RefundOwed => [
                __('Hi :name, you paid :refund more than your order :code from :store costs now.', $values, $locale),
                __('We send it back. Reply with your bank or e-wallet account number.', [], $locale),
                __('Your order page:', [], $locale),
            ],
            self::OrderLink => [__('Hi :name, this is the page of your order :code from :store:', $values, $locale)],
        };

        return implode(' ', array_filter($sentences)).' '.URL::signedRoute('orders.track', $order);
    }

    /**
     * Opens WhatsApp with the message written, so the seller can still change it before sending.
     */
    public function urlFor(Order $order): string
    {
        return 'https://wa.me/'.$order->customer_whatsapp.'?text='.rawurlencode($this->textFor($order));
    }
}
