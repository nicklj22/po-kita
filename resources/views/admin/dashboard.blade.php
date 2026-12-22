<x-layouts::app :title="__('Admin')">
    <div class="vstack gap-5">
        <div>
            <h1>{{ __('Admin') }}</h1>
            <p class="text-body-secondary">{{ __('Sellers, batches, and payments on the whole platform.') }}</p>
        </div>

        <section class="vstack gap-3" aria-labelledby="attention-heading">
            <h2 id="attention-heading">{{ __('Needs your attention') }}</h2>

            @if ($openReportCount === 0)
                <x-notice icon="inbox" :heading="__('Nothing waiting')" :text="__('Open reports about sellers and batches show up here.')" />
            @else
                <div class="d-flex flex-wrap align-items-center gap-3 border rounded p-3">
                    <div class="col-12 col-md">
                        <p class="fw-bold">{{ trans_choice('{1} 1 open report|[2,*] :count open reports', $openReportCount) }}</p>
                        <p class="text-body-secondary">{{ __('Check each seller or batch, then mark the report reviewed or acted on.') }}</p>
                    </div>
                    <a href="{{ route('admin.reports.index') }}" class="btn btn-primary">{{ __('Review reports') }}</a>
                </div>
            @endif
        </section>

        <section aria-labelledby="summary-heading">
            <h2 id="summary-heading" class="visually-hidden">{{ __('Platform statistics') }}</h2>

            <dl class="row row-cols-2 row-cols-md-4 g-4">
                @foreach ([__('Sellers') => $sellerCount, __('Active batches') => $activeBatchCount, __('Payments received') => $paymentCount] as $name => $count)
                    <div class="col">
                        <dt class="font-monospace small text-body-secondary">{{ $name }}</dt>
                        <dd class="h1">{{ $count }}</dd>
                    </div>
                @endforeach
                <div class="col-12 col-md">
                    <dt class="font-monospace small text-body-secondary">{{ __('Amount received') }}</dt>
                    <dd class="h1 text-nowrap">{{ rupiah($paymentTotal) }}</dd>
                </div>
            </dl>
            <p class="mt-3">{{ __(':verified verified, :suspended suspended', ['verified' => $verifiedCount, 'suspended' => $suspendedCount]) }}</p>
            <p class="small text-body-secondary mt-2">{{ __('All time. Active batches are open, closed, or fulfilling. Payments count every confirmed transfer and Midtrans payment, including refunded orders.') }}</p>
        </section>
    </div>
</x-layouts::app>
