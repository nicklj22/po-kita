@use('App\Enums\BatchStatus')
@use('App\Enums\FulfillmentStatus')

<x-layouts::app :title="__('Payments')">
    <div class="w-full max-w-3xl space-y-8">
        <div>
            <flux:heading size="xl" level="1">{{ __('Payments') }}</flux:heading>
            <flux:subheading size="lg">{{ __('Check transfer proofs from buyers.') }}</flux:subheading>
        </div>

        @if (session('status'))
            <flux:callout icon="check-circle" :heading="session('status')" />
        @endif

        @if ($errors->any())
            <flux:callout variant="danger" icon="x-circle" :heading="$errors->first()" />
        @endif

        <section class="space-y-3" aria-labelledby="proofs-heading">
            <flux:heading size="lg" level="2" id="proofs-heading">{{ __('Proofs to check') }}</flux:heading>

            @if ($proofs->isEmpty())
                <flux:callout icon="document-check" :heading="__('No proofs to check')" :text="__('When a buyer uploads a transfer proof, it waits here until you approve or reject it.')" />
            @else
                <ul class="card divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($proofs as $payment)
                        @php
                            $cancelled = match (true) {
                                $payment->order->fulfillment_status === FulfillmentStatus::Cancelled => __('Order cancelled'),
                                $payment->order->batch->status === BatchStatus::Cancelled => __('PO cancelled'),
                                default => null,
                            };
                        @endphp
                        <li class="flex flex-wrap items-center gap-4 p-4">
                            <div class="min-w-0 flex-1 basis-64">
                                <div class="flex flex-wrap items-baseline gap-x-2">
                                    <flux:heading><flux:link :href="route('orders.show', $payment->order)" wire:navigate class="inline-flex min-h-11 items-center">{{ $payment->order->code }}</flux:link></flux:heading>
                                    <flux:text>{{ $payment->order->customer_name }}</flux:text>
                                    @if ($cancelled)
                                        <flux:badge size="sm" color="red">{{ $cancelled }}</flux:badge>
                                    @endif
                                </div>
                                <flux:text variant="strong" class="tabular-nums">{{ $payment->type->label() }}: {{ rupiah($payment->amount) }}</flux:text>
                                <flux:text>{{ $payment->order->batch->title }} · {{ __('Sent :date', ['date' => datetime_wib($payment->created_at)]) }}</flux:text>
                                @if ($cancelled)
                                    <flux:text class="mt-1">{{ __('If the money reached you, approve it, then refund the buyer from the order page.') }}</flux:text>
                                @endif
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <flux:button icon="eye" class="h-11!" :href="route('payments.proof', $payment)" target="_blank">{{ __('View proof') }}</flux:button>

                                <flux:modal.trigger :name="'approve-payment-'.$payment->id">
                                    <flux:button variant="primary" class="h-11!">{{ __('Approve') }}</flux:button>
                                </flux:modal.trigger>

                                <flux:modal.trigger :name="'reject-payment-'.$payment->id">
                                    <flux:button variant="ghost" class="h-11!">{{ __('Reject') }}</flux:button>
                                </flux:modal.trigger>
                            </div>

                            <flux:modal :name="'approve-payment-'.$payment->id" class="max-w-md">
                                <form method="POST" action="{{ route('payments.approve', $payment) }}" class="space-y-6">
                                    @csrf
                                    @method('PATCH')

                                    <div>
                                        <flux:heading size="lg">{{ __('Approve :amount from :name?', ['amount' => rupiah($payment->amount), 'name' => $payment->order->customer_name]) }}</flux:heading>
                                        <flux:subheading>{{ __('Check that the money reached your account first. Order :code then counts it as paid and the buyer gets an email. This cannot be undone.', ['code' => $payment->order->code]) }}</flux:subheading>
                                    </div>

                                    <div class="flex justify-end space-x-2 rtl:space-x-reverse">
                                        <flux:modal.close>
                                            <flux:button variant="filled" class="h-11!">{{ __('Cancel') }}</flux:button>
                                        </flux:modal.close>

                                        <flux:button variant="primary" type="submit" class="h-11!">{{ __('Approve payment') }}</flux:button>
                                    </div>
                                </form>
                            </flux:modal>

                            <flux:modal :name="'reject-payment-'.$payment->id" class="max-w-md">
                                <form method="POST" action="{{ route('payments.reject', $payment) }}" class="space-y-6">
                                    @csrf
                                    @method('PATCH')

                                    <div>
                                        <flux:heading size="lg">{{ __('Reject the proof for :code?', ['code' => $payment->order->code]) }}</flux:heading>
                                        <flux:subheading>{{ __('The buyer sees your reason on their tracking page and can upload a new proof.') }}</flux:subheading>
                                    </div>

                                    <flux:textarea name="reason" :label="__('Reason')" rows="3" maxlength="255" required />

                                    <div class="flex justify-end space-x-2 rtl:space-x-reverse">
                                        <flux:modal.close>
                                            <flux:button variant="filled" class="h-11!">{{ __('Cancel') }}</flux:button>
                                        </flux:modal.close>

                                        <flux:button variant="danger" type="submit" class="h-11!">{{ __('Reject proof') }}</flux:button>
                                    </div>
                                </form>
                            </flux:modal>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        @if ($overpaidOrders->isNotEmpty())
            <section class="space-y-3" aria-labelledby="overpaid-heading">
                <div>
                    <flux:heading size="lg" level="2" id="overpaid-heading">{{ __('Paid more than the total') }}</flux:heading>
                    <flux:text>{{ __('These buyers paid more than their order costs. Send the extra back to them. An order leaves this list once it is completed or refunded.') }}</flux:text>
                </div>

                <ul class="card divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($overpaidOrders as $order)
                        <li class="p-4">
                            <div class="flex flex-wrap items-baseline gap-x-2">
                                <flux:heading><flux:link :href="route('orders.show', $order)" wire:navigate class="inline-flex min-h-11 items-center">{{ $order->code }}</flux:link></flux:heading>
                                <flux:text>{{ $order->customer_name }}</flux:text>
                            </div>
                            <flux:text variant="strong" class="tabular-nums">{{ __(':paid paid, :extra more than the total', ['paid' => rupiah($order->amount_paid), 'extra' => rupiah(-$order->amountDue())]) }}</flux:text>
                            <flux:text>{{ $order->batch->title }} · {{ $order->fulfillment_status->label() }}</flux:text>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="space-y-3" aria-labelledby="rest-heading">
            <div>
                <flux:heading size="lg" level="2" id="rest-heading">{{ __('Down payments received') }}</flux:heading>
                <flux:text>{{ __('When the goods are ready, ask for the rest. The order moves to Ready and the buyer can pay the remaining amount.') }}</flux:text>
            </div>

            @if ($downPaymentOrders->isEmpty())
                <flux:callout icon="banknotes" :heading="__('No orders waiting for the rest')" :text="__('Orders with a paid down payment show here until you ask for the remaining amount.')" />
            @else
                <ul class="card divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($downPaymentOrders as $order)
                        <li class="flex flex-wrap items-center gap-4 p-4">
                            <div class="min-w-0 flex-1 basis-64">
                                <div class="flex flex-wrap items-baseline gap-x-2">
                                    <flux:heading><flux:link :href="route('orders.show', $order)" wire:navigate class="inline-flex min-h-11 items-center">{{ $order->code }}</flux:link></flux:heading>
                                    <flux:text>{{ $order->customer_name }}</flux:text>
                                </div>
                                <flux:text variant="strong" class="tabular-nums">{{ $order->awaitsShippingFee()
                                    ? __(':paid paid, :due plus shipping left', ['paid' => rupiah($order->amount_paid), 'due' => rupiah($order->amountDue())])
                                    : __(':paid paid, :due left', ['paid' => rupiah($order->amount_paid), 'due' => rupiah($order->amountDue())]) }}</flux:text>
                                <flux:text>{{ $order->batch->title }} · {{ $order->fulfillment_status->label() }}</flux:text>
                            </div>

                            @if ($order->awaitsShippingFee())
                                <flux:button class="h-11!" :href="route('orders.show', $order)" wire:navigate>{{ __('Set the shipping fee') }}</flux:button>
                            @else
                                <flux:modal.trigger :name="'request-rest-'.$order->id">
                                    <flux:button class="h-11!">{{ __('Ask for the rest') }}</flux:button>
                                </flux:modal.trigger>

                                <flux:modal :name="'request-rest-'.$order->id" class="max-w-md">
                                    <form method="POST" action="{{ route('orders.final-payment', $order) }}" class="space-y-6">
                                        @csrf
                                        @method('PATCH')

                                        <div>
                                            <flux:heading size="lg">{{ __('Ask :name for :amount?', ['name' => $order->customer_name, 'amount' => rupiah($order->amountDue())]) }}</flux:heading>
                                            <flux:subheading>{{ __('Order :code moves to Ready. Do this once the goods are in your hands.', ['code' => $order->code]) }}</flux:subheading>
                                        </div>

                                        <div class="flex justify-end space-x-2 rtl:space-x-reverse">
                                            <flux:modal.close>
                                                <flux:button variant="filled" class="h-11!">{{ __('Cancel') }}</flux:button>
                                            </flux:modal.close>

                                            <flux:button variant="primary" type="submit" class="h-11!">{{ __('Mark ready') }}</flux:button>
                                        </div>
                                    </form>
                                </flux:modal>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-layouts::app>
