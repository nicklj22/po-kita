<x-layouts::app :title="__('Admin')">
    <div class="w-full max-w-4xl space-y-10">
        <div>
            <flux:heading size="xl" level="1">{{ __('Admin') }}</flux:heading>
            <flux:subheading size="lg">{{ __('Sellers, batches, and payments on the whole platform.') }}</flux:subheading>
        </div>

        <section class="space-y-3" aria-labelledby="attention-heading">
            <flux:heading size="lg" level="2" id="attention-heading">{{ __('Needs your attention') }}</flux:heading>

            @if ($openReportCount === 0)
                <flux:callout icon="inbox" :heading="__('Nothing waiting')" :text="__('Open reports about sellers and batches show up here.')" />
            @else
                <div class="flex flex-wrap items-center gap-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    <div class="min-w-0 flex-1 basis-56">
                        <flux:heading>{{ trans_choice('{1} 1 open report|[2,*] :count open reports', $openReportCount) }}</flux:heading>
                        <flux:text>{{ __('Check each seller or batch, then mark the report reviewed or acted on.') }}</flux:text>
                    </div>
                    <flux:button variant="primary" class="h-11!" :href="route('admin.reports.index')" wire:navigate>{{ __('Review reports') }}</flux:button>
                </div>
            @endif
        </section>

        <section aria-labelledby="summary-heading">
            <h2 id="summary-heading" class="sr-only">{{ __('Platform statistics') }}</h2>

            <dl class="grid grid-cols-2 gap-x-6 gap-y-4 sm:grid-cols-4">
                <div>
                    <dt><flux:text>{{ __('Sellers') }}</flux:text></dt>
                    <dd>
                        <flux:heading size="xl">{{ $sellerCount }}</flux:heading>
                        <flux:text>{{ __(':verified verified, :suspended suspended', ['verified' => $verifiedCount, 'suspended' => $suspendedCount]) }}</flux:text>
                    </dd>
                </div>
                <div>
                    <dt><flux:text>{{ __('Active batches') }}</flux:text></dt>
                    <dd><flux:heading size="xl">{{ $activeBatchCount }}</flux:heading></dd>
                </div>
                <div>
                    <dt><flux:text>{{ __('Payments received') }}</flux:text></dt>
                    <dd><flux:heading size="xl">{{ $paymentCount }}</flux:heading></dd>
                </div>
                <div>
                    <dt><flux:text>{{ __('Amount received') }}</flux:text></dt>
                    <dd><flux:heading size="xl">{{ rupiah($paymentTotal) }}</flux:heading></dd>
                </div>
            </dl>
            <flux:text class="mt-3">{{ __('All time. Active batches are open, closed, or fulfilling. Payments count every confirmed transfer and Midtrans payment, including refunded orders.') }}</flux:text>
        </section>
    </div>
</x-layouts::app>
