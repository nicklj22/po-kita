@use('App\Enums\BatchStatus')
@use('App\Enums\DpType')
@use('App\Notifications\Channels\WhatsAppChannel')

@php
    $downPayment = match ($batch->dp_type) {
        DpType::None => __('none, buyers pay in full'),
        DpType::Percent => __(':value% of the order', ['value' => $batch->dp_value]),
        DpType::Fixed => __(':amount per order', ['amount' => rupiah($batch->dp_value)]),
    };

    $delivery = array_filter([
        ! $batch->allow_shipping ? null : ($batch->flat_shipping_fee === null
            ? __('Shipping, with a fee you set for each order.')
            : __('Shipping for :fee per order.', ['fee' => rupiah($batch->flat_shipping_fee)])),
        $batch->allow_pickup ? __('Pickup: :place.', ['place' => rtrim($batch->pickup_location ?? '', '.')]) : null,
    ]);

    $actions = [
        BatchStatus::Open->value => __('Open for orders'),
        BatchStatus::Closed->value => __('Close orders'),
        BatchStatus::Fulfilling->value => __('Start fulfilment'),
        BatchStatus::Completed->value => __('Mark completed'),
    ];

    $status = $batch->displayStatus();
@endphp

<x-layouts::app :title="$batch->title">
    <div class="col-xl-10 vstack gap-5">
        <div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
            <div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <h1>{{ $batch->title }}</h1>
                    <x-batch-status :status="$status" />
                </div>
                <p class="text-body-secondary">
                    {{ __('Opens :opens · Closes :closes', ['opens' => datetime_wib($batch->opens_at), 'closes' => datetime_wib($batch->closes_at)]) }}
                </p>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('batches.edit', $batch) }}" class="btn btn-light"><i class="bi bi-pencil me-1" aria-hidden="true"></i> {{ __('Edit') }}</a>
                <form method="POST" action="{{ route('batches.duplicate', $batch) }}">
                    @csrf
                    <button type="submit" class="btn btn-light"><i class="bi bi-copy me-1" aria-hidden="true"></i> {{ __('Duplicate') }}</button>
                </form>
            </div>
        </div>

        <x-batch-nav :batch="$batch" />

        @if (session('status'))
            <x-notice icon="check-circle" :heading="session('status')" />
        @endif

        @error('status')
            <x-notice color="danger" icon="x-circle" :heading="$message" />
        @enderror

        @error('product')
            <x-notice color="danger" icon="x-circle" :heading="$message" />
        @enderror

        <section class="vstack gap-3">
            <h2>{{ __('Order link') }}</h2>
            <x-share-link :url="route('batches.public', $batch)" :label="__('Order link')" :text="$status === BatchStatus::Open ? __('Pre-order :title is open until :date. Order here:', ['title' => $batch->title, 'date' => datetime_wib($batch->closes_at)]) : null">
                <a href="{{ route('batches.public', $batch) }}" class="btn btn-light" target="_blank"><i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i> {{ __('Open the page') }}</a>
            </x-share-link>
            <p class="text-body-secondary">
                {{ $batch->status === BatchStatus::Draft
                    ? __('Buyers can open this link once you open the batch. Until then, only you can preview it.')
                    : __('Post this link on Instagram, TikTok, or WhatsApp.') }}
            </p>
            <div class="d-flex align-items-center gap-3">
                <img src="{{ route('batches.qr-code', $batch) }}" alt="{{ __('QR code of the order link') }}" width="112" height="112" class="flex-shrink-0 rounded border">
                <div class="vstack gap-2 align-items-start">
                    <p class="text-body-secondary">{{ __('Buyers scan this code to open the order page. Use it in an Instagram Story or on a flyer.') }}</p>
                    <a href="{{ route('batches.qr-code', $batch) }}" class="btn btn-light" download="{{ $batch->slug }}-qr.png"><i class="bi bi-download me-1" aria-hidden="true"></i> {{ __('Download QR code') }}</a>
                </div>
            </div>
        </section>

        <section class="vstack gap-3">
            <h2>{{ __('Status') }}</h2>
            <p class="text-body-secondary">
                {{ __('Down payment: :dp.', ['dp' => $downPayment]) }}
                {{ $batch->payment_window_hours === null
                    ? __('Unpaid orders do not expire.')
                    : trans_choice('{1} Unpaid orders expire after 1 hour.|[2,*] Unpaid orders expire after :count hours.', $batch->payment_window_hours) }}
            </p>
            <p class="text-body-secondary">{{ implode(' ', $delivery) }}</p>

            @if ($status !== $batch->status)
                <p class="text-body-secondary">{{ __('Its closing time has passed, so buyers can no longer order.') }}</p>
            @endif

            @if ($status->nextStatuses() === [])
                <p class="text-body-secondary">{{ __('This batch is :status, so its status can no longer change.', ['status' => strtolower($status->label())]) }}</p>
            @else
                <div class="d-flex flex-wrap gap-2">
                    @foreach ($status->nextStatuses() as $next)
                        @if ($next === BatchStatus::Cancelled)
                            <button type="button" class="btn btn-link" data-bs-toggle="modal" data-bs-target="#cancel-batch"><i class="bi bi-x-lg me-1" aria-hidden="true"></i> {{ __('Cancel batch') }}</button>
                        @else
                            <form method="POST" action="{{ route('batches.status', $batch) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="{{ $next->value }}">

                                <button type="submit" class="btn {{ $loop->first ? 'btn-primary' : 'btn-light' }}">{{ $actions[$next->value] }}</button>
                            </form>
                        @endif
                    @endforeach
                </div>

                @if ($status->canMoveTo(BatchStatus::Cancelled))
                    <x-modal
                        id="cancel-batch"
                        :title="__('Cancel :title?', ['title' => $batch->title])"
                        :action="route('batches.status', $batch)"
                        :cancel="__('Keep batch')"
                        :submit="__('Cancel batch')"
                        color="danger"
                    >
                        <input type="hidden" name="status" value="{{ BatchStatus::Cancelled->value }}">
                        <p>{{ __('Buyers can no longer order, and the batch cannot be reopened.') }}
                            {{ WhatsAppChannel::isOn() ? __('Buyers who are still waiting are told on WhatsApp, and by email if they gave an address.') : __('Buyers who are still waiting get an email if they gave an address.') }}
                            {{ __('Cancel and refund their orders yourself.') }}</p>
                    </x-modal>
                @endif
            @endif
        </section>

        <section class="vstack gap-3">
            <div class="d-flex align-items-center justify-content-between gap-3">
                <h2>{{ __('Products') }}</h2>
                <a href="{{ route('batches.products.create', $batch) }}" class="btn btn-light"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i> {{ __('Add product') }}</a>
            </div>

            @if ($batch->products->isEmpty())
                <x-notice icon="box-seam" :heading="__('No products yet')" :text="__('Add at least one product before you open the batch.')" />
            @else
                <div class="list-group list-group-flush">
                    @foreach ($batch->products as $product)
                        @php($canDelete = auth()->user()->can('delete', $product))
                        <div class="d-flex flex-wrap align-items-center gap-3 list-group-item">
                            @if ($product->imageUrl())
                                <img src="{{ $product->imageUrl() }}" alt="" class="thumb">
                            @endif

                            <div class="col">
                                <p class="fw-bold">{{ $product->name }}</p>
                                <p class="text-body-secondary">
                                    {{ rupiah($product->price) }} · {{ $product->quota === null ? __('no quota') : __('quota :quota', ['quota' => $product->quota]) }}
                                </p>
                                @if ($product->variants->isNotEmpty())
                                    <p class="text-body-secondary">
                                        {{ $product->variants->map(fn ($variant) => $variant->extra_price > 0 ? $variant->name.' (+'.rupiah($variant->extra_price).')' : $variant->name)->join(', ') }}
                                    </p>
                                @endif
                            </div>

                            <div class="d-flex flex-wrap gap-2">
                                <div x-data="{ copied: false }">
                                    <span x-ref="link" class="visually-hidden" aria-hidden="true">{{ route('batches.public', $batch) }}#product-{{ $product->id }}</span>
                                    <button type="button" class="btn btn-light" aria-label="{{ __('Copy the link to :name', ['name' => $product->name]) }}" x-on:click="copied = await copyText($refs.link); setTimeout(() => copied = false, 2000)"><i class="bi bi-link-45deg me-1" aria-hidden="true"></i>
                                        <span x-show="! copied">{{ __('Copy link') }}</span>
                                        <span x-show="copied" x-cloak>{{ __('Copied') }}</span>
                                    </button>
                                </div>
                                <a href="{{ route('products.edit', $product) }}" class="btn btn-light"><i class="bi bi-pencil me-1" aria-hidden="true"></i> {{ __('Edit') }}</a>

                                @if ($canDelete)
                                    <button type="button" class="btn btn-link" data-bs-toggle="modal" data-bs-target="#delete-product-{{ $product->id }}"><i class="bi bi-trash me-1" aria-hidden="true"></i> {{ __('Delete') }}</button>
                                @endif
                            </div>

                            @if ($canDelete)
                                <x-modal
                                    id="delete-product-{{ $product->id }}"
                                    :title="__('Delete :name?', ['name' => $product->name])"
                                    :action="route('products.destroy', $product)"
                                    method="DELETE"
                                    :submit="__('Delete')"
                                    color="danger"
                                >
                                    <p>{{ __('The product and its variants are removed from this batch.') }}</p>
                                </x-modal>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        @if ($batch->status !== BatchStatus::Draft)
            @php($emails = $batch->ordersToEmail()->count())
            @php($chats = $batch->ordersToMessage()->count())
            <section class="vstack gap-3" aria-labelledby="news-heading">
                <h2 id="news-heading">{{ __('News for buyers') }}</h2>

                <form method="POST" action="{{ route('batches.updates.store', $batch) }}" class="vstack gap-3">
                    @csrf
                    <x-textarea
                        name="message"
                        :label="__('Message')"
                        :hint="__('For example that the goods have arrived. It appears on the order page of every buyer in this batch.')"
                        rows="3"
                        maxlength="1000"
                        required
                    >{{ old('message') }}</x-textarea>

                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <button type="submit" class="btn btn-light">{{ __('Post news') }}</button>
                        <p class="text-body-secondary">
                            @if ($chats > 0)
                                {{ trans_choice('{1} Also sent to 1 buyer on WhatsApp.|[2,*] Also sent to :count buyers on WhatsApp.', $chats) }}
                            @endif
                            @if ($emails > 0 || $chats === 0)
                                {{ trans_choice('{0} No buyer gave an email address.|{1} Also emailed to 1 buyer.|[2,*] Also emailed to :count buyers.', $emails) }}
                            @endif
                        </p>
                    </div>
                </form>

                @if ($batch->updates->isNotEmpty())
                    <ul class="list-group list-group-flush">
                        @foreach ($batch->updates as $update)
                            <li class="list-group-item d-flex flex-wrap align-items-start gap-3">
                                <div class="col-12 col-md">
                                    <p class="text-break text-pre-line">{{ $update->message }}</p>
                                    <p class="small text-body-secondary">{{ datetime_wib($update->created_at) }}</p>
                                </div>
                                <button type="button" class="btn btn-link" data-bs-toggle="modal" data-bs-target="#delete-update-{{ $update->id }}"><i class="bi bi-trash me-1" aria-hidden="true"></i> {{ __('Delete') }}</button>

                                <x-modal
                                    id="delete-update-{{ $update->id }}"
                                    :title="__('Delete this news?')"
                                    :action="route('batches.updates.destroy', [$batch, $update])"
                                    method="DELETE"
                                    :submit="__('Delete')"
                                    color="danger"
                                >
                                    <p>{{ __('It disappears from the order pages. Emails that were already sent stay with the buyers.') }}</p>
                                </x-modal>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif
    </div>
</x-layouts::app>
