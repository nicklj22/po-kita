<?php

namespace App\Actions;

use App\Enums\DeliveryMethod;
use App\Enums\OrderEventType;
use App\Models\Batch;
use App\Models\Order;
use App\Notifications\NewOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PlaceOrder
{
    /**
     * Order codes leave out 0, O, 1, and I, which buyers misread when they type a code.
     */
    public const CODE_ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    /**
     * Below the unsigned INT limit of orders.subtotal on MySQL, as a round figure buyers can read.
     */
    private const MAX_TOTAL = 1_000_000_000;

    /**
     * @param  array<int, array{product_id: int, variant_id: int|null, qty: int}>  $items
     * @param  array<string, mixed>  $customer  customer_name, customer_whatsapp, customer_email, delivery_method, and shipping_address
     * @param  int|null  $shownTotal  the total the checkout page showed, only compared, never saved
     * @param  int|null  $shownDownPayment  the down payment the checkout page showed, compared in the same way
     *
     * @throws ValidationException when the batch is not taking orders, no longer offers the delivery method, an item is sold out, the total is too large, or a price or the down payment changed since the checkout page
     */
    public function __invoke(Batch $batch, array $items, array $customer, ?int $shownTotal = null, ?int $shownDownPayment = null): Order
    {
        return DB::transaction(function () use ($batch, $items, $customer, $shownTotal, $shownDownPayment) {
            // Lock the batch before its products, so closing, cancelling, or editing it waits for this order.
            $batch = Batch::whereKey($batch->id)->lockForUpdate()->firstOrFail();

            if (! $batch->isAcceptingOrders()) {
                throw ValidationException::withMessages(['order' => __('This PO is no longer taking orders.')]);
            }

            $delivery = DeliveryMethod::from((string) ($customer['delivery_method'] ?? DeliveryMethod::Shipping->value));

            if (! in_array($delivery, $batch->deliveryMethods(), true)) {
                throw ValidationException::withMessages(['order' => __('The seller changed how orders are delivered. Check your order, then place it again.')]);
            }

            $productIds = array_column($items, 'product_id');

            // Lock first, then count: MySQL's snapshot then includes orders committed while this one waited.
            $batch->products()->whereKey($productIds)->orderBy('id')->lockForUpdate()->pluck('id');

            $batch->setRelation('products', $batch->products()->whereKey($productIds)->with('variants')->withHeldQuantity()->get());
            $lines = $batch->priceItems($items);

            if ($lines->count() !== count($items)) {
                throw ValidationException::withMessages(['order' => __('The seller changed some items. Check your order and try again.')]);
            }

            foreach ($lines->groupBy(fn (array $line) => $line['product']->id) as $productLines) {
                $product = $productLines->first()['product'];
                $remaining = $product->remainingQuota();

                if ($remaining !== null && $productLines->sum('qty') > $remaining) {
                    throw ValidationException::withMessages(['order' => $remaining === 0
                        ? __(':product is sold out.', ['product' => $product->name])
                        : __(':product is almost sold out: only :count left.', ['product' => $product->name, 'count' => $remaining]),
                    ]);
                }
            }

            $subtotal = $lines->sum(fn (array $line) => $line['unit_price'] * $line['qty']);

            $shippingFee = $batch->shippingFeeFor($delivery);
            $total = $subtotal + ($shippingFee ?? 0);

            if ($total > self::MAX_TOTAL) {
                throw ValidationException::withMessages(['order' => __('An order can total at most :max. Lower some quantities, or place a second order.', [
                    'max' => rupiah(self::MAX_TOTAL),
                ])]);
            }

            // The buyer agreed to the total they saw, so a price the seller changed since then needs a second look.
            if ($shownTotal !== null && $shownTotal !== $total) {
                throw ValidationException::withMessages(['order' => __('The seller changed a price. Your total is now :total. Check your order, then place it again.', [
                    'total' => rupiah($total),
                ])]);
            }

            $downPayment = $batch->dpAmountFor($subtotal);

            if ($shownDownPayment !== null && $shownDownPayment !== $downPayment) {
                throw ValidationException::withMessages(['order' => $downPayment === 0
                    ? __('The seller no longer takes a down payment, so you pay the full amount. Check your order, then place it again.')
                    : __('The seller changed the down payment. It is now :amount. Check your order, then place it again.', ['amount' => rupiah($downPayment)]),
                ]);
            }

            // Amounts are not mass-assignable, so request input can never set them.
            $order = $batch->orders()->make([...$customer, 'code' => $this->newCode()]);
            $order->forceFill([
                'subtotal' => $subtotal,
                'shipping_fee' => $shippingFee,
                'dp_amount' => $downPayment,
                'payment_due_at' => $batch->payment_window_hours === null ? null : now()->addHours($batch->payment_window_hours),
            ])->save();

            $order->items()->forceCreateMany($lines->map(fn (array $line) => [
                'product_id' => $line['product']->id,
                'variant_id' => $line['variant']?->id,
                'item_name' => $line['name'],
                'unit_price' => $line['unit_price'],
                'qty' => $line['qty'],
            ])->all());
            $order->logEvent(OrderEventType::Placed, $total);

            $batch->store->user->notify(new NewOrder($order));

            return $order;
        });
    }

    private function newCode(): string
    {
        do {
            $code = collect(range(1, 6))->map(fn () => self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)])->join('');
        } while (Order::where('code', $code)->exists());

        return $code;
    }
}
