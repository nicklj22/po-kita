@use('App\Enums\BatchStatus')
@use('App\Enums\DeliveryMethod')
@use('App\Enums\FulfillmentStatus')
@use('App\Enums\PaymentAttemptStatus')
@use('App\Enums\PaymentMethodType')
@use('App\Enums\PaymentStatus')
@use('Illuminate\Support\Facades\URL')

@php
    $batch = $order->batch;
    $link = URL::signedRoute('orders.track', $order);
    $amountDue = $order->amountDue();
    $due = $order->duePayment();
    $expired = $order->payment_status === PaymentStatus::Expired;
    $stopped = $order->fulfillment_status === FulfillmentStatus::Cancelled || $batch->status === BatchStatus::Cancelled || $expired;
    $waitingProof = $order->payments->first(fn ($payment) => $payment->status === PaymentAttemptStatus::Pending);
    $lastAttempt = $order->payments->sortByDesc('id')->first();
    $rejectedProof = $lastAttempt?->status === PaymentAttemptStatus::Rejected ? $lastAttempt : null;
    $accounts = $batch->store->paymentMethods;
    $hasQris = $accounts->contains(fn ($account) => $account->type === PaymentMethodType::Qris && $account->qrisImageUrl());
    $pickup = $order->delivery_method === DeliveryMethod::Pickup;
    $feeLater = $order->awaitsShippingFee();
    $paymentsPaused = $due !== null && $order->sellerIsSuspended();

    $nextStep = match (true) {
        $order->fulfillment_status === FulfillmentStatus::Cancelled => __('This order was cancelled.'),
        $batch->status === BatchStatus::Cancelled => __('This PO was cancelled. The seller will contact you about your order.'),
        $expired => __('This order expired because it was not paid in time.'),
        $paymentsPaused => __('This store is not taking payments right now.'),
        $waitingProof !== null => __('The seller is checking your transfer proof.'),
        $order->payment_status === PaymentStatus::Unpaid && $order->dp_amount > 0 => __('Pay the :amount down payment to confirm your order.', ['amount' => rupiah($order->dp_amount)]),
        $order->payment_status === PaymentStatus::Unpaid => __('Pay :amount to confirm your order.', ['amount' => rupiah($amountDue)]),
        $order->payment_status === PaymentStatus::DpPaid && $order->fulfillment_status === FulfillmentStatus::Ready => __('Your order is ready. Pay the remaining :amount.', ['amount' => rupiah($amountDue)]),
        $order->payment_status === PaymentStatus::DpPaid && $feeLater => __('Down payment received. The seller asks for the remaining :amount and the shipping fee when your order is ready.', ['amount' => rupiah($amountDue)]),
        $order->payment_status === PaymentStatus::DpPaid && $order->dp_amount === 0 => __('Payment received. The seller asks for the remaining :amount when your order is ready.', ['amount' => rupiah($amountDue)]),
        $order->payment_status === PaymentStatus::Paid && $feeLater => __('Payment received. The seller asks for the shipping fee when your order is ready.'),
        $order->payment_status === PaymentStatus::Paid && $pickup && $order->fulfillment_status === FulfillmentStatus::Ready => __('Your order is ready. Pick it up: :place.', ['place' => rtrim($batch->pickup_location ?? '', '.')]),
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
                <x-notice icon="check-circle" :heading="__('Order placed')" :text="__('Save the order link below. If you lose it, your order code and WhatsApp number bring you back here.')" />
            </div>
        @elseif (session('status') === 'proof-sent')
            <div class="col-12">
                <x-notice icon="check-circle" :heading="__('Proof sent')" :text="__('The seller checks your transfer and confirms the payment on this page.')" />
            </div>
        @elseif (session('status') === 'review-saved')
            <div class="col-12">
                <x-notice icon="check-circle" :heading="__('Review saved')" :text="__('Thank you. You can change it here at any time.')" />
            </div>
        @endif

        @if ($order->canBeReviewed())
            <div class="{{ $nextStep ? 'col-12' : 'col-lg-7' }}">
                <section class="card h-100" aria-labelledby="review-heading">
                    <div class="card-body vstack gap-3">
                        <h2 id="review-heading">{{ $order->review ? __('Your review') : __('How was your order?') }}</h2>
                        <x-review-form :order="$order" />
                    </div>
                </section>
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

                        @if ($expired && $order->fulfillment_status !== FulfillmentStatus::Cancelled)
                            <p>{{ __('Don\'t send money for it. Its items went back on sale.') }}</p>
                            @if ($batch->isAcceptingOrders())
                                <a href="{{ route('batches.public', $batch) }}" class="btn btn-primary btn-lg">{{ __('Order again') }}</a>
                            @endif
                        @elseif ($paymentsPaused)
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

                            @if ($order->payment_status === PaymentStatus::Unpaid && $order->fulfillment_status === FulfillmentStatus::Pending && $order->payment_due_at)
                                <p>{{ __('Pay or send your proof before :date. After that the order expires and its items go back on sale.', ['date' => datetime_wib($order->payment_due_at)]) }}</p>
                            @endif

                            <h3>{{ $hasQris ? __('Pay by transfer or QRIS') : __('Pay by transfer') }}</h3>

                            @if ($accounts->isEmpty())
                                <p>{{ __('The seller has not added a payment account yet.') }}</p>
                            @else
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

                                    @unless ($hasQris)
                                        <li class="list-group-item vstack gap-2">
                                            <p class="fw-bold">{{ __('QRIS (sample)') }}</p>
                                            <x-sample-qris />
                                            <p>{{ __('This sample shows where the seller\'s QRIS code goes. It cannot receive money, so send your payment to an account above.') }}</p>
                                        </li>
                                    @endunless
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
                                    <button type="submit" class="btn btn-primary btn-lg">{{ __('Send proof') }}</button>
                                </form>
                            @endif
                        @endif
                    </div>
                </section>
            </div>
        @endif

        <div class="{{ $nextStep || $order->canBeReviewed() ? 'col-lg-5' : 'col-12' }}">
            <section class="card" aria-labelledby="items-heading">
                <div class="card-body vstack gap-4">
                    <x-order-progress :order="$order" />

                    <dl class="vstack gap-2">
                        <div class="d-flex justify-content-between gap-3">
                            <dt>{{ __('Payment') }}</dt>
                            <dd><x-order-status :status="$order->payment_status" :label="$order->paymentLabel()" /></dd>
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
                                    <x-item-line :item="$item" />
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>

                <hr class="ticket-tear">

                <dl class="card-body vstack gap-2">
                    @if (! $pickup && $order->shipping_fee !== 0)
                        <div class="d-flex justify-content-between gap-3">
                            <dt>{{ __('Shipping fee') }}</dt>
                            <dd class="font-monospace text-end">{{ $feeLater ? __('Added by the seller later') : rupiah($order->shipping_fee) }}</dd>
                        </div>
                    @endif
                    <div class="d-flex justify-content-between gap-3 fw-bold">
                        <dt class="fw-bold">{{ $feeLater ? __('Total without shipping') : __('Total') }}</dt>
                        <dd class="text-nowrap">{{ rupiah($order->total()) }}</dd>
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

        @if ($order->refunds->isNotEmpty())
            <div class="col-12">
                <section class="card" aria-labelledby="refunds-heading">
                    <div class="card-body vstack gap-3">
                        <h2 id="refunds-heading">{{ __('Money sent back to you') }}</h2>
                        <ul class="list-unstyled vstack gap-3">
                            @foreach ($order->refunds as $refund)
                                <li class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                                    <div>
                                        <p class="font-monospace">{{ rupiah($refund->amount) }}</p>
                                        <p class="small text-body-secondary">{{ __('Sent back on :date', ['date' => datetime_wib($refund->created_at)]) }}</p>
                                    </div>
                                    <a href="{{ URL::signedRoute('orders.track.refund-proof', [$order, $refund]) }}" class="btn btn-light" target="_blank"><i class="bi bi-eye me-1" aria-hidden="true"></i> {{ __('View proof') }}</a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </section>
            </div>
        @endif

        @if ($batch->updates->isNotEmpty())
            <div class="col-12">
                <section class="card" aria-labelledby="news-heading">
                    <div class="card-body vstack gap-3">
                        <h2 id="news-heading">{{ __('News from the seller') }}</h2>
                        <ul class="list-unstyled vstack gap-3">
                            @foreach ($batch->updates as $update)
                                <li>
                                    <p class="text-break text-pre-line">{{ $update->message }}</p>
                                    <p class="small text-body-secondary">{{ datetime_wib($update->created_at) }}</p>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </section>
            </div>
        @endif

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
                            @if ($pickup)
                                <dt class="text-body-secondary">{{ __('Pickup place and time') }}</dt>
                                <dd>{{ $batch->pickup_location }}</dd>
                            @else
                                <dt class="text-body-secondary">{{ __('Shipping address') }}</dt>
                                <dd class="text-pre-line">{{ $order->shipping_address }}</dd>
                            @endif
                        </div>
                    </dl>
                </div>
            </section>
        </div>

        @if ($events->isNotEmpty())
            <div class="col-12">
                <section class="card" aria-labelledby="history-heading">
                    <div class="card-body vstack gap-3">
                        <h2 id="history-heading">{{ __('Order history') }}</h2>
                        <x-order-timeline :events="$events" />
                    </div>
                </section>
            </div>
        @endif
    </div>
</x-layouts::public>
