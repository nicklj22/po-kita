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
@endphp

<x-layouts::public
    :title="__('Order :code', ['code' => $order->code])"
    :description="__('Order from :store', ['store' => $batch->store->name])"
    :indexable="false"
>
    <x-slot:hero>
        <div class="vstack gap-3 px-2 px-lg-4 py-4">
            <x-store-header :store="$batch->store" />
            <div>
                <p>{{ __('Order code') }}</p>
                <h1 class="display-4 fw-bold">{{ $order->code }}</h1>
                <p class="text-body-secondary">{{ __('Ordered :date', ['date' => datetime_wib($order->created_at)]) }}</p>
                <a href="{{ route('batches.public', $batch) }}" class="link-tap">{{ $batch->title }}</a>
            </div>
        </div>
    </x-slot:hero>

    <div class="row g-3">
        @if (session('status') === 'order-placed')
            <div class="col-12">
                <x-notice icon="check-circle" :heading="__('Order placed')" :text="__('Save the order link below. It is the only way back to this page.')" />
            </div>
        @elseif (session('status') === 'proof-sent')
            <div class="col-12">
                <x-notice icon="check-circle" :heading="__('Proof sent')" :text="__('The seller checks your transfer and confirms the payment on this page.')" />
            </div>
        @endif

        @if ($nextStep)
            <div class="col-lg-7">
                <section class="card h-100" aria-labelledby="next-step-heading">
                    <div class="card-body vstack gap-3">
                        <h2 id="next-step-heading">{{ $nextStep }}</h2>

                        @error('payment')
                            <x-notice color="danger" icon="x-circle" :heading="$message" />
                        @enderror

                        @if ($paymentsPaused)
                            <p>{{ __('Don\'t send money for this order until this page shows the payment options again.') }}</p>
                            @if ($waitingProof)
                                <p>{{ __('Your transfer proof from :date is still waiting for the seller.', ['date' => datetime_wib($waitingProof->created_at)]) }}</p>
                            @endif
                        @elseif ($waitingProof)
                            <p>{{ __('You sent it on :date. Your payment shows as confirmed here once the seller approves it.', ['date' => datetime_wib($waitingProof->created_at)]) }}</p>
                        @elseif ($due)
                            @if ($rejectedProof)
                                <x-notice color="danger" icon="exclamation-triangle" :heading="__('The seller rejected your last proof')" :text="$rejectedProof->rejection_reason" />
                            @endif

                            @if ($midtrans)
                                <form method="POST" action="{{ URL::signedRoute('orders.payments.midtrans', $order) }}" class="d-grid gap-2">
                                    @csrf
                                    <button type="submit" class="btn btn-primary btn-lg">{{ __('Pay :amount with Midtrans', ['amount' => rupiah($order->amountFor($due))]) }}</button>
                                    <p class="text-center text-body-secondary">{{ __('You choose how to pay on the Midtrans page.') }}</p>
                                </form>
                                <p id="snap-error" class="text-danger-emphasis" hidden>{{ __('Midtrans did not load. Check your connection, then tap the button again.') }}</p>
                                <hr class="my-0">
                            @endif

                            <h3>{{ $midtrans ? __('Or pay by transfer') : __('Pay by transfer') }}</h3>

                            @if ($accounts->isEmpty())
                                <p>{{ __('The seller has not added a payment account yet.') }}</p>
                            @else
                                @if ($midtransStarted)
                                    <x-notice color="warning" icon="clock" :heading="__('You started a Midtrans payment')" :text="__('Tap the Midtrans button to see its payment details again. Pay by transfer only if that payment expires, or you pay twice.')" />
                                @endif

                                <p>{{ __('Send exactly :amount to one of these accounts.', ['amount' => rupiah($order->amountFor($due))]) }}</p>

                                <ul class="list-group list-group-flush border-top border-bottom">
                                    @foreach ($accounts as $account)
                                        <li class="list-group-item vstack gap-2">
                                            <div x-data="{ copied: false }" class="d-flex align-items-center justify-content-between gap-3">
                                                <div>
                                                    <p class="fw-bold">{{ $account->provider }}</p>
                                                    <p>{{ $account->account_name }}</p>
                                                    @if ($account->account_number)
                                                        <p x-ref="number" class="font-monospace text-break">{{ $account->account_number }}</p>
                                                    @endif
                                                </div>

                                                @if ($account->account_number)
                                                    <x-copy-button copies="number" :label="__('Copy')" class="flex-shrink-0" aria-label="{{ __('Copy the :provider account number', ['provider' => $account->provider]) }}" />
                                                @endif
                                            </div>

                                            @if ($account->type === PaymentMethodType::Qris && $account->qrisImageUrl())
                                                <img src="{{ $account->qrisImageUrl() }}" alt="{{ __('QRIS code for :name', ['name' => $account->account_name]) }}" class="img-fluid rounded" width="256">
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>

                                <form method="POST" action="{{ URL::signedRoute('orders.payments.manual', $order) }}" enctype="multipart/form-data" class="d-grid gap-3">
                                    @csrf
                                    <x-file-input
                                        name="proof"
                                        accept="image/jpeg,image/png,image/webp,application/pdf"
                                        :label="__('Transfer proof')"
                                        :hint="__('A screenshot, photo, or PDF of the transfer, up to 2 MB.')"
                                        required
                                   
                                    />
                                    <button type="submit" class="btn {{ $midtrans ? 'btn-light' : 'btn-primary btn-lg' }}">{{ __('Send proof') }}</button>
                                </form>
                            @endif
                        @endif
                    </div>
                </section>
            </div>
        @endif

        <div class="{{ $nextStep ? 'col-lg-5' : 'col-12' }}">
            <section class="card" aria-labelledby="items-heading">
                <div class="card-body vstack gap-4">
                    <x-order-progress :order="$order" />

                    <dl class="vstack gap-2">
                        <div class="d-flex justify-content-between gap-3">
                            <dt>{{ __('Payment') }}</dt>
                            <dd><x-order-status :status="$order->payment_status" /></dd>
                        </div>
                        <div class="d-flex justify-content-between gap-3">
                            <dt>{{ __('Order') }}</dt>
                            <dd><x-order-status :status="$order->fulfillment_status" /></dd>
                        </div>
                        @if ($order->tracking_number)
                            <div class="d-flex justify-content-between gap-3">
                                <dt>{{ __('Tracking number') }}</dt>
                                <dd class="font-monospace text-break">{{ $order->tracking_number }}</dd>
                            </div>
                        @endif
                    </dl>

                    <div class="vstack gap-2">
                        <h2 id="items-heading">{{ __('Items') }}</h2>
                        <ul class="list-unstyled vstack gap-2">
                            @foreach ($order->items as $item)
                                <li class="d-flex justify-content-between gap-3">
                                    <span>
                                        {{ $item->item_name }}
                                        <span class="d-block small font-monospace text-body-secondary">{{ $item->qty }} × {{ rupiah($item->unit_price) }}</span>
                                    </span>
                                    <span class="font-monospace text-nowrap">{{ rupiah($item->unit_price * $item->qty) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>

                <hr class="ticket-tear">

                <dl class="card-body vstack gap-2">
                    <div class="d-flex justify-content-between gap-3 fw-bold">
                        <dt class="fw-bold">{{ __('Total') }}</dt>
                        <dd class="text-nowrap">{{ rupiah($order->subtotal) }}</dd>
                    </div>
                    @if ($order->dp_amount > 0)
                        <div class="d-flex justify-content-between gap-3">
                            <dt>{{ __('Down payment') }}</dt>
                            <dd class="font-monospace text-nowrap">{{ rupiah($order->dp_amount) }}</dd>
                        </div>
                    @endif
                    <div class="d-flex justify-content-between gap-3">
                        <dt>{{ __('Paid') }}</dt>
                        <dd class="font-monospace text-nowrap">{{ rupiah($order->amount_paid) }}</dd>
                    </div>
                    @unless ($stopped)
                        <div class="d-flex justify-content-between gap-3">
                            <dt>{{ __('Still to pay') }}</dt>
                            <dd class="font-monospace text-nowrap">{{ rupiah(max($amountDue, 0)) }}</dd>
                        </div>
                    @endunless
                    @if ($amountDue < 0 && $order->payment_status !== PaymentStatus::Refunded)
                        <div class="d-flex justify-content-between gap-3">
                            <dt>{{ __('Paid too much, the seller sends it back') }}</dt>
                            <dd class="font-monospace text-nowrap">{{ rupiah(-$amountDue) }}</dd>
                        </div>
                    @endif
                </dl>
            </section>
        </div>

        <div class="col-lg-6">
            <section class="card h-100" aria-labelledby="link-heading">
                <div class="card-body vstack gap-3">
                    <h2 id="link-heading">{{ __('Order link') }}</h2>
                    <x-share-link :url="$link" :label="__('Order link')" />
                    <p class="text-body-secondary">{{ __('Bookmark this page or send the link to yourself. Anyone with the link can see this order.') }}</p>
                </div>
            </section>
        </div>

        <div class="col-lg-6">
            <section class="card h-100" aria-labelledby="delivery-heading">
                <div class="card-body vstack gap-3">
                    <h2 id="delivery-heading">{{ __('Delivery') }}</h2>

                    <dl class="vstack gap-2">
                        <div>
                            <dt class="text-body-secondary">{{ __('Name') }}</dt>
                            <dd>{{ $order->customer_name }}</dd>
                        </div>
                        <div>
                            <dt class="text-body-secondary">{{ __('WhatsApp number') }}</dt>
                            <dd>{{ $order->customer_whatsapp }}</dd>
                        </div>
                        @if ($order->customer_email)
                            <div>
                                <dt class="text-body-secondary">{{ __('Email') }}</dt>
                                <dd class="text-break">{{ $order->customer_email }}</dd>
                            </div>
                        @endif
                        <div>
                            <dt class="text-body-secondary">{{ __('Shipping address') }}</dt>
                            <dd class="text-pre-line">{{ $order->shipping_address }}</dd>
                        </div>
                    </dl>
                </div>
            </section>
        </div>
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
