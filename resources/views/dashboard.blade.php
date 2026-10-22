@use('App\Enums\BatchStatus')

@php
    $monthRevenue = $revenueDays->sum('amount');
    $paidDays = $revenueDays->where('amount', '>', 0)->reverse();
@endphp

<x-layouts::app :title="__('Dashboard')">
    <div class="w-full max-w-4xl space-y-10">
        <div>
            <flux:heading size="xl" level="1">{{ $store->name }}</flux:heading>
            <flux:subheading size="lg">{{ __('Dashboard') }}</flux:subheading>
        </div>

        <section class="space-y-3" aria-labelledby="attention-heading">
            <flux:heading size="lg" level="2" id="attention-heading">{{ __('Needs your attention') }}</flux:heading>

            @if ($proofCount === 0 && $newOrderCount === 0)
                <flux:callout icon="inbox" :heading="__('Nothing waiting')" :text="__('New orders from the last 24 hours and transfer proofs to check show up here.')" />
            @else
                <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                    @if ($proofCount > 0)
                        <div class="flex flex-wrap items-center gap-4 p-4">
                            <div class="min-w-0 flex-1 basis-56">
                                <flux:heading>{{ trans_choice('{1} 1 transfer proof to check|[2,*] :count transfer proofs to check', $proofCount) }}</flux:heading>
                                <flux:text>{{ __('Buyers are waiting for you to approve or reject them.') }}</flux:text>
                            </div>
                            <flux:button variant="primary" class="h-11!" :href="route('payments.index')" wire:navigate>{{ __('Check proofs') }}</flux:button>
                        </div>
                    @endif

                    @if ($newOrderCount > 0)
                        <div class="space-y-2 p-4">
                            <flux:heading>{{ trans_choice('{1} 1 new order in the last 24 hours|[2,*] :count new orders in the last 24 hours', $newOrderCount) }}</flux:heading>

                            <ul class="space-y-2">
                                @foreach ($newOrders as $order)
                                    <li class="flex flex-wrap items-baseline gap-x-2">
                                        <flux:link :href="route('orders.show', $order)" wire:navigate class="inline-flex min-h-11 items-center font-medium">{{ $order->code }}</flux:link>
                                        <flux:text variant="strong">{{ $order->customer_name }}</flux:text>
                                        <flux:text>{{ rupiah($order->subtotal) }} · {{ $order->batch->title }} · {{ $order->created_at->format('H:i') }} WIB</flux:text>
                                    </li>
                                @endforeach
                            </ul>

                            @if ($newOrderCount > $newOrders->count())
                                <flux:text>{{ trans_choice('{1} And 1 more. Open a batch to see all its orders.|[2,*] And :count more. Open a batch to see all its orders.', $newOrderCount - $newOrders->count()) }}</flux:text>
                            @endif
                        </div>
                    @endif
                </div>
            @endif
        </section>

        <section aria-labelledby="summary-heading">
            <h2 id="summary-heading" class="sr-only">{{ __('Summary') }}</h2>

            <dl class="grid grid-cols-2 gap-x-6 gap-y-4 sm:grid-cols-4">
                <div>
                    <dt><flux:text>{{ __('Active batches') }}</flux:text></dt>
                    <dd><flux:heading size="xl">{{ $activeBatches->count() }}</flux:heading></dd>
                </div>
                <div>
                    <dt><flux:text>{{ __('Orders') }}</flux:text></dt>
                    <dd><flux:heading size="xl">{{ $orderCount }}</flux:heading></dd>
                </div>
                <div>
                    <dt><flux:text>{{ __('Unpaid orders') }}</flux:text></dt>
                    <dd><flux:heading size="xl">{{ $unpaidCount }}</flux:heading></dd>
                </div>
                <div>
                    <dt><flux:text>{{ __('Revenue') }}</flux:text></dt>
                    <dd><flux:heading size="xl">{{ rupiah($revenue) }}</flux:heading></dd>
                </div>
            </dl>
            <flux:text class="mt-3">{{ __('All time. Orders leave out cancelled and refunded ones; revenue is money received, minus refunded orders.') }}</flux:text>
        </section>

        <section class="space-y-3" aria-labelledby="batches-heading">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <flux:heading size="lg" level="2" id="batches-heading">{{ __('Active batches') }}</flux:heading>
                <flux:button icon="plus" class="h-11!" :href="route('batches.create')" wire:navigate>{{ __('New batch') }}</flux:button>
            </div>

            @if ($activeBatches->isEmpty())
                <flux:callout icon="rectangle-stack" :heading="__('No active batches')" :text="__('Open a batch and share its link to start taking orders.')" />
            @else
                <ul class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                    @foreach ($activeBatches as $batch)
                        <li class="flex flex-wrap items-center gap-x-4 gap-y-2 p-4">
                            @php($status = $batch->displayStatus())
                            <div class="min-w-0 flex-1 basis-56">
                                <div class="flex flex-wrap items-center gap-2">
                                    <flux:link :href="route('batches.show', $batch)" wire:navigate class="inline-flex min-h-11 items-center font-medium">{{ $batch->title }}</flux:link>
                                    <x-batch-status :status="$status" />
                                </div>
                                @if ($status === BatchStatus::Open)
                                    <flux:text>{{ __('Closes :date', ['date' => datetime_wib($batch->closes_at)]) }}</flux:text>
                                @endif
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <flux:button class="h-11!" :href="route('batches.orders.index', $batch)" wire:navigate>
                                    {{ trans_choice('{0} No orders|{1} 1 order|[2,*] :count orders', $batch->active_orders_count) }}
                                </flux:button>
                                @if ($batch->unpaid_orders_count > 0)
                                    <flux:button variant="ghost" class="h-11!" :href="route('batches.orders.index', ['batch' => $batch, 'payment' => 'unpaid'])" wire:navigate>
                                        {{ trans_choice('{1} 1 unpaid|[2,*] :count unpaid', $batch->unpaid_orders_count) }}
                                    </flux:button>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="space-y-3" aria-labelledby="revenue-heading">
            <div>
                <flux:heading size="lg" level="2" id="revenue-heading">{{ __('Revenue per day, last 30 days') }}</flux:heading>
                <flux:text>
                    {{ $monthRevenue > 0
                        ? __(':amount received from :from to :to.', ['amount' => rupiah($monthRevenue), 'from' => $revenueDays->first()['label'], 'to' => $revenueDays->last()['label']])
                        : __('No payments received in the last 30 days.') }}
                </flux:text>
            </div>

            @if ($monthRevenue > 0)
                <div class="h-64 rounded-xl border border-zinc-200 p-3 dark:border-zinc-700">
                    <canvas
                        data-revenue-chart="{{ $revenueDays->toJson() }}"
                        role="img"
                        aria-label="{{ __('Bar chart of revenue per day. The daily amounts are listed below the chart.') }}"
                    ></canvas>
                </div>

                <details class="group">
                    <summary class="inline-flex min-h-11 cursor-pointer items-center text-sm font-medium text-zinc-800 dark:text-white">{{ __('Show the daily amounts') }}</summary>

                    <table class="mt-2 w-full max-w-sm text-sm">
                        <thead>
                            <tr class="border-b border-zinc-200 dark:border-zinc-700">
                                <th scope="col" class="py-2 text-start font-medium text-zinc-800 dark:text-white">{{ __('Day') }}</th>
                                <th scope="col" class="py-2 text-end font-medium text-zinc-800 dark:text-white">{{ __('Received') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                            @foreach ($paidDays as $day)
                                <tr>
                                    <td class="py-2 text-zinc-600 dark:text-zinc-300">{{ $day['long'] }}</td>
                                    <td class="py-2 text-end tabular-nums text-zinc-800 dark:text-white">{{ rupiah($day['amount']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <flux:text class="mt-2">{{ __('Days with no payments are left out.') }}</flux:text>
                </details>
            @endif
        </section>
    </div>
</x-layouts::app>
