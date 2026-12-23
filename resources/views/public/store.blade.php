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

        <section class="card mt-3" aria-labelledby="reviews-heading">
            <div class="card-body p-4 p-lg-5 row g-4">
                <div class="col-lg-4 vstack gap-2">
                    <h2 id="reviews-heading">{{ __('Reviews') }}</h2>

                    @if ($reviews->total() > 0)
                        <p class="d-flex align-items-baseline gap-2">
                            <span class="h1 mb-0"><i class="bi bi-star-fill fs-3" aria-hidden="true"></i> {{ number_format($averageRating, 1, app()->getLocale() === 'id' ? ',' : '.') }}</span>
                            {{ trans_choice('{1} of 5, from 1 review|[2,*] of 5, from :count reviews', $reviews->total()) }}
                        </p>
                    @endif
                    <p class="text-body-secondary">{{ __('Only buyers with a completed order can write a review.') }}</p>
                </div>

                <div class="col-lg-8 vstack gap-3">
                    @if ($reviews->total() === 0)
                        <x-notice icon="star" :heading="__('No reviews yet')" :text="__('The first one shows up here once a buyer rates a completed order.')" />
                    @else
                        <ul class="list-group list-group-flush">
                            @foreach ($reviews as $review)
                                <li class="list-group-item">
                                    <x-review :review="$review" />
                                </li>
                            @endforeach
                        </ul>
                        <x-pager :paginator="$reviews" />
                    @endif
                </div>
            </div>
        </section>
    @endif

    <p class="px-4 pt-3">
        {{ __('Something wrong with this store?') }}
        <a href="{{ route('stores.report', $store) }}" class="link-tap">{{ __('Report it') }}</a>
    </p>
</x-layouts::public>
