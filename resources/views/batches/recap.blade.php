<x-layouts::app :title="__('Recap · :title', ['title' => $batch->title])">
    <div class="w-full max-w-3xl space-y-6">
        <div class="space-y-4">
            <div class="flex flex-wrap items-center gap-2">
                <flux:heading size="xl" level="1">{{ $batch->title }}</flux:heading>
                <x-batch-status :status="$batch->displayStatus()" />
            </div>

            <x-batch-nav :batch="$batch" />
        </div>

        <div class="flex flex-wrap items-start gap-4">
            <flux:text class="min-w-0 flex-1 basis-64">
                {{ trans_choice('{0} No order has paid its down payment or the full amount yet.|{1} What to buy or make for the 1 order that has paid its down payment or the full amount.|[2,*] What to buy or make for the :count orders that have paid their down payment or the full amount.', $committedCount) }}
                @if ($waitingCount > 0)
                    {{ trans_choice('{1} 1 order waiting for payment is not counted yet.|[2,*] :count orders waiting for payment are not counted yet.', $waitingCount) }}
                @endif
            </flux:text>

            @if ($recap->isNotEmpty())
                <div class="flex flex-wrap gap-2">
                    <flux:button icon="arrow-down-tray" class="h-11!" :href="route('batches.export', ['batch' => $batch, 'report' => 'recap', 'format' => 'xlsx'])">{{ __('Excel') }}</flux:button>
                    <flux:button icon="arrow-down-tray" class="h-11!" :href="route('batches.export', ['batch' => $batch, 'report' => 'recap', 'format' => 'pdf'])">{{ __('PDF') }}</flux:button>
                </div>
            @endif
        </div>

        @if ($recap->isEmpty())
            <flux:callout icon="clipboard-document-list" :heading="__('Nothing to recap yet')" :text="__('Items count here once their order has the down payment or the full amount received.')" />
        @else
            <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @foreach ($recap as $product)
                    <section class="space-y-2 p-4" aria-labelledby="recap-product-{{ $product['product']->id }}">
                        <div class="flex items-baseline justify-between gap-4">
                            <flux:heading level="2" id="recap-product-{{ $product['product']->id }}">{{ $product['product']->name }}</flux:heading>
                            <flux:heading class="shrink-0 tabular-nums">{{ trans_choice('{1} 1 pc|[2,*] :count pcs', $product['qty']) }}</flux:heading>
                        </div>

                        <dl class="space-y-1">
                            @foreach ($product['lines'] as $line)
                                <div class="flex items-baseline justify-between gap-4">
                                    <dt class="min-w-0"><flux:text>{{ $line['name'] }}</flux:text></dt>
                                    <dd class="shrink-0 text-end tabular-nums">
                                        <flux:text variant="strong">{{ $line['qty'] }}</flux:text>
                                        <flux:text class="text-xs">{{ rupiah($line['total']) }}</flux:text>
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                    </section>
                @endforeach

                <div class="flex items-baseline justify-between gap-4 p-4">
                    <flux:heading>{{ __('Total') }}</flux:heading>
                    <div class="text-end tabular-nums">
                        <flux:heading>{{ trans_choice('{1} 1 pc|[2,*] :count pcs', $recap->sum('qty')) }}</flux:heading>
                        <flux:text>{{ rupiah($recap->sum('total')) }}</flux:text>
                    </div>
                </div>
            </div>
        @endif
    </div>
</x-layouts::app>
