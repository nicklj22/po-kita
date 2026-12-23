<x-layouts::app :title="__('Reviews')">
    <div class="col-xl-10 vstack gap-5">
        <div>
            <h1>{{ __('Reviews') }}</h1>
            <p class="text-body-secondary">{{ __('What buyers of completed orders wrote on the store pages. Remove a review only if it is abusive, not because it is negative.') }}</p>
        </div>

        @if (session('status'))
            <x-notice icon="check-circle" :heading="session('status')" />
        @endif

        @if ($reviews->isEmpty())
            <x-notice icon="star" :heading="__('No reviews yet')" :text="__('Reviews show up here once buyers rate a completed order.')" />
        @else
            <ul class="list-group list-group-flush">
                @foreach ($reviews as $review)
                    <li class="d-flex flex-wrap align-items-center gap-3 list-group-item">
                        <div class="col-12 col-md">
                            <a href="{{ route('stores.public', $review->order->batch->store) }}" class="link-tap">{{ $review->order->batch->store->name }}</a>
                            <x-review :review="$review" />
                        </div>

                        <button type="button" class="btn btn-light" data-bs-toggle="modal" data-bs-target="#remove-review-{{ $review->id }}">{{ __('Remove') }}</button>

                        <x-modal
                            id="remove-review-{{ $review->id }}"
                            :title="__('Remove this review?')"
                            :action="route('admin.reviews.destroy', $review)"
                            method="DELETE"
                            :cancel="__('Keep review')"
                            :submit="__('Remove review')"
                            color="danger"
                        >
                            <x-review :review="$review" />
                            <p>{{ __('It disappears from the store page and no longer counts in the average. This cannot be undone, but the buyer can write a new review.') }}</p>
                        </x-modal>
                    </li>
                @endforeach
            </ul>

            <x-pager :paginator="$reviews" />
        @endif
    </div>
</x-layouts::app>
