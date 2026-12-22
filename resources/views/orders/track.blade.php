@use('App\Enums\BatchStatus')
@use('App\Enums\FulfillmentStatus')
@use('App\Enums\PaymentAttemptStatus')
@use('App\Enums\PaymentChannel')
@use('App\Enums\PaymentMethodType')
@use('App\Enums\PaymentStatus')
@use('Illuminate\Support\Facades\URL')

@php
    $batch = $order->batch;
    $link = URL::signedRoute('orders.track', $order);
    $amountDue = $order->amountDue();
    $due = $order->duePayment();
    $stopped = $order->fulfillment_status === FulfillmentStatus::Cancelled || $batch->status === BatchStatus::Cancelled;
    $waitingProof = $order->payments->first(fn ($payment) => $payment->method === PaymentChannel::Manual && $payment->status === PaymentAttemptStatus::Pending);
    // Midtrans reports "pending" once the buyer has chosen a method, such as a virtual account, so paying by transfer as well would pay twice.
    $midtransStarted = $midtrans && $due !== null ? $order->payments->first(fn ($payment) => $payment->method === PaymentChannel::Midtrans
        && $payment->status === PaymentAttemptStatus::Pending
        && $payment->type === $due
        && ($payment->gateway_payload['transaction_status'] ?? null) === 'pending') : null;
    $lastAttempt = $order->payments->sortByDesc('id')->first();
    $rejectedProof = $lastAttempt?->status === PaymentAttemptStatus::Rejected ? $lastAttempt : null;
    $accounts = $batch->store->paymentMethods;
    $paymentsPaused = $due !== null && $order->sellerIsSuspended();

    $nextStep = match (true) {
        $order->fulfillment_status === FulfillmentStatus::Cancelled => __('This order was cancelled.'),
        $batch->status === BatchStatus::Cancelled => __('This PO was cancelled. The seller will contact you about your order.'),
        $paymentsPaused => __('This store is not taking payments right now.'),
        $waitingProof !== null => __('The seller is checking your transfer proof.'),
        $order->payment_status === PaymentStatus::Unpaid && $order->dp_amount > 0 => __('Pay the :amount down payment to confirm your order.', ['amount' => rupiah($order->dp_amount)]),
        $order->payment_status === PaymentStatus::Unpaid => __('Pay :amount to confirm your order.', ['amount' => rupiah($amountDue)]),
        $order->payment_status === PaymentStatus::DpPaid && $order->fulfillment_status === FulfillmentStatus::Ready => __('Your order is ready. Pay the remaining :amount.', ['amount' => rupiah($amountDue)]),
        $order->payment_status === PaymentStatus::DpPaid => __('Down payment received. The seller asks for the remaining :amount when your order is ready.', ['amount' => rupiah($amountDue)]),
        default => null,
    };

    $paymentColor = match ($order->payment_status) {
        PaymentStatus::Paid => 'green',
        PaymentStatus::DpPaid => 'blue',
        default => 'zinc',
    };

    $fulfillmentColor = match ($order->fulfillment_status) {
        FulfillmentStatus::Cancelled => 'red',
        FulfillmentStatus::Completed, FulfillmentStatus::Shipped => 'green',
        FulfillmentStatus::Pending => 'zinc',
        default => 'blue',
    };
@endphp

<x-layouts::public
    :title="__('Order :code', ['code' => $order->code])"
    :description="__('Order from :store', ['store' => $batch->store->name])"
    :indexable="false"
>
    <div class="space-y-6">
        <x-store-header :store="$batch->store" />

        @if (session('status') === 'order-placed')
            <flux:callout icon="check-circle" :heading="__('Order placed')" :text="__('Save the order link below. It is the only way back to this page.')" />
        @elseif (session('status') === 'proof-sent')
            <flux:callout icon="check-circle" :heading="__('Proof sent')" :text="__('The seller checks your transfer and confirms the payment on this page.')" />
        @endif

        @if ($nextStep)
            <section class="card space-y-4 border-t-4! border-t-brand! p-5" aria-labelledby="next-step-heading">
                <flux:heading size="lg" level="2" id="next-step-heading">{{ $nextStep }}</flux:heading>

                @error('payment')
                    <flux:callout variant="danger" icon="x-circle" :heading="$message" />
                @enderror

                @if ($paymentsPaused)
                    <flux:text>{{ __('Don\'t send money for this order until this page shows the payment options again.') }}</flux:text>
                    @if ($waitingProof)
                        <flux:text>{{ __('Your transfer proof from :date is still waiting for the seller.', ['date' => datetime_wib($waitingProof->created_at)]) }}</flux:text>
                    @endif
                @elseif ($waitingProof)
                    <flux:text>{{ __('You sent it on :date. Your payment shows as confirmed here once the seller approves it.', ['date' => datetime_wib($waitingProof->created_at)]) }}</flux:text>
                @elseif ($due)
                    @if ($rejectedProof)
                        <flux:callout icon="exclamation-triangle" :heading="__('The seller rejected your last proof')" :text="$rejectedProof->rejection_reason" />
                    @endif

                    @if ($midtrans)
                        <form method="POST" action="{{ URL::signedRoute('orders.payments.midtrans', $order) }}" class="space-y-2">
                            @csrf
                            <flux:button type="submit" variant="primary" class="h-11! w-full">{{ __('Pay :amount with Midtrans', ['amount' => rupiah($order->amountFor($due))]) }}</flux:button>
                            <flux:text class="text-center">{{ __('You choose how to pay on the Midtrans page.') }}</flux:text>
                        </form>
                        <flux:text id="snap-error" class="text-red-700 dark:text-red-400" hidden>{{ __('Midtrans did not load. Check your connection, then tap the button again.') }}</flux:text>
                    @endif

                    <div class="space-y-3 {{ $midtrans ? 'border-t border-zinc-200 pt-4 dark:border-zinc-700' : '' }}">
                        <flux:heading level="3">{{ $midtrans ? __('Or pay by transfer') : __('Pay by transfer') }}</flux:heading>

                        @if ($accounts->isEmpty())
                            <flux:text>{{ __('The seller has not added a payment account yet.') }}</flux:text>
                        @else
                            @if ($midtransStarted)
                                <flux:callout icon="clock" :heading="__('You started a Midtrans payment')" :text="__('Tap the Midtrans button to see its payment details again. Pay by transfer only if that payment expires, or you pay twice.')" />
                            @endif

                            <flux:text>{{ __('Send exactly :amount to one of these accounts.', ['amount' => rupiah($order->amountFor($due))]) }}</flux:text>

                            <ul class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                                @foreach ($accounts as $account)
                                    <li class="space-y-2 p-3">
                                        <div x-data="{ copied: false }" class="flex items-center justify-between gap-3">
                                            <div class="min-w-0">
                                                <flux:text variant="strong" class="font-medium">{{ $account->provider }}</flux:text>
                                                <flux:text>{{ $account->account_name }}</flux:text>
                                                @if ($account->account_number)
                                                    <flux:text x-ref="number" variant="strong" class="tabular-nums break-all">{{ $account->account_number }}</flux:text>
                                                @endif
                                            </div>

                                            @if ($account->account_number)
                                                <flux:button
                                                    icon="clipboard-document"
                                                    class="h-11! shrink-0"
                                                    :aria-label="__('Copy the :provider account number', ['provider' => $account->provider])"
                                                    x-on:click="copied = await copyText($refs.number); setTimeout(() => copied = false, 2000)"
                                                >
                                                    <span x-show="! copied">{{ __('Copy') }}</span>
                                                    <span x-show="copied" x-cloak>{{ __('Copied') }}</span>
                                                </flux:button>
                                            @endif
                                        </div>

                                        @if ($account->type === PaymentMethodType::Qris && $account->qrisImageUrl())
                                            <img src="{{ $account->qrisImageUrl() }}" alt="{{ __('QRIS code for :name', ['name' => $account->account_name]) }}" class="w-full max-w-64 rounded-md border border-zinc-200 bg-white dark:border-zinc-700">
                                        @endif
                                    </li>
                                @endforeach
                            </ul>

                            <form method="POST" action="{{ URL::signedRoute('orders.payments.manual', $order) }}" enctype="multipart/form-data" class="space-y-3">
                                @csrf
                                <x-file-input
                                    name="proof"
                                    accept="image/jpeg,image/png,image/webp,application/pdf"
                                    :label="__('Transfer proof')"
                                    :description="__('A screenshot, photo, or PDF of the transfer, up to 2 MB.')"
                                    required
                                />
                                <flux:button type="submit" :variant="$midtrans ? 'outline' : 'primary'" class="h-11! w-full">{{ __('Send proof') }}</flux:button>
                            </form>
                        @endif
                    </div>
                @endif
            </section>
        @endif

        <div class="nota-shadow">
            <div class="nota">
                <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2 px-5 pt-3 pb-4">
                    <div class="min-w-0">
                        <flux:text>{{ __('Order code') }}</flux:text>
                        <flux:heading level="1" class="text-3xl! font-extrabold! tracking-wider!">{{ $order->code }}</flux:heading>
                        <flux:text>{{ __('Ordered :date', ['date' => datetime_wib($order->created_at)]) }}</flux:text>
                        <flux:link :href="route('batches.public', $batch)" class="inline-flex min-h-11 items-center text-sm">{{ $batch->title }}</flux:link>
                    </div>
                </div>

                <section class="nota-line border-t px-5 py-4" aria-labelledby="status-heading">
                    <flux:heading level="2" id="status-heading" class="sr-only">{{ __('Status') }}</flux:heading>

                    <x-order-progress :order="$order" />

                    <dl class="mt-4 space-y-2">
                        <div class="flex items-center justify-between gap-4">
                            <dt><flux:text>{{ __('Payment') }}</flux:text></dt>
                            <dd><flux:badge size="sm" :color="$paymentColor">{{ $order->payment_status->label() }}</flux:badge></dd>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <dt><flux:text>{{ __('Order') }}</flux:text></dt>
                            <dd><flux:badge size="sm" :color="$fulfillmentColor">{{ $order->fulfillment_status->label() }}</flux:badge></dd>
                        </div>
                        @if ($order->tracking_number)
                            <div class="flex items-center justify-between gap-4">
                                <dt><flux:text>{{ __('Tracking number') }}</flux:text></dt>
                                <dd><flux:text variant="strong" class="font-medium">{{ $order->tracking_number }}</flux:text></dd>
                            </div>
                        @endif
                    </dl>
                </section>

                <section class="nota-line border-t" aria-labelledby="items-heading">
                    <flux:heading size="lg" level="2" id="items-heading" class="px-5 pt-4">{{ __('Items') }}</flux:heading>

                    <ul class="px-5">
                        @foreach ($order->items as $item)
                            <li class="flex items-start justify-between gap-4 py-3">
                                <div class="min-w-0">
                                    <flux:text variant="strong">{{ $item->item_name }}</flux:text>
                                    <flux:text class="tabular-nums">{{ $item->qty }} × {{ rupiah($item->unit_price) }}</flux:text>
                                </div>
                                <flux:text variant="strong" class="shrink-0 tabular-nums">{{ rupiah($item->unit_price * $item->qty) }}</flux:text>
                            </li>
                        @endforeach
                    </ul>

                    <dl class="nota-line space-y-2 border-t px-5 pt-4 pb-2">
                        <div class="flex justify-between gap-4">
                            <dt><flux:text variant="strong" class="font-medium">{{ __('Total') }}</flux:text></dt>
                            <dd><flux:text variant="strong" class="font-medium tabular-nums">{{ rupiah($order->subtotal) }}</flux:text></dd>
                        </div>
                        @if ($order->dp_amount > 0)
                            <div class="flex justify-between gap-4">
                                <dt><flux:text>{{ __('Down payment') }}</flux:text></dt>
                                <dd><flux:text class="tabular-nums">{{ rupiah($order->dp_amount) }}</flux:text></dd>
                            </div>
                        @endif
                        <div class="flex justify-between gap-4">
                            <dt><flux:text>{{ __('Paid') }}</flux:text></dt>
                            <dd><flux:text class="tabular-nums">{{ rupiah($order->amount_paid) }}</flux:text></dd>
                        </div>
                        @unless ($stopped)
                            <div class="flex justify-between gap-4">
                                <dt><flux:text>{{ __('Still to pay') }}</flux:text></dt>
                                <dd><flux:text class="tabular-nums">{{ rupiah(max($amountDue, 0)) }}</flux:text></dd>
                            </div>
                        @endunless
                        @if ($amountDue < 0 && $order->payment_status !== PaymentStatus::Refunded)
                            <div class="flex justify-between gap-4">
                                <dt><flux:text>{{ __('Paid too much, the seller sends it back') }}</flux:text></dt>
                                <dd><flux:text class="tabular-nums">{{ rupiah(-$amountDue) }}</flux:text></dd>
                            </div>
                        @endif
                    </dl>
                </section>
            </div>
        </div>

        <section class="space-y-3" aria-labelledby="link-heading">
            <flux:heading size="lg" level="2" id="link-heading">{{ __('Order link') }}</flux:heading>
            <div x-data="{ copied: false }" class="space-y-2">
                <flux:input x-ref="link" :value="$link" :aria-label="__('Order link')" readonly onclick="this.select()" />
                <flux:button
                    icon="clipboard-document"
                    class="h-11! w-full"
                    x-on:click="copied = await copyText($refs.link); setTimeout(() => copied = false, 2000)"
                >
                    <span x-show="! copied">{{ __('Copy link') }}</span>
                    <span x-show="copied" x-cloak>{{ __('Copied') }}</span>
                </flux:button>
            </div>
            <flux:text>{{ __('Bookmark this page or send the link to yourself. Anyone with the link can see this order.') }}</flux:text>
        </section>

        <section class="card p-5" aria-labelledby="delivery-heading">
            <flux:heading size="lg" level="2" id="delivery-heading">{{ __('Delivery') }}</flux:heading>

            <dl class="mt-3 space-y-3">
                <div>
                    <dt><flux:text>{{ __('Name') }}</flux:text></dt>
                    <dd><flux:text variant="strong">{{ $order->customer_name }}</flux:text></dd>
                </div>
                <div>
                    <dt><flux:text>{{ __('WhatsApp number') }}</flux:text></dt>
                    <dd><flux:text variant="strong">{{ $order->customer_whatsapp }}</flux:text></dd>
                </div>
                @if ($order->customer_email)
                    <div>
                        <dt><flux:text>{{ __('Email') }}</flux:text></dt>
                        <dd><flux:text variant="strong" class="break-all">{{ $order->customer_email }}</flux:text></dd>
                    </div>
                @endif
                <div>
                    <dt><flux:text>{{ __('Shipping address') }}</flux:text></dt>
                    <dd><flux:text variant="strong" class="whitespace-pre-line">{{ $order->shipping_address }}</flux:text></dd>
                </div>
            </dl>
        </section>
    </div>

    @if ($midtrans && session('snap_token'))
        <script src="{{ config('services.midtrans.snap_url') }}/snap/snap.js" data-client-key="{{ config('services.midtrans.client_key') }}"></script>
        <script>
            if (window.snap) {
                window.snap.pay(@js(session('snap_token')), {
                    onSuccess: () => window.location.reload(),
                    onPending: () => window.location.reload(),
                });
            } else {
                document.getElementById('snap-error').hidden = false;
            }
        </script>
    @endif
</x-layouts::public>
