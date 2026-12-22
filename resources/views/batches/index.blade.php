@use('App\Enums\BatchStatus')

@php
    $statusCounts = $batches->countBy(fn ($batch) => $batch->displayStatus()->value);
@endphp

<x-layouts::app :title="__('Batches')">
    <div class="col-xl-10" x-data="{ status: 'all' }">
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
            @if ($statusCounts->count() > 1)
                <div class="nav nav-pills nav-pills-sheet gap-1 mb-3" role="group" aria-label="{{ __('Filter by status') }}">
                    <button type="button" class="nav-link active" x-bind:class="{ active: status === 'all' }" aria-pressed="true" x-bind:aria-pressed="(status === 'all').toString()" x-on:click="status = 'all'">
                        {{ __('All') }} <span class="font-monospace ms-2">{{ $batches->count() }}</span>
                    </button>
                    @foreach (BatchStatus::cases() as $case)
                        @if ($statusCounts->has($case->value))
                            <button type="button" class="nav-link" x-bind:class="{ active: status === '{{ $case->value }}' }" aria-pressed="false" x-bind:aria-pressed="(status === '{{ $case->value }}').toString()" x-on:click="status = '{{ $case->value }}'">
                                {{ $case->label() }} <span class="font-monospace ms-2">{{ $statusCounts[$case->value] }}</span>
                            </button>
                        @endif
                    @endforeach
                </div>
            @endif

            <div class="list-group list-group-flush">
                @foreach ($batches as $batch)
                    @php($status = $batch->displayStatus())
                    {{-- A class, not x-show: d-flex is !important, and a wrapper would break the list borders. --}}
                    <a href="{{ route('batches.show', $batch) }}" class="d-flex flex-wrap align-items-center gap-3 list-group-item list-group-item-action" x-bind:class="{ 'd-none': ! ['all', '{{ $status->value }}'].includes(status) }">
                        <div class="col">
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
