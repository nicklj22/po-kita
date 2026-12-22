@use('App\Enums\BatchStatus')
@use('App\Enums\DpType')
@use('Carbon\CarbonInterface')

@php
    $store = $batch->store;
    $description = $batch->status === BatchStatus::Open && $batch->closes_at->isFuture()
        ? __('Pre-order from :store. Orders close :date.', ['store' => $store->name, 'date' => datetime_wib($batch->closes_at)])
        : __('Pre-order from :store.', ['store' => $store->name]);

    $notice = match (true) {
        $batch->status === BatchStatus::Draft, $batch->isAcceptingOrders() => null,
        $store->user->suspended_at !== null => __('This store is not taking orders right now.'),
        $batch->status === BatchStatus::Cancelled => __('This PO was cancelled.'),
        $batch->status === BatchStatus::Open && $batch->opens_at->isFuture() => __('Orders open :date.', ['date' => datetime_wib($batch->opens_at)]),
        default => __('This PO is no longer taking orders.'),
    };

    $downPayment = match ($batch->dp_type) {
        DpType::None => null,
        DpType::Percent => __('Pay a :value% down payment when you order, and the rest when your order is ready.', ['value' => $batch->dp_value]),
        DpType::Fixed => __('Pay a :amount down payment when you order, and the rest when your order is ready.', ['amount' => rupiah($batch->dp_value)]),
    };
@endphp

<x-layouts::public
    :title="$batch->title"
    :description="$description"
    :image="$batch->products->first(fn ($product) => $product->image_path !== null)?->imageUrl() ?? $store->logoUrl()"
>
    <x-slot:hero>
        <div class="vstack gap-3 px-2 px-lg-4 pt-4 pb-3 pb-lg-4">
            <x-store-header :store="$store" />

            <h1 class="display-4 fw-bold text-break">{{ $batch->title }}</h1>

            <div>
                @if ($batch->closes_at->isFuture() && in_array($batch->status, [BatchStatus::Draft, BatchStatus::Open], true))
                    <p>
                        @if ($batch->isAcceptingOrders())
                            @php($left = (int) now()->diffInSeconds($batch->closes_at))
                            @if ($left < 86400)
                                <strong role="timer">{!! __('Closes in :time.', ['time' => '<span class="font-monospace" data-countdown="'.$left.'">'.gmdate('H:i:s', $left).'</span>']) !!}</strong>
                            @else
                                <strong>{{ __('Closes in :time.', ['time' => $batch->closes_at->diffForHumans(['syntax' => CarbonInterface::DIFF_ABSOLUTE, 'skip' => ['month', 'week']])]) }}</strong>
                            @endif
                        @endif
                        {{ __('Orders close :date.', ['date' => datetime_wib($batch->closes_at)]) }}
                    </p>
                @endif
                @if ($downPayment)
                    <p class="text-body-secondary">{{ $downPayment }}</p>
                @endif
            </div>
        </div>
    </x-slot:hero>

    <div class="vstack gap-3">
        @if ($batch->status === BatchStatus::Draft)
            <x-notice color="warning" icon="eye" :heading="__('Preview')" :text="__('This batch is a draft. Only you can see this page until you open it.')" />
        @elseif ($notice)
            <x-notice color="warning" icon="clock" :heading="$notice" />
        @endif

        <livewire:batch-cart :batch="$batch" />
    </div>

    <div class="modal fade" id="photo" tabindex="-1" aria-labelledby="photo-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header border-0">
                    <h2 id="photo-title" class="modal-title"></h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                </div>
                <div class="modal-body pt-0"><img alt="" class="w-100 rounded-4 ratio-1x1 object-fit-cover"></div>
            </div>
        </div>
    </div>
</x-layouts::public>
