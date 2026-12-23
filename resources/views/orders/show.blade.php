@use('App\Enums\BatchStatus')
@use('App\Enums\DeliveryMethod')
@use('App\Enums\FulfillmentStatus')
@use('App\Enums\PaymentAttemptStatus')
@use('App\Enums\PaymentStatus')
@use('App\Enums\WhatsAppMessage')
@use('Illuminate\Support\Facades\URL')
@use('App\Notifications\Channels\WhatsAppChannel')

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
    <div class="col-xl-10 vstack gap-5">
        <div class="vstack gap-2">
            <a href="{{ route('batches.orders.index', $order->batch) }}" class="btn btn-link ps-0"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i> {{ __('Orders') }}</a>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <h1>{{ __('Order :code', ['code' => $order->code]) }}</h1>
                <x-order-status :status="$order->payment_status" :label="$order->paymentLabel()" />
                <x-order-status :status="$status" />
            </div>
            <p class="text-body-secondary">{{ $order->batch->title }} · {{ __('Placed :date', ['date' => datetime_wib($order->created_at)]) }}</p>
        </div>

        @if (session('status'))
            <x-notice icon="check-circle" :heading="session('status')" />
        @endif

        @if ($errors->any())
            <x-notice color="danger" icon="x-circle" :heading="$errors->first()" />
        @endif

        <section class="vstack gap-3" aria-labelledby="next-heading">
            <h2 id="next-heading">{{ __('Next step') }}</h2>

            @if ($poCancelled)
                <p class="text-body-secondary">
                    {{ $order->amount_paid > 0
                        ? __('This PO was cancelled. Send the :amount back to the buyer, cancel this order, then mark it refunded.', ['amount' => rupiah($order->amount_paid)])
                        : __('This PO was cancelled and nothing was paid, so you can cancel this order.') }}
                </p>
            @elseif ($expired)
                <p class="text-body-secondary">{{ __('The buyer did not pay before :date, so its items went back into the batch quota. Nothing left to do.', ['date' => datetime_wib($order->payment_due_at)]) }}</p>
            @elseif ($next === FulfillmentStatus::Ready && $order->awaitsShippingFee())
                <p class="text-body-secondary">{{ $due > 0
                    ? __('Set the shipping fee first. Marking the order ready then asks the buyer for the fee and the remaining :amount together.', ['amount' => rupiah($due)])
                    : __('Set the shipping fee first. Marking the order ready then asks the buyer to pay it.') }}</p>
                <x-shipping-fee-form :order="$order" primary />
            @elseif (in_array($next, [FulfillmentStatus::Shipped, FulfillmentStatus::PickedUp], true))
                @if ($order->payment_status === PaymentStatus::Paid && $next === FulfillmentStatus::PickedUp)
                    <p class="text-body-secondary">{{ __('The buyer was told where to pick it up. Mark it picked up once they have it.') }}</p>
                    <form method="POST" action="{{ route('orders.status', $order) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="status" value="{{ $next->value }}">

                        <button type="submit" class="btn btn-primary">{{ $nextLabel }}</button>
                    </form>
                @elseif ($order->payment_status === PaymentStatus::Paid)
                    <form method="POST" action="{{ route('orders.status', $order) }}" class="d-flex flex-wrap align-items-end gap-3">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="status" value="{{ FulfillmentStatus::Shipped->value }}">

                        <x-input name="tracking_number" :label="__('Tracking number (optional)')" :value="old('tracking_number', $order->tracking_number)" maxlength="100" wrapper="col-12 col-md" />
                        <button type="submit" class="btn btn-primary">{{ __('Mark shipped') }}</button>
                    </form>
                @else
                    <p class="text-body-secondary">
                        {{ $pickup
                            ? __(':amount is still due. The buyer can pick the order up once it is fully paid.', ['amount' => rupiah($due)])
                            : __(':amount is still due. The order ships once it is fully paid.', ['amount' => rupiah($due)]) }}
                        @if ($order->payment_status === PaymentStatus::DpPaid)
                            {{ __('The buyer can pay the rest from their tracking page.') }}
                        @endif
                    </p>
                @endif
            @elseif ($next !== null)
                @if ($next === FulfillmentStatus::Ready && $order->payment_status === PaymentStatus::DpPaid)
                    <p class="text-body-secondary">{{ __('Marking it ready asks the buyer for the remaining :amount. Do this once the goods are in your hands.', ['amount' => rupiah($due)]) }}</p>
                @elseif ($next === FulfillmentStatus::Completed)
                    <p class="text-body-secondary">{{ __('Mark it completed once the buyer has the goods.') }}</p>
                @elseif ($order->payment_status === PaymentStatus::Unpaid)
                    <p class="text-body-secondary">
                        {{ __('The buyer has not paid yet.') }}
                        @if ($status === FulfillmentStatus::Pending && $order->payment_due_at?->isFuture())
                            {{ __('The order expires on :date. Start processing it only if you want to keep it without a payment.', ['date' => datetime_wib($order->payment_due_at)]) }}
                        @endif
                    </p>
                @endif

                <form method="POST" action="{{ route('orders.status', $order) }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="status" value="{{ $next->value }}">

                    <button type="submit" class="btn btn-primary">{{ $nextLabel }}</button>
                </form>
            @elseif ($status === FulfillmentStatus::Completed)
                <p class="text-body-secondary">{{ __('This order is completed. Nothing left to do.') }}</p>
            @elseif ($refundable)
                <p class="text-body-secondary">{{ __('The buyer paid :amount. Send it back to them, then mark the order refunded.', ['amount' => rupiah($order->amount_paid)]) }}</p>

                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#refund-order">{{ __('Mark refunded') }}</button>

                <x-modal
                    id="refund-order"
                    :title="__('Mark :code refunded?', ['code' => $order->code])"
                    :action="route('orders.refund', $order)"
                    :cancel="__('Not yet')"
                    :submit="__('Mark refunded')"
                    files
                    :open="$errors->has('proof')"
                >
                    <p>{{ __('Only do this after :amount is back with :name. PO-Kita does not send the money for you.', ['amount' => rupiah($order->amount_paid), 'name' => $order->customer_name]) }}</p>
                    <x-refund-proof />
                </x-modal>
            @elseif ($order->payment_status === PaymentStatus::Refunded)
                <p class="text-body-secondary">{{ __('This order is cancelled and refunded. Nothing left to do.') }}</p>
            @else
                <p class="text-body-secondary">{{ __('This order is cancelled. Nothing was paid, so there is nothing to refund.') }}</p>
            @endif

            @if ($status->canMoveTo(FulfillmentStatus::Cancelled) && ! $expired)
                <button type="button" class="btn btn-link" data-bs-toggle="modal" data-bs-target="#cancel-order"><i class="bi bi-x-lg me-1" aria-hidden="true"></i> {{ __('Cancel order') }}</button>

                <x-modal
                    id="cancel-order"
                    :title="__('Cancel order :code?', ['code' => $order->code])"
                    :action="route('orders.status', $order)"
                    :cancel="__('Keep order')"
                    :submit="__('Cancel order')"
                    color="danger"
                >
                    <input type="hidden" name="status" value="{{ FulfillmentStatus::Cancelled->value }}">
                    <p>
                        {{ __('Its items go back into the batch quota, and the order cannot be reopened.') }}
                        @unless ($poCancelled)
                        {{ WhatsAppChannel::isOn() ? __('The buyer is told on WhatsApp, and by email if they gave an address.') : __('The buyer gets an email if they gave an address.') }}
                        @endunless
                        @if ($order->amount_paid > 0)
                        {{ __('The buyer has paid :amount; you send it back yourself, then mark the order refunded.', ['amount' => rupiah($order->amount_paid)]) }}
                        @endif
                    </p>
                </x-modal>
            @endif
        </section>

        @if ($order->review)
            <section class="vstack gap-3" aria-labelledby="review-heading">
                <h2 id="review-heading">{{ __('Review from the buyer') }}</h2>
                <div class="vstack gap-1">
                    <x-rating :rating="$order->review->rating" class="fw-bold" />
                    @if ($order->review->comment !== null)
                        <p class="text-break text-pre-line">{{ $order->review->comment }}</p>
                    @endif
                    <p class="text-body-secondary">{{ $order->review->updated_at->isAfter($order->review->created_at)
                        ? __('Sent :date, changed :changed', ['date' => datetime_wib($order->review->created_at), 'changed' => datetime_wib($order->review->updated_at)])
                        : __('Sent :date', ['date' => datetime_wib($order->review->created_at)]) }}</p>
                </div>
                <p class="text-body-secondary">{{ __('It is on your store page under the name :name and only the buyer can change it.', ['name' => $order->shortCustomerName()]) }}</p>
            </section>
        @endif

        @if ($status !== FulfillmentStatus::Cancelled && $order->refundOwed() > 0)
            <section class="vstack gap-3" aria-labelledby="refund-heading">
                <h2 id="refund-heading">{{ __('Send :amount back', ['amount' => rupiah($order->refundOwed())]) }}</h2>
                <p class="text-body-secondary">{{ $order->awaitsShippingFee()
                    ? __('The buyer paid more than the order costs. Set the shipping fee first, so it comes off the refund.')
                    : __('The buyer paid more than the order costs. PO-Kita does not send the money for you: transfer it to the buyer, then upload the proof.') }}</p>

                @unless ($order->awaitsShippingFee())
                    <form method="POST" action="{{ route('orders.refund', $order) }}" enctype="multipart/form-data" class="vstack gap-3 align-items-start">
                        @csrf
                        @method('PATCH')
                        <x-refund-proof />
                        <button type="submit" class="btn btn-light">{{ __('Save refund') }}</button>
                    </form>
                @endunless
            </section>
        @endif

        @if ($order->canChangeShippingFee() && ! ($next === FulfillmentStatus::Ready && $order->awaitsShippingFee()))
            <section class="vstack gap-3" aria-labelledby="shipping-fee-heading">
                <h2 id="shipping-fee-heading">{{ __('Shipping fee') }}</h2>
                <x-shipping-fee-form :order="$order" />
                <p class="text-body-secondary">{{ match (true) {
                    $order->awaitsShippingFee() => __('Not set yet. Set it before you mark the order ready, so the buyer pays everything at once.'),
                    $status === FulfillmentStatus::Ready => __('The buyer gets an email with the new amount if you change it.'),
                    default => __('You can change it until the order ships.'),
                } }}</p>
            </section>
        @endif

        @if (! $pickup && in_array($status, [FulfillmentStatus::Shipped, FulfillmentStatus::Completed], true))
            <section class="vstack gap-3" aria-labelledby="tracking-heading">
                <h2 id="tracking-heading">{{ __('Tracking number') }}</h2>

                <form method="POST" action="{{ route('orders.tracking-number', $order) }}" class="d-flex flex-wrap align-items-end gap-3">
                    @csrf
                    @method('PATCH')

                    <x-input name="tracking_number" :label="__('Tracking number')" :value="old('tracking_number', $order->tracking_number)" maxlength="100" wrapper="col-12 col-md" />
                    <button type="submit" class="btn btn-light">{{ __('Save') }}</button>
                </form>
                <p class="text-body-secondary">{{ __('The buyer sees it on their tracking page. Leave it empty to remove it.') }}</p>
            </section>
        @endif

        <section class="vstack gap-3" aria-labelledby="buyer-heading">
            <h2 id="buyer-heading">{{ __('Buyer') }}</h2>

            <dl class="row g-3 row-cols-1 row-cols-sm-2">
                <div>
                    <dt class="text-body-secondary">{{ __('Name') }}</dt>
                    <dd>{{ $order->customer_name }}</dd>
                </div>
                <div>
                    <dt class="text-body-secondary">{{ __('WhatsApp') }}</dt>
                    <dd><a href="https://wa.me/{{ $order->customer_whatsapp }}" class="link-tap" target="_blank" rel="noopener">+{{ $order->customer_whatsapp }}</a></dd>
                </div>
                @if ($order->customer_email)
                    <div>
                        <dt class="text-body-secondary">{{ __('Email') }}</dt>
                        <dd class="text-break">{{ $order->customer_email }}</dd>
                    </div>
                @endif
                <div class="w-100">
                    @if ($pickup)
                        <dt class="text-body-secondary">{{ __('Delivery') }}</dt>
                        <dd>{{ __('Pickup: :place.', ['place' => rtrim($order->batch->pickup_location ?? '', '.')]) }}</dd>
                    @else
                        <dt class="text-body-secondary">{{ __('Shipping address') }}</dt>
                        <dd class="text-pre-line">{{ $order->shipping_address }}</dd>
                    @endif
                </div>
            </dl>
        </section>

        <section class="vstack gap-3" aria-labelledby="whatsapp-heading">
            <h2 id="whatsapp-heading">{{ __('Message the buyer') }}</h2>
            <p class="text-body-secondary">{{ __('Opens WhatsApp with the message written for you. You can change it before you send it.') }}</p>
            <div class="d-flex flex-wrap gap-2">
                @foreach (WhatsAppMessage::forOrder($order) as $message)
                    <a href="{{ $message->urlFor($order) }}" class="btn btn-light" target="_blank" rel="noopener"><i class="bi bi-whatsapp me-1" aria-hidden="true"></i> {{ $message->label() }}</a>
                @endforeach
            </div>
        </section>

        <section class="vstack gap-3" aria-labelledby="link-heading">
            <h2 id="link-heading">{{ __('Buyer\'s order page') }}</h2>
            <p class="text-body-secondary">{{ __('Send this link if the buyer lost it. They pay, send proofs, and follow the order there.') }}</p>
            <x-share-link :url="URL::signedRoute('orders.track', $order)" :label="__('Buyer\'s order page')" />
        </section>

        <section class="vstack gap-3" aria-labelledby="items-heading">
            <h2 id="items-heading">{{ __('Items') }}</h2>

            <div>
                <ul class="list-group list-group-flush border-bottom mb-3">
                    @foreach ($order->items as $item)
                        <li class="d-flex align-items-baseline justify-content-between gap-3 list-group-item">
                            <x-item-line :item="$item" />
                        </li>
                    @endforeach
                </ul>

                <dl class="vstack gap-1 list-group-item font-monospace">
                    <div class="d-flex justify-content-between gap-3">
                        <dt class="text-body-secondary">{{ __('Subtotal') }}</dt>
                        <dd>{{ rupiah($order->subtotal) }}</dd>
                    </div>
                    @unless ($pickup)
                        <div class="d-flex justify-content-between gap-3">
                            <dt class="text-body-secondary">{{ __('Shipping fee') }}</dt>
                            <dd>{{ $order->shipping_fee === null ? __('Not set yet') : rupiah($order->shipping_fee) }}</dd>
                        </div>
                        <div class="d-flex justify-content-between gap-3">
                            <dt class="fw-bold">{{ __('Total') }}</dt>
                            <dd>{{ rupiah($order->total()) }}</dd>
                        </div>
                    @endunless
                    @if ($order->dp_amount > 0)
                        <div class="d-flex justify-content-between gap-3">
                            <dt class="text-body-secondary">{{ __('Down payment') }}</dt>
                            <dd>{{ rupiah($order->dp_amount) }}</dd>
                        </div>
                    @endif
                    <div class="d-flex justify-content-between gap-3">
                        <dt class="text-body-secondary">{{ __('Paid') }}</dt>
                        <dd>{{ rupiah($order->amount_paid) }}</dd>
                    </div>
                    @if ($due > 0 && ! $expired && $status !== FulfillmentStatus::Cancelled && $order->batch->status !== BatchStatus::Cancelled)
                        <div class="d-flex justify-content-between gap-3">
                            <dt class="fw-bold">{{ __('Still due') }}</dt>
                            <dd>{{ rupiah($due) }}</dd>
                        </div>
                    @elseif ($due < 0 && $order->refundOwed() > 0)
                        <div class="d-flex justify-content-between gap-3">
                            <dt class="fw-bold">{{ __('Paid more than the total') }}</dt>
                            <dd>{{ rupiah(-$due) }}</dd>
                        </div>
                    @endif
                </dl>
            </div>

            @if ($order->canChangeItems())
                <div>
                    <button type="button" class="btn btn-light" data-bs-toggle="modal" data-bs-target="#unavailable-items">{{ __('Item not available?') }}</button>
                </div>

                <x-modal
                    id="unavailable-items"
                    :title="__('What could you not get?')"
                    :action="route('orders.unavailable-items', $order)"
                    :submit="__('Save')"
                    :open="$errors->hasAny(['unavailable', 'unavailable.*'])"
                >
                    <p>{{ __('Enter how many pieces are missing. The total goes down, and the buyer gets an email if they gave an address.') }}</p>

                    @foreach ($order->items as $item)
                        <x-field :id="'unavailable-'.$item->id" :name="'unavailable.'.$item->id" :label="$item->item_name" :hint="trans_choice('{1} 1 piece ordered|[2,*] :count pieces ordered', $item->qty)">
                            <input
                                type="number"
                                id="unavailable-{{ $item->id }}"
                                name="unavailable[{{ $item->id }}]"
                                value="{{ old('unavailable.'.$item->id, $item->unavailable_qty) }}"
                                min="0"
                                max="{{ $item->qty }}"
                                inputmode="numeric"
                                @class(['form-control', 'is-invalid' => $errors->has('unavailable.'.$item->id)])
                                aria-describedby="unavailable-{{ $item->id }}-hint unavailable-{{ $item->id }}-error"
                                required
                            >
                        </x-field>
                    @endforeach

                    @error('unavailable')
                        <p class="text-danger-emphasis" role="alert">{{ $message }}</p>
                    @enderror
                </x-modal>
            @endif
        </section>

        <section class="vstack gap-3" aria-labelledby="payments-heading">
            <h2 id="payments-heading">{{ __('Payments') }}</h2>

            @if ($payments->isEmpty())
                <p class="text-body-secondary">{{ __('No payment yet. The buyer pays from their tracking page.') }}</p>
            @else
                <ul class="list-group list-group-flush">
                    @foreach ($payments as $payment)
                        <li class="d-flex flex-wrap align-items-center gap-3 list-group-item">
                            <div class="col-12 col-md">
                                <p class="font-monospace">{{ $payment->type->label() }}: {{ rupiah($payment->amount) }}</p>
                                <p class="text-body-secondary">{{ $payment->status->label() }} · {{ datetime_wib($payment->paid_at ?? $payment->created_at) }}</p>
                                @if ($payment->status === PaymentAttemptStatus::Rejected && $payment->rejection_reason)
                                    <p class="text-body-secondary">{{ __('Your reason: :reason', ['reason' => $payment->rejection_reason]) }}</p>
                                @endif
                            </div>

                            @if ($payment->status === PaymentAttemptStatus::Pending)
                                <a href="{{ route('payments.index') }}" class="btn btn-light">{{ __('Check on Payments') }}</a>
                            @elseif ($payment->proof_path)
                                <a href="{{ route('payments.proof', $payment) }}" class="btn btn-light" target="_blank"><i class="bi bi-eye me-1" aria-hidden="true"></i> {{ __('View proof') }}</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        @if ($order->refunds->isNotEmpty())
            <section class="vstack gap-3" aria-labelledby="refunds-heading">
                <h2 id="refunds-heading">{{ __('Refunds') }}</h2>
                <ul class="list-group list-group-flush">
                    @foreach ($order->refunds as $refund)
                        <li class="d-flex flex-wrap align-items-center gap-3 list-group-item">
                            <div class="col-12 col-md">
                                <p class="font-monospace">{{ rupiah($refund->amount) }}</p>
                                <p class="text-body-secondary">{{ __('Sent back on :date', ['date' => datetime_wib($refund->created_at)]) }}</p>
                            </div>
                            <a href="{{ route('orders.refund-proof', [$order, $refund]) }}" class="btn btn-light" target="_blank"><i class="bi bi-eye me-1" aria-hidden="true"></i> {{ __('View proof') }}</a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($events->isNotEmpty())
            <section class="vstack gap-3" aria-labelledby="history-heading">
                <h2 id="history-heading">{{ __('Order history') }}</h2>
                <x-order-timeline :events="$events" actors />
            </section>
        @endif
    </div>
</x-layouts::app>
