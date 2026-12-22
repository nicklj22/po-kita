@use('App\Enums\BatchStatus')

<x-layouts::app :title="__('Batches')">
    <div class="col-xl-10">
        <div class="mb-4 d-flex flex-wrap align-items-start justify-content-between gap-3">
            <div>
                <h1>{{ __('Batches') }}</h1>
                <p class="text-body-secondary">{{ __('Each batch is one PO with its own link, deadline, and products.') }}</p>
            </div>

            <a href="{{ route('batches.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>
                {{ __('New batch') }}
            </a>
        </div>

        @if ($batches->isEmpty())
            <x-notice icon="collection" :heading="__('No batches yet')" :text="__('Create a batch, add its products, then open it and share the link with your buyers.')" />
        @else
            <div class="list-group list-group-flush">
                @foreach ($batches as $batch)
                    <a href="{{ route('batches.show', $batch) }}" class="d-flex flex-wrap align-items-center gap-3 list-group-item list-group-item-action">
                        <div class="col">
                            @php($status = $batch->displayStatus())
                            <div class="d-flex align-items-center gap-2">
                                <p class="fw-bold text-truncate">{{ $batch->title }}</p>
                                <x-batch-status :status="$status" />
                            </div>
                            @if ($status === BatchStatus::Open || $status === BatchStatus::Draft)
                                <p class="text-body-secondary">
                                    {{ $batch->closes_at->isFuture()
                                        ? __('Closes :date', ['date' => datetime_wib($batch->closes_at)])
                                        : __('Closing time passed on :date', ['date' => datetime_wib($batch->closes_at)]) }}
                                </p>
                            @endif
                        </div>

                        <p class="text-body-secondary font-monospace">
                            {{ trans_choice(':count product|:count products', $batch->products_count) }} · {{ trans_choice(':count order|:count orders', $batch->orders_count) }}
                        </p>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</x-layouts::app>
