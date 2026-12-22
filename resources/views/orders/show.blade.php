@use('App\Enums\BatchStatus')
@use('App\Enums\DeliveryMethod')
@use('App\Enums\FulfillmentStatus')
@use('App\Enums\PaymentAttemptStatus')
@use('App\Enums\PaymentStatus')
@use('App\Enums\WhatsAppMessage')
@use('Illuminate\Support\Facades\URL')

@php
    $status = $order->fulfillment_status;
    $due = $order->amountDue();
    $pickup = $order->delivery_method === DeliveryMethod::Pickup;

    $next = match ($status) {
        FulfillmentStatus::Pending => FulfillmentStatus::Processing,
        FulfillmentStatus::Processing => FulfillmentStatus::Ready,
        FulfillmentStatus::Ready => $pickup ? FulfillmentStatus::PickedUp : FulfillmentStatus::Shipped,
        FulfillmentStatus::Shipped, FulfillmentStatus::PickedUp => FulfillmentStatus::Completed,
        default => null,
    };

    $nextLabel = match ($next) {
        FulfillmentStatus::Processing => __('Start processing'),
        FulfillmentStatus::Ready => __('Mark ready'),
        FulfillmentStatus::PickedUp => __('Mark picked up'),
        FulfillmentStatus::Completed => __('Mark completed'),
        default => null,
    };

    $expired = $order->payment_status === PaymentStatus::Expired && $status !== FulfillmentStatus::Cancelled;

    $poCancelled = ! $expired && $order->batch->status === BatchStatus::Cancelled && $status->canMoveTo(FulfillmentStatus::Cancelled);

    $refundable = $status === FulfillmentStatus::Cancelled
        && $order->amount_paid > 0
        && $order->payment_status !== PaymentStatus::Refunded;
@endphp

<x-layouts::app :title="__('Order :code', ['code' => $order->code])">
    <div class="w-full max-w-3xl space-y-8">
        <div class="space-y-2">
            <flux:button variant="ghost" icon="arrow-left" class="-ms-3 h-11!" :href="route('batches.orders.index', $order->batch)" wire:navigate>{{ __('Orders') }}</flux:button>

            <div class="flex flex-wrap items-center gap-2">
                <flux:heading size="xl" level="1">{{ __('Order :code', ['code' => $order->code]) }}</flux:heading>
                <x-order-status :status="$order->payment_status" :label="$order->paymentLabel()" />
                <x-order-status :status="$status" />
            </div>
            <flux:subheading size="lg">{{ $order->batch->title }} · {{ __('Placed :date', ['date' => datetime_wib($order->created_at)]) }}</flux:subheading>
        </div>

        @if (session('status'))
            <flux:callout icon="check-circle" :heading="session('status')" />
        @endif

        @if ($errors->any())
            <flux:callout variant="danger" icon="x-circle" :heading="$errors->first()" />
        @endif

        <section class="space-y-3" aria-labelledby="next-heading">
            <flux:heading size="lg" level="2" id="next-heading">{{ __('Next step') }}</flux:heading>

            @if ($poCancelled)
                <flux:text>
                    {{ $order->amount_paid > 0
                        ? __('This PO was cancelled. Send the :amount back to the buyer, cancel this order, then mark it refunded.', ['amount' => rupiah($order->amount_paid)])
                        : __('This PO was cancelled and nothing was paid, so you can cancel this order.') }}
                </flux:text>
            @elseif ($expired)
                <flux:text>{{ __('The buyer did not pay before :date, so its items went back into the batch quota. Nothing left to do.', ['date' => datetime_wib($order->payment_due_at)]) }}</flux:text>
            @elseif ($next === FulfillmentStatus::Ready && $order->awaitsShippingFee())
                <flux:text>{{ $due > 0
                    ? __('Set the shipping fee first. Marking the order ready then asks the buyer for the fee and the remaining :amount together.', ['amount' => rupiah($due)])
                    : __('Set the shipping fee first. Marking the order ready then asks the buyer to pay it.') }}</flux:text>
                <x-shipping-fee-form :order="$order" primary />
            @elseif (in_array($next, [FulfillmentStatus::Shipped, FulfillmentStatus::PickedUp], true))
                @if ($order->payment_status === PaymentStatus::Paid && $next === FulfillmentStatus::PickedUp)
                    <flux:text>{{ __('The buyer was told where to pick it up. Mark it picked up once they have it.') }}</flux:text>
                    <form method="POST" action="{{ route('orders.status', $order) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="status" value="{{ $next->value }}">

                        <flux:button type="submit" variant="primary" class="h-11!">{{ $nextLabel }}</flux:button>
                    </form>
                @elseif ($order->payment_status === PaymentStatus::Paid)
                    <form method="POST" action="{{ route('orders.status', $order) }}" class="flex flex-wrap items-end gap-3">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="status" value="{{ FulfillmentStatus::Shipped->value }}">

                        <flux:input name="tracking_number" :label="__('Tracking number (optional)')" :value="old('tracking_number', $order->tracking_number)" maxlength="100" class="min-w-0 flex-1 basis-56" />
                        <flux:button type="submit" variant="primary" class="h-11!">{{ __('Mark shipped') }}</flux:button>
                    </form>
                @else
                    <flux:text>
                        {{ $pickup
                            ? __(':amount is still due. The buyer can pick the order up once it is fully paid.', ['amount' => rupiah($due)])
                            : __(':amount is still due. The order ships once it is fully paid.', ['amount' => rupiah($due)]) }}
                        @if ($order->payment_status === PaymentStatus::DpPaid)
                            {{ __('The buyer can pay the rest from their tracking page.') }}
                        @endif
                    </flux:text>
                @endif
            @elseif ($next !== null)
                @if ($next === FulfillmentStatus::Ready && $order->payment_status === PaymentStatus::DpPaid)
                    <flux:text>{{ __('Marking it ready asks the buyer for the remaining :amount. Do this once the goods are in your hands.', ['amount' => rupiah($due)]) }}</flux:text>
                @elseif ($next === FulfillmentStatus::Completed)
                    <flux:text>{{ __('Mark it completed once the buyer has the goods.') }}</flux:text>
                @elseif ($order->payment_status === PaymentStatus::Unpaid)
                    <flux:text>
                        {{ __('The buyer has not paid yet.') }}
                        @if ($status === FulfillmentStatus::Pending && $order->payment_due_at?->isFuture())
                            {{ __('The order expires on :date. Start processing it only if you want to keep it without a payment.', ['date' => datetime_wib($order->payment_due_at)]) }}
                        @endif
                    </flux:text>
                @endif

                <form method="POST" action="{{ route('orders.status', $order) }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="status" value="{{ $next->value }}">

                    <flux:button type="submit" variant="primary" class="h-11!">{{ $nextLabel }}</flux:button>
                </form>
            @elseif ($status === FulfillmentStatus::Completed)
                <flux:text>{{ __('This order is completed. Nothing left to do.') }}</flux:text>
            @elseif ($refundable)
                <flux:text>{{ __('The buyer paid :amount. Send it back to them, then mark the order refunded.', ['amount' => rupiah($order->amount_paid)]) }}</flux:text>

                <flux:modal.trigger name="refund-order">
                    <flux:button variant="primary" class="h-11!">{{ __('Mark refunded') }}</flux:button>
                </flux:modal.trigger>

                <flux:modal name="refund-order" class="max-w-md">
                    <div class="mb-6">
                        <flux:heading size="lg">{{ __('Mark :code refunded?', ['code' => $order->code]) }}</flux:heading>
                        <flux:subheading>{{ __('Only do this after :amount is back with :name. PO-Kita does not send the money for you.', ['amount' => rupiah($order->amount_paid), 'name' => $order->customer_name]) }}</flux:subheading>
                    </div>

                    <x-refund-form :order="$order">
                        <div class="flex justify-end space-x-2 rtl:space-x-reverse">
                            <flux:modal.close>
                                <flux:button variant="filled" class="h-11!">{{ __('Not yet') }}</flux:button>
                            </flux:modal.close>

                            <flux:button variant="primary" type="submit" class="h-11!">{{ __('Mark refunded') }}</flux:button>
                        </div>
                    </x-refund-form>
                </flux:modal>
            @elseif ($order->payment_status === PaymentStatus::Refunded)
                <flux:text>{{ __('This order is cancelled and refunded. Nothing left to do.') }}</flux:text>
            @else
                <flux:text>{{ __('This order is cancelled. Nothing was paid, so there is nothing to refund.') }}</flux:text>
            @endif

            @if ($status->canMoveTo(FulfillmentStatus::Cancelled) && ! $expired)
                <flux:modal.trigger name="cancel-order">
                    <flux:button variant="ghost" icon="x-mark" class="h-11!">{{ __('Cancel order') }}</flux:button>
                </flux:modal.trigger>

                <flux:modal name="cancel-order" class="max-w-md">
                    <form method="POST" action="{{ route('orders.status', $order) }}" class="space-y-6">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="status" value="{{ FulfillmentStatus::Cancelled->value }}">

                        <div>
                            <flux:heading size="lg">{{ __('Cancel order :code?', ['code' => $order->code]) }}</flux:heading>
                            <flux:subheading>
                                {{ __('Its items go back into the batch quota, and the order cannot be reopened.') }}
                                @if ($order->amount_paid > 0)
                                    {{ __('The buyer has paid :amount; you send it back yourself, then mark the order refunded.', ['amount' => rupiah($order->amount_paid)]) }}
                                @endif
                            </flux:subheading>
                        </div>

                        <div class="flex justify-end space-x-2 rtl:space-x-reverse">
                            <flux:modal.close>
                                <flux:button variant="filled" class="h-11!">{{ __('Keep order') }}</flux:button>
                            </flux:modal.close>

                            <flux:button variant="danger" type="submit" class="h-11!">{{ __('Cancel order') }}</flux:button>
                        </div>
                    </form>
                </flux:modal>
            @endif
        </section>

        @if ($status !== FulfillmentStatus::Cancelled && $order->refundOwed() > 0)
            <section class="card space-y-4 p-5" aria-labelledby="refund-heading">
                <div class="space-y-1">
                    <flux:heading size="lg" level="2" id="refund-heading">{{ __('Send :amount back', ['amount' => rupiah($order->refundOwed())]) }}</flux:heading>
                    <flux:text>{{ $order->awaitsShippingFee()
                        ? __('The buyer paid more than the order costs. Set the shipping fee first, so it comes off the refund.')
                        : __('The buyer paid more than the order costs. PO-Kita does not send the money for you: transfer it to the buyer, then upload the proof.') }}</flux:text>
                </div>

                @unless ($order->awaitsShippingFee())
                    <x-refund-form :order="$order">
                        <flux:button type="submit" class="h-11!">{{ __('Save refund') }}</flux:button>
                    </x-refund-form>
                @endunless
            </section>
        @endif

        @if ($order->canChangeShippingFee() && ! ($next === FulfillmentStatus::Ready && $order->awaitsShippingFee()))
            <section class="space-y-3" aria-labelledby="shipping-fee-heading">
                <flux:heading size="lg" level="2" id="shipping-fee-heading">{{ __('Shipping fee') }}</flux:heading>
                <x-shipping-fee-form :order="$order" />
                <flux:text>{{ match (true) {
                    $order->awaitsShippingFee() => __('Not set yet. Set it before you mark the order ready, so the buyer pays everything at once.'),
                    $status === FulfillmentStatus::Ready => __('The buyer gets an email with the new amount if you change it.'),
                    default => __('You can change it until the order ships.'),
                } }}</flux:text>
            </section>
        @endif

        @if (! $pickup && in_array($status, [FulfillmentStatus::Shipped, FulfillmentStatus::Completed], true))
            <section class="space-y-3" aria-labelledby="tracking-heading">
                <flux:heading size="lg" level="2" id="tracking-heading">{{ __('Tracking number') }}</flux:heading>

                <form method="POST" action="{{ route('orders.tracking-number', $order) }}" class="flex flex-wrap items-end gap-3">
                    @csrf
                    @method('PATCH')

                    <flux:input name="tracking_number" :label="__('Tracking number')" :value="old('tracking_number', $order->tracking_number)" maxlength="100" class="min-w-0 flex-1 basis-56" />
                    <flux:button type="submit" class="h-11!">{{ __('Save') }}</flux:button>
                </form>
                <flux:text>{{ __('The buyer sees it on their tracking page. Leave it empty to remove it.') }}</flux:text>
            </section>
        @endif

        <section class="space-y-3" aria-labelledby="buyer-heading">
            <flux:heading size="lg" level="2" id="buyer-heading">{{ __('Buyer') }}</flux:heading>

            <dl class="grid gap-4 sm:grid-cols-2">
                <div>
                    <dt><flux:text>{{ __('Name') }}</flux:text></dt>
                    <dd><flux:text variant="strong">{{ $order->customer_name }}</flux:text></dd>
                </div>
                <div>
                    <dt><flux:text>{{ __('WhatsApp') }}</flux:text></dt>
                    <dd><flux:link href="https://wa.me/{{ $order->customer_whatsapp }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center">+{{ $order->customer_whatsapp }}</flux:link></dd>
                </div>
                @if ($order->customer_email)
                    <div>
                        <dt><flux:text>{{ __('Email') }}</flux:text></dt>
                        <dd><flux:text variant="strong" class="break-all">{{ $order->customer_email }}</flux:text></dd>
                    </div>
                @endif
                <div class="sm:col-span-2">
                    @if ($pickup)
                        <dt><flux:text>{{ __('Delivery') }}</flux:text></dt>
                        <dd><flux:text variant="strong">{{ __('Pickup: :place.', ['place' => rtrim($order->batch->pickup_location ?? '', '.')]) }}</flux:text></dd>
                    @else
                        <dt><flux:text>{{ __('Shipping address') }}</flux:text></dt>
                        <dd><flux:text variant="strong" class="whitespace-pre-line">{{ $order->shipping_address }}</flux:text></dd>
                    @endif
                </div>
            </dl>
        </section>

        <section class="space-y-3" aria-labelledby="whatsapp-heading">
            <flux:heading size="lg" level="2" id="whatsapp-heading">{{ __('Message the buyer') }}</flux:heading>
            <flux:text>{{ __('Opens WhatsApp with the message written for you. You can change it before you send it.') }}</flux:text>
            <div class="flex flex-wrap gap-2">
                @foreach (WhatsAppMessage::forOrder($order) as $message)
                    <flux:button icon="chat-bubble-oval-left" class="h-11!" :href="$message->urlFor($order)" target="_blank" rel="noopener">{{ $message->label() }}</flux:button>
                @endforeach
            </div>
        </section>

        <section class="space-y-3" aria-labelledby="link-heading">
            <flux:heading size="lg" level="2" id="link-heading">{{ __('Buyer\'s order page') }}</flux:heading>
            <flux:text>{{ __('Send this link if the buyer lost it. They pay, send proofs, and follow the order there.') }}</flux:text>
            <x-share-link :url="URL::signedRoute('orders.track', $order)" :label="__('Buyer\'s order page')" />
        </section>

        <section class="space-y-3" aria-labelledby="items-heading">
            <flux:heading size="lg" level="2" id="items-heading">{{ __('Items') }}</flux:heading>

            <div class="card divide-y divide-zinc-200 dark:divide-zinc-700">
                <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($order->items as $item)
                        <li class="flex items-baseline justify-between gap-4 p-4">
                            <x-item-line :item="$item" />
                        </li>
                    @endforeach
                </ul>

                <dl class="space-y-1 p-4 tabular-nums">
                    <div class="flex justify-between gap-4">
                        <dt><flux:text>{{ __('Subtotal') }}</flux:text></dt>
                        <dd><flux:text variant="strong">{{ rupiah($order->subtotal) }}</flux:text></dd>
                    </div>
                    @unless ($pickup)
                        <div class="flex justify-between gap-4">
                            <dt><flux:text>{{ __('Shipping fee') }}</flux:text></dt>
                            <dd><flux:text>{{ $order->shipping_fee === null ? __('Not set yet') : rupiah($order->shipping_fee) }}</flux:text></dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt><flux:text variant="strong">{{ __('Total') }}</flux:text></dt>
                            <dd><flux:text variant="strong">{{ rupiah($order->total()) }}</flux:text></dd>
                        </div>
                    @endunless
                    @if ($order->dp_amount > 0)
                        <div class="flex justify-between gap-4">
                            <dt><flux:text>{{ __('Down payment') }}</flux:text></dt>
                            <dd><flux:text>{{ rupiah($order->dp_amount) }}</flux:text></dd>
                        </div>
                    @endif
                    <div class="flex justify-between gap-4">
                        <dt><flux:text>{{ __('Paid') }}</flux:text></dt>
                        <dd><flux:text>{{ rupiah($order->amount_paid) }}</flux:text></dd>
                    </div>
                    @if ($due > 0 && ! $expired && $status !== FulfillmentStatus::Cancelled && $order->batch->status !== BatchStatus::Cancelled)
                        <div class="flex justify-between gap-4">
                            <dt><flux:text variant="strong">{{ __('Still due') }}</flux:text></dt>
                            <dd><flux:text variant="strong">{{ rupiah($due) }}</flux:text></dd>
                        </div>
                    @elseif ($due < 0 && $order->refundOwed() > 0)
                        <div class="flex justify-between gap-4">
                            <dt><flux:text variant="strong">{{ __('Paid more than the total') }}</flux:text></dt>
                            <dd><flux:text variant="strong">{{ rupiah(-$due) }}</flux:text></dd>
                        </div>
                    @endif
                </dl>
            </div>

            @if ($order->canChangeItems())
                <flux:modal.trigger name="unavailable-items">
                    <flux:button class="h-11!">{{ __('Item not available?') }}</flux:button>
                </flux:modal.trigger>

                @if ($errors->hasAny(['unavailable', 'unavailable.*']))
                    {{-- Back to the numbers the seller typed, with the message next to them. --}}
                    <div x-data x-init="$nextTick(() => $flux.modal('unavailable-items').show())"></div>
                @endif

                <flux:modal name="unavailable-items" class="w-full max-w-md">
                    <form method="POST" action="{{ route('orders.unavailable-items', $order) }}" class="space-y-6">
                        @csrf
                        @method('PATCH')

                        <div>
                            <flux:heading size="lg">{{ __('What could you not get?') }}</flux:heading>
                            <flux:subheading>{{ __('Enter how many pieces are missing. The total goes down, and the buyer gets an email if they gave an address.') }}</flux:subheading>
                        </div>

                        @foreach ($order->items as $item)
                            <flux:field>
                                <flux:label>{{ $item->item_name }}</flux:label>
                                <flux:description>{{ trans_choice('{1} 1 piece ordered|[2,*] :count pieces ordered', $item->qty) }}</flux:description>
                                <flux:input type="number" name="unavailable[{{ $item->id }}]" min="0" :max="$item->qty" :value="old('unavailable.'.$item->id, $item->unavailable_qty)" required />
                                <flux:error name="unavailable.{{ $item->id }}" />
                            </flux:field>
                        @endforeach

                        <flux:error name="unavailable" />

                        <div class="flex justify-end space-x-2 rtl:space-x-reverse">
                            <flux:modal.close>
                                <flux:button variant="filled" class="h-11!">{{ __('Cancel') }}</flux:button>
                            </flux:modal.close>

                            <flux:button type="submit" variant="primary" class="h-11!">{{ __('Save') }}</flux:button>
                        </div>
                    </form>
                </flux:modal>
            @endif
        </section>

        <section class="space-y-3" aria-labelledby="payments-heading">
            <flux:heading size="lg" level="2" id="payments-heading">{{ __('Payments') }}</flux:heading>

            @if ($payments->isEmpty())
                <flux:text>{{ __('No payment yet. The buyer pays from their tracking page.') }}</flux:text>
            @else
                <ul class="card divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($payments as $payment)
                        <li class="flex flex-wrap items-center gap-x-4 gap-y-2 p-4">
                            <div class="min-w-0 flex-1 basis-56">
                                <flux:text variant="strong" class="tabular-nums">{{ $payment->type->label() }}: {{ rupiah($payment->amount) }}</flux:text>
                                <flux:text>{{ $payment->status->label() }} · {{ datetime_wib($payment->paid_at ?? $payment->created_at) }}</flux:text>
                                @if ($payment->status === PaymentAttemptStatus::Rejected && $payment->rejection_reason)
                                    <flux:text>{{ __('Your reason: :reason', ['reason' => $payment->rejection_reason]) }}</flux:text>
                                @endif
                            </div>

                            @if ($payment->status === PaymentAttemptStatus::Pending)
                                <flux:button class="h-11!" :href="route('payments.index')" wire:navigate>{{ __('Check on Payments') }}</flux:button>
                            @elseif ($payment->proof_path)
                                <flux:button icon="eye" class="h-11!" :href="route('payments.proof', $payment)" target="_blank">{{ __('View proof') }}</flux:button>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        @if ($order->refunds->isNotEmpty())
            <section class="space-y-3" aria-labelledby="refunds-heading">
                <flux:heading size="lg" level="2" id="refunds-heading">{{ __('Refunds') }}</flux:heading>
                <ul class="card divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($order->refunds as $refund)
                        <li class="flex flex-wrap items-center gap-x-4 gap-y-2 p-4">
                            <div class="min-w-0 flex-1 basis-56">
                                <flux:text variant="strong" class="tabular-nums">{{ rupiah($refund->amount) }}</flux:text>
                                <flux:text>{{ __('Sent back on :date', ['date' => datetime_wib($refund->created_at)]) }}</flux:text>
                            </div>
                            <flux:button icon="eye" class="h-11!" :href="route('orders.refund-proof', [$order, $refund])" target="_blank">{{ __('View proof') }}</flux:button>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($events->isNotEmpty())
            <section class="space-y-3" aria-labelledby="history-heading">
                <flux:heading size="lg" level="2" id="history-heading">{{ __('Order history') }}</flux:heading>
                <x-order-timeline :events="$events" actors class="card px-4" />
            </section>
        @endif
    </div>
</x-layouts::app>
