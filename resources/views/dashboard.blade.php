@use('App\Enums\BatchStatus')

@php
    $monthRevenue = $revenueDays->sum('amount');
    $paidDays = $revenueDays->where('amount', '>', 0)->reverse();
    $weekDays = $revenueDays->take(-7)->values();
    $weekRevenue = $weekDays->sum('amount');
    $monthSummary = $monthRevenue > 0
        ? __(':amount received from :from to :to.', ['amount' => rupiah($monthRevenue), 'from' => $revenueDays->first()['label'], 'to' => $revenueDays->last()['label']])
        : __('No payments received in the last 30 days.');
    $weekSummary = $weekRevenue > 0
        ? __(':amount received from :from to :to.', ['amount' => rupiah($weekRevenue), 'from' => $weekDays->first()['label'], 'to' => $weekDays->last()['label']])
        : __('No payments received in the last 7 days.');
    $newOrdersHeading = trans_choice('{1} 1 new order in the last 24 hours|[2,*] :count new orders in the last 24 hours', $newOrderCount);
@endphp

<x-layouts::app :title="__('Dashboard')">
    <div class="vstack gap-5">
        <section class="window p-4 p-lg-5" data-bs-theme="dark" aria-labelledby="attention-heading">
            <div class="d-flex flex-wrap align-items-end justify-content-between gap-4">
                <div class="vstack gap-2 flex-grow-0">
                    <p>{{ $store->name }}</p>
                    @if ($proofCount > 0)
                        <h1 id="attention-heading">{{ trans_choice('{1} 1 transfer proof to check|[2,*] :count transfer proofs to check', $proofCount) }}</h1>
                        <p class="text-body-secondary">{{ __('Buyers are waiting for you to approve or reject them.') }}</p>
                    @elseif ($newOrderCount > 0)
                        <h1 id="attention-heading">{{ $newOrdersHeading }}</h1>
                    @else
                        <h1 id="attention-heading">{{ __('Nothing waiting') }}</h1>
                        <p class="text-body-secondary">{{ __('New orders from the last 24 hours and transfer proofs to check show up here.') }}</p>
                    @endif
                </div>

                @if ($proofCount > 0)
                    <x-next-link href="{{ route('payments.index') }}">{{ __('Check proofs') }}</x-next-link>
                @endif
            </div>
        </section>

        <section aria-labelledby="summary-heading">
            <h2 id="summary-heading" class="visually-hidden">{{ __('Summary') }}</h2>

            <dl class="row g-4">
                <div class="col-12 col-md">
                    <dt class="font-monospace small text-body-secondary">{{ __('Revenue') }}</dt>
                    <dd class="h1 text-nowrap">{{ rupiah($revenue) }}</dd>
                </div>
                @foreach ([__('Active batches') => $activeBatches->count(), __('Orders') => $orderCount, __('Unpaid orders') => $unpaidCount] as $name => $count)
                    <div class="col-4 col-md-auto col-xl">
                        <dt class="font-monospace small text-body-secondary">{{ $name }}</dt>
                        <dd class="h1">{{ $count }}</dd>
                    </div>
                @endforeach
            </dl>
            <p class="small text-body-secondary mt-2">{{ __('All time. Orders leave out cancelled and refunded ones; revenue is money received, minus refunded orders.') }}</p>
        </section>

        @if ($newOrderCount > 0)
            <section aria-labelledby="new-orders-heading">
                <h2 id="new-orders-heading" @class(['mb-3', 'visually-hidden' => $proofCount === 0])>{{ $newOrdersHeading }}</h2>

                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr class="font-monospace small">
                                <th scope="col" class="fw-normal">{{ __('Code') }}</th>
                                <th scope="col" class="fw-normal">{{ __('Buyer') }}</th>
                                <th scope="col" class="fw-normal d-none d-md-table-cell">{{ __('Batch') }}</th>
                                <th scope="col" class="fw-normal d-none d-md-table-cell">{{ __('Time') }}</th>
                                <th scope="col" class="fw-normal text-end">{{ __('Total') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($newOrders as $order)
                                <tr>
                                    <td class="py-0"><a href="{{ route('orders.show', $order) }}" class="link-tap font-monospace">{{ $order->code }}</a></td>
                                    <td>{{ $order->customer_name }}</td>
                                    <td class="d-none d-md-table-cell">{{ $order->batch->title }}</td>
                                    <td class="d-none d-md-table-cell font-monospace text-nowrap">{{ $order->created_at->format('H:i') }} WIB</td>
                                    <td class="font-monospace text-nowrap text-end">{{ rupiah($order->total()) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($newOrderCount > $newOrders->count())
                    <p class="text-body-secondary mt-2">{{ trans_choice('{1} And 1 more. Open a batch to see all its orders.|[2,*] And :count more. Open a batch to see all its orders.', $newOrderCount - $newOrders->count()) }}</p>
                @endif
            </section>
        @endif

        <section class="vstack gap-3" aria-labelledby="batches-heading">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                <h2 id="batches-heading">{{ __('Active batches') }}</h2>
                <a href="{{ route('batches.create') }}" class="btn btn-light"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i> {{ __('New batch') }}</a>
            </div>

            @if ($activeBatches->isEmpty())
                <x-notice icon="collection" :heading="__('No active batches')" :text="__('Open a batch and share its link to start taking orders.')" />
            @else
                <ul class="list-group list-group-flush">
                    @foreach ($activeBatches as $batch)
                        @php($status = $batch->displayStatus())
                        <li class="list-group-item d-flex flex-wrap align-items-center gap-2 gap-md-3">
                            <div class="col-12 col-md">
                                <div class="d-flex flex-wrap align-items-center column-gap-2">
                                    <a href="{{ route('batches.show', $batch) }}" class="link-tap">{{ $batch->title }}</a>
                                    <x-batch-status :status="$status" />
                                </div>
                                @if ($status === BatchStatus::Open)
                                    <p class="text-body-secondary">{{ __('Closes :date', ['date' => datetime_wib($batch->closes_at)]) }}</p>
                                @endif
                            </div>

                            @if ($batch->unpaid_orders_count > 0)
                                <a href="{{ route('batches.orders.index', ['batch' => $batch, 'payment' => 'unpaid']) }}" class="btn btn-link px-2">
                                    {{ trans_choice('{1} 1 unpaid|[2,*] :count unpaid', $batch->unpaid_orders_count) }}
                                </a>
                            @endif
                            <a href="{{ route('batches.orders.index', $batch) }}" class="btn btn-light">
                                {{ trans_choice('{0} No orders|{1} 1 order|[2,*] :count orders', $batch->active_orders_count) }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="vstack gap-3" aria-labelledby="revenue-heading" x-data="{ range: '30' }">
            <div class="d-flex flex-wrap align-items-end justify-content-between gap-3">
                <div>
                    <h2 id="revenue-heading" x-text="range === '7' ? @js(__('Revenue per day, last 7 days')) : @js(__('Revenue per day, last 30 days'))">{{ __('Revenue per day, last 30 days') }}</h2>
                    <p class="text-body-secondary" aria-live="polite" x-text="range === '7' ? @js($weekSummary) : @js($monthSummary)">{{ $monthSummary }}</p>
                </div>

                @if ($monthRevenue > 0)
                    <div class="btn-group" role="group" aria-label="{{ __('Chart range') }}">
                        @foreach (['7' => __('7 days'), '30' => __('30 days')] as $days => $name)
                            <input type="radio" class="btn-check" name="revenue-range" id="revenue-range-{{ $days }}" value="{{ $days }}" x-model="range" autocomplete="off" @checked($days === 30)>
                            <label class="btn btn-light px-3" x-bind:class="range === '{{ $days }}' && 'btn-dark'" for="revenue-range-{{ $days }}">{{ $name }}</label>
                        @endforeach
                    </div>
                @endif
            </div>

            @if ($monthRevenue > 0)
                <div x-show="range === '30' || @js($weekRevenue > 0)">
                    <div class="chart">
                        <canvas
                            data-revenue-chart="{{ $revenueDays->toJson() }}"
                            role="img"
                            aria-label="{{ __('Bar chart of revenue per day. The daily amounts are listed below the chart.') }}"
                        ></canvas>
                    </div>

                    <details>
                        <summary class="py-2 lh-lg fw-bold">{{ __('Show the daily amounts') }}</summary>

                        <div class="col-md-6">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th scope="col">{{ __('Day') }}</th>
                                        <th scope="col" class="text-end">{{ __('Received') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($paidDays as $day)
                                        <tr @if ($day['date'] < $weekDays->first()['date']) x-show="range === '30'" @endif>
                                            <td>{{ $day['long'] }}</td>
                                            <td class="font-monospace text-end">{{ rupiah($day['amount']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <p class="text-body-secondary">{{ __('Days with no payments are left out.') }}</p>
                    </details>
                </div>
            @endif
        </section>
    </div>
</x-layouts::app>
