@use('App\Enums\BatchStatus')
@use('App\Enums\FulfillmentStatus')
@use('App\Enums\PaymentAttemptStatus')
@use('App\Enums\PaymentChannel')
@use('App\Enums\PaymentStatus')

@php
    $status = $order->fulfillment_status;
    $due = $order->amountDue();

    $next = match ($status) {
        FulfillmentStatus::Pending => FulfillmentStatus::Processing,
        FulfillmentStatus::Processing => FulfillmentStatus::Ready,
        FulfillmentStatus::Ready => FulfillmentStatus::Shipped,
        FulfillmentStatus::Shipped => FulfillmentStatus::Completed,
        default => null,
    };

    $nextLabel = match ($next) {
        FulfillmentStatus::Processing => __('Start processing'),
        FulfillmentStatus::Ready => __('Mark ready'),
        FulfillmentStatus::Completed => __('Mark completed'),
        default => null,
    };

    $poCancelled = $order->batch->status === BatchStatus::Cancelled && $status->canMoveTo(FulfillmentStatus::Cancelled);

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
                <x-order-status :status="$order->payment_status" />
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
            @elseif ($next === FulfillmentStatus::Shipped)
                @if ($order->payment_status === PaymentStatus::Paid)
                    <form method="POST" action="{{ route('orders.status', $order) }}" class="d-flex flex-wrap align-items-end gap-3">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="status" value="{{ FulfillmentStatus::Shipped->value }}">

                        <x-input name="tracking_number" :label="__('Tracking number (optional)')" :value="old('tracking_number', $order->tracking_number)" maxlength="100" wrapper="col-12 col-md" />
                        <button type="submit" class="btn btn-primary">{{ __('Mark shipped') }}</button>
                    </form>
                @else
                    <p class="text-body-secondary">
                        {{ __(':amount is still due. The order ships once it is fully paid.', ['amount' => rupiah($due)]) }}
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
                    <p class="text-body-secondary">{{ __('The buyer has not paid yet.') }}</p>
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
                >
                    <p>{{ __('Only do this after :amount is back with :name. PO-Kita does not send the money for you.', ['amount' => rupiah($order->amount_paid), 'name' => $order->customer_name]) }}</p>
                </x-modal>
            @elseif ($order->payment_status === PaymentStatus::Refunded)
                <p class="text-body-secondary">{{ __('This order is cancelled and refunded. Nothing left to do.') }}</p>
            @else
                <p class="text-body-secondary">{{ __('This order is cancelled. Nothing was paid, so there is nothing to refund.') }}</p>
            @endif

            @if ($status->canMoveTo(FulfillmentStatus::Cancelled))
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
                        @if ($order->amount_paid > 0)
                        {{ __('The buyer has paid :amount; you send it back yourself, then mark the order refunded.', ['amount' => rupiah($order->amount_paid)]) }}
                        @endif
                    </p>
                </x-modal>
            @endif
        </section>

        @if (in_array($status, [FulfillmentStatus::Shipped, FulfillmentStatus::Completed], true))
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

            <dl class="row g-3 gap-3 row-cols-1 row-cols-sm-2">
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
                    <dt class="text-body-secondary">{{ __('Shipping address') }}</dt>
                    <dd class="text-pre-line">{{ $order->shipping_address }}</dd>
                </div>
            </dl>
        </section>

        <section class="vstack gap-3" aria-labelledby="items-heading">
            <h2 id="items-heading">{{ __('Items') }}</h2>

            <div>
                <ul class="list-group list-group-flush border-bottom mb-3">
                    @foreach ($order->items as $item)
                        <li class="d-flex align-items-baseline justify-content-between gap-3 list-group-item">
                            <div>
                                <p>{{ $item->item_name }}</p>
                                <p class="text-body-secondary font-monospace">{{ $item->qty }} × {{ rupiah($item->unit_price) }}</p>
                            </div>
                            <p class="flex-shrink-0 font-monospace">{{ rupiah($item->qty * $item->unit_price) }}</p>
                        </li>
                    @endforeach
                </ul>

                <dl class="vstack gap-1 list-group-item font-monospace">
                    <div class="d-flex justify-content-between gap-3">
                        <dt class="text-body-secondary">{{ __('Subtotal') }}</dt>
                        <dd>{{ rupiah($order->subtotal) }}</dd>
                    </div>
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
                    @if ($due > 0)
                        <div class="d-flex justify-content-between gap-3">
                            <dt class="fw-bold">{{ __('Still due') }}</dt>
                            <dd>{{ rupiah($due) }}</dd>
                        </div>
                    @elseif ($due < 0)
                        <div class="d-flex justify-content-between gap-3">
                            <dt class="fw-bold">{{ __('Paid more than the subtotal') }}</dt>
                            <dd>{{ rupiah(-$due) }}</dd>
                        </div>
                    @endif
                </dl>
            </div>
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
                                <p class="text-body-secondary">{{ $payment->method->label() }} · {{ $payment->status->label() }} · {{ datetime_wib($payment->paid_at ?? $payment->created_at) }}</p>
                                @if ($payment->status === PaymentAttemptStatus::Rejected && $payment->rejection_reason)
                                    <p class="text-body-secondary">{{ __('Your reason: :reason', ['reason' => $payment->rejection_reason]) }}</p>
                                @endif
                            </div>

                            @if ($payment->method === PaymentChannel::Manual && $payment->status === PaymentAttemptStatus::Pending)
                                <a href="{{ route('payments.index') }}" class="btn btn-light">{{ __('Check on Payments') }}</a>
                            @elseif ($payment->method === PaymentChannel::Manual && $payment->proof_path)
                                <a href="{{ route('payments.proof', $payment) }}" class="btn btn-light" target="_blank"><i class="bi bi-eye me-1" aria-hidden="true"></i> {{ __('View proof') }}</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-layouts::app>
