@use('App\Enums\BatchStatus')
@use('App\Enums\DpType')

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
    <div class="w-full max-w-3xl space-y-8">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <flux:heading size="xl" level="1">{{ $batch->title }}</flux:heading>
                    <x-batch-status :status="$status" />
                </div>
                <flux:subheading size="lg">
                    {{ __('Opens :opens · Closes :closes', ['opens' => datetime_wib($batch->opens_at), 'closes' => datetime_wib($batch->closes_at)]) }}
                </flux:subheading>
            </div>

            <div class="flex flex-wrap gap-2">
                <flux:button icon="pencil-square" class="h-11!" :href="route('batches.edit', $batch)" wire:navigate>{{ __('Edit') }}</flux:button>
                <form method="POST" action="{{ route('batches.duplicate', $batch) }}">
                    @csrf
                    <flux:button type="submit" icon="document-duplicate" class="h-11!">{{ __('Duplicate') }}</flux:button>
                </form>
            </div>
        </div>

        <x-batch-nav :batch="$batch" />

        @if (session('status'))
            <flux:callout icon="check-circle" :heading="session('status')" />
        @endif

        @error('status')
            <flux:callout variant="danger" icon="x-circle" :heading="$message" />
        @enderror

        @error('product')
            <flux:callout variant="danger" icon="x-circle" :heading="$message" />
        @enderror

        <section class="space-y-3">
            <flux:heading size="lg" level="2">{{ __('Order link') }}</flux:heading>
            <x-share-link :url="route('batches.public', $batch)" :label="__('Order link')" :text="$status === BatchStatus::Open ? __('Pre-order :title is open until :date. Order here:', ['title' => $batch->title, 'date' => datetime_wib($batch->closes_at)]) : null">
                <flux:button icon="arrow-top-right-on-square" class="h-11!" :href="route('batches.public', $batch)" target="_blank">{{ __('Open the page') }}</flux:button>
            </x-share-link>
            <flux:text>
                {{ $batch->status === BatchStatus::Draft
                    ? __('Buyers can open this link once you open the batch. Until then, only you can preview it.')
                    : __('Post this link on Instagram, TikTok, or WhatsApp.') }}
            </flux:text>
            <div class="flex items-center gap-4">
                <img src="{{ route('batches.qr-code', $batch) }}" alt="{{ __('QR code of the order link') }}" width="112" height="112" class="size-28 shrink-0 rounded-md border border-zinc-200 dark:border-zinc-700">
                <div class="min-w-0 space-y-2">
                    <flux:text>{{ __('Buyers scan this code to open the order page. Use it in an Instagram Story or on a flyer.') }}</flux:text>
                    <flux:button icon="arrow-down-tray" class="h-11!" :href="route('batches.qr-code', $batch)" :download="$batch->slug.'-qr.png'">{{ __('Download QR code') }}</flux:button>
                </div>
            </div>
        </section>

        <section class="space-y-3">
            <flux:heading size="lg" level="2">{{ __('Status') }}</flux:heading>
            <flux:text>
                {{ __('Down payment: :dp.', ['dp' => $downPayment]) }}
                {{ $batch->payment_window_hours === null
                    ? __('Unpaid orders do not expire.')
                    : trans_choice('{1} Unpaid orders expire after 1 hour.|[2,*] Unpaid orders expire after :count hours.', $batch->payment_window_hours) }}
            </flux:text>
            <flux:text>{{ implode(' ', $delivery) }}</flux:text>

            @if ($status !== $batch->status)
                <flux:text>{{ __('Its closing time has passed, so buyers can no longer order.') }}</flux:text>
            @endif

            @if ($status->nextStatuses() === [])
                <flux:text>{{ __('This batch is :status, so its status can no longer change.', ['status' => strtolower($status->label())]) }}</flux:text>
            @else
                <div class="flex flex-wrap gap-2">
                    @foreach ($status->nextStatuses() as $next)
                        @if ($next === BatchStatus::Cancelled)
                            <flux:modal.trigger name="cancel-batch">
                                <flux:button variant="ghost" icon="x-mark" class="h-11!">{{ __('Cancel batch') }}</flux:button>
                            </flux:modal.trigger>
                        @else
                            <form method="POST" action="{{ route('batches.status', $batch) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="{{ $next->value }}">

                                <flux:button type="submit" :variant="$loop->first ? 'primary' : 'filled'" class="h-11!">{{ $actions[$next->value] }}</flux:button>
                            </form>
                        @endif
                    @endforeach
                </div>

                @if ($status->canMoveTo(BatchStatus::Cancelled))
                    <flux:modal name="cancel-batch" class="max-w-md">
                        <form method="POST" action="{{ route('batches.status', $batch) }}" class="space-y-6">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="{{ BatchStatus::Cancelled->value }}">

                            <div>
                                <flux:heading size="lg">{{ __('Cancel :title?', ['title' => $batch->title]) }}</flux:heading>
                                <flux:subheading>{{ __('Buyers can no longer order, and the batch cannot be reopened. Orders already placed are not changed.') }}</flux:subheading>
                            </div>

                            <div class="flex justify-end space-x-2 rtl:space-x-reverse">
                                <flux:modal.close>
                                    <flux:button variant="filled" class="h-11!">{{ __('Keep batch') }}</flux:button>
                                </flux:modal.close>

                                <flux:button variant="danger" type="submit" class="h-11!">{{ __('Cancel batch') }}</flux:button>
                            </div>
                        </form>
                    </flux:modal>
                @endif
            @endif
        </section>

        <section class="space-y-3">
            <div class="flex items-center justify-between gap-4">
                <flux:heading size="lg" level="2">{{ __('Products') }}</flux:heading>
                <flux:button icon="plus" class="h-11!" :href="route('batches.products.create', $batch)" wire:navigate>{{ __('Add product') }}</flux:button>
            </div>

            @if ($batch->products->isEmpty())
                <flux:callout icon="cube" :heading="__('No products yet')" :text="__('Add at least one product before you open the batch.')" />
            @else
                <div class="card divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($batch->products as $product)
                        @php($canDelete = auth()->user()->can('delete', $product))
                        <div class="flex flex-wrap items-center gap-4 p-4">
                            @if ($product->imageUrl())
                                <img src="{{ $product->imageUrl() }}" alt="" class="size-14 shrink-0 rounded-md border border-zinc-200 object-cover dark:border-zinc-700">
                            @endif

                            <div class="min-w-0 flex-1">
                                <flux:heading>{{ $product->name }}</flux:heading>
                                <flux:text>
                                    {{ rupiah($product->price) }} · {{ $product->quota === null ? __('no quota') : __('quota :quota', ['quota' => $product->quota]) }}
                                </flux:text>
                                @if ($product->variants->isNotEmpty())
                                    <flux:text>
                                        {{ $product->variants->map(fn ($variant) => $variant->extra_price > 0 ? $variant->name.' (+'.rupiah($variant->extra_price).')' : $variant->name)->join(', ') }}
                                    </flux:text>
                                @endif
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <div x-data="{ copied: false }">
                                    <span x-ref="link" class="sr-only" aria-hidden="true">{{ route('batches.public', $batch) }}#product-{{ $product->id }}</span>
                                    <flux:button
                                        icon="link"
                                        class="h-11!"
                                        :aria-label="__('Copy the link to :name', ['name' => $product->name])"
                                        x-on:click="copied = await copyText($refs.link); setTimeout(() => copied = false, 2000)"
                                    >
                                        <span x-show="! copied">{{ __('Copy link') }}</span>
                                        <span x-show="copied" x-cloak>{{ __('Copied') }}</span>
                                    </flux:button>
                                </div>
                                <flux:button icon="pencil-square" class="h-11!" :href="route('products.edit', $product)" wire:navigate>{{ __('Edit') }}</flux:button>

                                @if ($canDelete)
                                    <flux:modal.trigger :name="'delete-product-'.$product->id">
                                        <flux:button variant="ghost" icon="trash" class="h-11!">{{ __('Delete') }}</flux:button>
                                    </flux:modal.trigger>
                                @endif
                            </div>

                            @if ($canDelete)
                                <flux:modal :name="'delete-product-'.$product->id" class="max-w-md">
                                    <form method="POST" action="{{ route('products.destroy', $product) }}" class="space-y-6">
                                        @csrf
                                        @method('DELETE')

                                        <div>
                                            <flux:heading size="lg">{{ __('Delete :name?', ['name' => $product->name]) }}</flux:heading>
                                            <flux:subheading>{{ __('The product and its variants are removed from this batch.') }}</flux:subheading>
                                        </div>

                                        <div class="flex justify-end space-x-2 rtl:space-x-reverse">
                                            <flux:modal.close>
                                                <flux:button variant="filled" class="h-11!">{{ __('Cancel') }}</flux:button>
                                            </flux:modal.close>

                                            <flux:button variant="danger" type="submit" class="h-11!">{{ __('Delete') }}</flux:button>
                                        </div>
                                    </form>
                                </flux:modal>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        @if ($batch->status !== BatchStatus::Draft)
            @php($emails = $batch->ordersToEmail()->count())
            <section class="space-y-3" aria-labelledby="news-heading">
                <flux:heading size="lg" level="2" id="news-heading">{{ __('News for buyers') }}</flux:heading>

                <form method="POST" action="{{ route('batches.updates.store', $batch) }}" class="space-y-3">
                    @csrf
                    <flux:textarea
                        name="message"
                        :label="__('Message')"
                        :description="__('For example that the goods have arrived. It appears on the order page of every buyer in this batch.')"
                        rows="3"
                        maxlength="1000"
                        required
                    >{{ old('message') }}</flux:textarea>

                    <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                        <flux:button type="submit" class="h-11!">{{ __('Post news') }}</flux:button>
                        <flux:text>{{ trans_choice('{0} No buyer gave an email address.|{1} Also emailed to 1 buyer.|[2,*] Also emailed to :count buyers.', $emails) }}</flux:text>
                    </div>
                </form>

                @if ($batch->updates->isNotEmpty())
                    <ul class="card divide-y divide-zinc-200 dark:divide-zinc-700">
                        @foreach ($batch->updates as $update)
                            <li class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2 p-4">
                                <div class="min-w-0 flex-1 basis-56">
                                    <flux:text variant="strong" class="break-words whitespace-pre-line">{{ $update->message }}</flux:text>
                                    <flux:text>{{ datetime_wib($update->created_at) }}</flux:text>
                                </div>
                                <flux:modal.trigger :name="'delete-update-'.$update->id">
                                    <flux:button variant="ghost" icon="trash" class="h-11!">{{ __('Delete') }}</flux:button>
                                </flux:modal.trigger>

                                <flux:modal :name="'delete-update-'.$update->id" class="max-w-md">
                                    <form method="POST" action="{{ route('batches.updates.destroy', [$batch, $update]) }}" class="space-y-6">
                                        @csrf
                                        @method('DELETE')

                                        <div>
                                            <flux:heading size="lg">{{ __('Delete this news?') }}</flux:heading>
                                            <flux:subheading>{{ __('It disappears from the order pages. Emails that were already sent stay with the buyers.') }}</flux:subheading>
                                        </div>

                                        <div class="flex justify-end space-x-2 rtl:space-x-reverse">
                                            <flux:modal.close>
                                                <flux:button variant="filled" class="h-11!">{{ __('Cancel') }}</flux:button>
                                            </flux:modal.close>

                                            <flux:button variant="danger" type="submit" class="h-11!">{{ __('Delete') }}</flux:button>
                                        </div>
                                    </form>
                                </flux:modal>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif
    </div>
</x-layouts::app>
