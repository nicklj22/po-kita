@use('App\Enums\BatchStatus')
@use('App\Enums\FulfillmentStatus')

<x-layouts::app :title="__('Payments')">
    <div class="col-xl-10 vstack gap-5">
        <div>
            <h1>{{ __('Payments') }}</h1>
            <p class="text-body-secondary">{{ __('Check transfer proofs from buyers.') }}</p>
        </div>

        @if (session('status'))
            <x-notice icon="check-circle" :heading="session('status')" />
        @endif

        @if ($errors->any())
            <x-notice color="danger" icon="x-circle" :heading="$errors->first()" />
        @endif

        <section class="vstack gap-3" aria-labelledby="proofs-heading">
            <h2 id="proofs-heading">{{ __('Proofs to check') }}</h2>

            @if ($proofs->isEmpty())
                <x-notice icon="file-earmark-check" :heading="__('No proofs to check')" :text="__('When a buyer uploads a transfer proof, it waits here until you approve or reject it.')" />
            @else
                <ul class="list-group list-group-flush">
                    @foreach ($proofs as $payment)
                        @php
                            $cancelled = match (true) {
                                $payment->order->fulfillment_status === FulfillmentStatus::Cancelled => __('Order cancelled'),
                                $payment->order->batch->status === BatchStatus::Cancelled => __('PO cancelled'),
                                default => null,
                            };
                        @endphp
                        <li class="d-flex flex-wrap align-items-center gap-3 list-group-item">
                            <div class="col-12 col-md">
                                <div class="d-flex flex-wrap align-items-baseline column-gap-2">
                                    <p class="fw-bold"><a href="{{ route('orders.show', $payment->order) }}" class="link-tap">{{ $payment->order->code }}</a></p>
                                    <p class="text-body-secondary">{{ $payment->order->customer_name }}</p>
                                    @if ($cancelled)
                                        <x-status color="danger">{{ $cancelled }}</x-status>
                                    @endif
                                </div>
                                <p class="font-monospace">{{ $payment->type->label() }}: {{ rupiah($payment->amount) }}</p>
                                <p class="text-body-secondary">{{ $payment->order->batch->title }} · {{ __('Sent :date', ['date' => datetime_wib($payment->created_at)]) }}</p>
                                @if ($cancelled)
                                    <p class="text-body-secondary mt-1">{{ __('If the money reached you, approve it, then refund the buyer from the order page.') }}</p>
                                @endif
                            </div>

                            <div class="d-flex flex-wrap gap-2">
                                <a href="{{ route('payments.proof', $payment) }}" class="btn btn-light" target="_blank"><i class="bi bi-eye me-1" aria-hidden="true"></i> {{ __('View proof') }}</a>

                                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#approve-payment-{{ $payment->id }}">{{ __('Approve') }}</button>

                                <button type="button" class="btn btn-link" data-bs-toggle="modal" data-bs-target="#reject-payment-{{ $payment->id }}">{{ __('Reject') }}</button>
                            </div>

                            <x-modal
                                id="approve-payment-{{ $payment->id }}"
                                :title="__('Approve :amount from :name?', ['amount' => rupiah($payment->amount), 'name' => $payment->order->customer_name])"
                                :action="route('payments.approve', $payment)"
                                :submit="__('Approve payment')"
                            >
                                <p>{{ __('Check that the money reached your account first. Order :code then counts it as paid and the buyer gets an email. This cannot be undone.', ['code' => $payment->order->code]) }}</p>
                            </x-modal>

                            <x-modal
                                id="reject-payment-{{ $payment->id }}"
                                :title="__('Reject the proof for :code?', ['code' => $payment->order->code])"
                                :action="route('payments.reject', $payment)"
                                :submit="__('Reject proof')"
                                color="danger"
                            >
                                <x-textarea :id="'reason-'.$payment->id" name="reason" :label="__('Reason')" rows="3" maxlength="255" required />
                                <p>{{ __('The buyer sees your reason on their tracking page and can upload a new proof.') }}</p>
                            </x-modal>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        @if ($overpaidOrders->isNotEmpty())
            <section class="vstack gap-3" aria-labelledby="overpaid-heading">
                <div>
                    <h2 id="overpaid-heading">{{ __('Paid more than the total') }}</h2>
                    <p class="text-body-secondary">{{ __('These buyers paid more than their order costs. Send the extra back to them. An order leaves this list once it is completed or refunded.') }}</p>
                </div>

                <ul class="list-group list-group-flush">
                    @foreach ($overpaidOrders as $order)
                        <li class="list-group-item">
                            <div class="d-flex flex-wrap align-items-baseline column-gap-2">
                                <p class="fw-bold"><a href="{{ route('orders.show', $order) }}" class="link-tap">{{ $order->code }}</a></p>
                                <p class="text-body-secondary">{{ $order->customer_name }}</p>
                            </div>
                            <p class="font-monospace">{{ __(':paid paid, :extra more than the total', ['paid' => rupiah($order->amount_paid), 'extra' => rupiah(-$order->amountDue())]) }}</p>
                            <p class="text-body-secondary">{{ $order->batch->title }} · {{ $order->fulfillment_status->label() }}</p>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="vstack gap-3" aria-labelledby="rest-heading">
            <div>
                <h2 id="rest-heading">{{ __('Down payments received') }}</h2>
                <p class="text-body-secondary">{{ __('When the goods are ready, ask for the rest. The order moves to Ready and the buyer can pay the remaining amount.') }}</p>
            </div>

            @if ($downPaymentOrders->isEmpty())
                <x-notice icon="cash-stack" :heading="__('No orders waiting for the rest')" :text="__('Orders with a paid down payment show here until you ask for the remaining amount.')" />
            @else
                <ul class="list-group list-group-flush">
                    @foreach ($downPaymentOrders as $order)
                        <li class="d-flex flex-wrap align-items-center gap-3 list-group-item">
                            <div class="col-12 col-md">
                                <div class="d-flex flex-wrap align-items-baseline column-gap-2">
                                    <p class="fw-bold"><a href="{{ route('orders.show', $order) }}" class="link-tap">{{ $order->code }}</a></p>
                                    <p class="text-body-secondary">{{ $order->customer_name }}</p>
                                </div>
                                <p class="font-monospace">{{ $order->awaitsShippingFee()
                                    ? __(':paid paid, :due plus shipping left', ['paid' => rupiah($order->amount_paid), 'due' => rupiah($order->amountDue())])
                                    : __(':paid paid, :due left', ['paid' => rupiah($order->amount_paid), 'due' => rupiah($order->amountDue())]) }}</p>
                                <p class="text-body-secondary">{{ $order->batch->title }} · {{ $order->fulfillment_status->label() }}</p>
                            </div>

                            @if ($order->awaitsShippingFee())
                                <a href="{{ route('orders.show', $order) }}" class="btn btn-light">{{ __('Set the shipping fee') }}</a>
                            @else
                                <button type="button" class="btn btn-light" data-bs-toggle="modal" data-bs-target="#request-rest-{{ $order->id }}">{{ __('Ask for the rest') }}</button>

                                <x-modal
                                    id="request-rest-{{ $order->id }}"
                                    :title="__('Ask :name for :amount?', ['name' => $order->customer_name, 'amount' => rupiah($order->amountDue())])"
                                    :action="route('orders.final-payment', $order)"
                                    :submit="__('Mark ready')"
                                >
                                    <p>{{ __('Order :code moves to Ready. Do this once the goods are in your hands.', ['code' => $order->code]) }}</p>
                                </x-modal>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-layouts::app>
