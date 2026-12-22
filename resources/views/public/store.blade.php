<x-layouts::public
    :title="$store->name"
    :description="__('Pre-orders from :store.', ['store' => $store->name])"
    :image="$store->logoUrl()"
>
    <x-slot:hero>
        <div class="d-flex align-items-center gap-3 px-2 px-lg-4 py-4">
            <x-store-avatar :store="$store" class="avatar-lg" />

            <div class="vstack gap-2 align-items-start">
                <h1 class="display-5 fw-bold text-break">{{ $store->name }}</h1>
                @if ($store->showsVerifiedBadge())
                    <x-status color="success"><i class="bi bi-patch-check-fill" aria-hidden="true"></i> {{ __('Verified') }}</x-status>
                @endif
            </div>
        </div>
    </x-slot:hero>

    @if ($store->user->suspended_at !== null)
        <x-notice color="warning" icon="clock" :heading="__('This store is not taking orders right now.')" />
    @else
        <section class="card" aria-labelledby="batches-heading">
            <div class="card-body p-4 p-lg-5 vstack gap-3">
                <h2 id="batches-heading">{{ __('Open POs') }}</h2>

                @if ($batches->isEmpty())
                    <x-notice icon="calendar" :heading="__('No open POs right now')" :text="__('Check back later for this store\'s next PO.')" />
                @else
                    <div class="list-group list-group-flush">
                        @foreach ($batches as $batch)
                            <a href="{{ route('batches.public', $batch) }}" class="list-group-item list-group-item-action d-flex align-items-center justify-content-between gap-3">
                                <span>
                                    <strong class="d-block">{{ $batch->title }}</strong>
                                    <span class="text-body-secondary">
                                        {{ $batch->opens_at->isFuture()
                                            ? __('Orders open :date', ['date' => datetime_wib($batch->opens_at)])
                                            : __('Orders close :date', ['date' => datetime_wib($batch->closes_at)]) }}
                                    </span>
                                </span>
                                <i class="bi bi-arrow-right fs-5" aria-hidden="true"></i>
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>
    @endif

    <p class="px-4 pt-3">
        {{ __('Something wrong with this store?') }}
        <a href="{{ route('stores.report', $store) }}" class="link-tap">{{ __('Report it') }}</a>
    </p>
</x-layouts::public>
