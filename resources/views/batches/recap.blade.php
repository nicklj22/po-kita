<x-layouts::app :title="__('Recap · :title', ['title' => $batch->title])">
    <div class="col-xl-10 vstack gap-4">
        <div class="vstack gap-3">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <h1>{{ $batch->title }}</h1>
                <x-batch-status :status="$batch->displayStatus()" />
            </div>

            <x-batch-nav :batch="$batch" />
        </div>

        <div class="d-flex flex-wrap align-items-start gap-3">
            <p class="text-body-secondary col-12 col-md">
                {{ trans_choice('{0} No order has paid its down payment or the full amount yet.|{1} What to buy or make for the 1 order that has paid its down payment or the full amount.|[2,*] What to buy or make for the :count orders that have paid their down payment or the full amount.', $committedCount) }}
                @if ($waitingCount > 0)
                    {{ trans_choice('{1} 1 order waiting for payment is not counted yet.|[2,*] :count orders waiting for payment are not counted yet.', $waitingCount) }}
                @endif
            </p>

            @if ($recap->isNotEmpty())
                <div class="d-flex flex-wrap gap-2">
                    <a href="{{ route('batches.export', ['batch' => $batch, 'report' => 'recap', 'format' => 'xlsx']) }}" class="btn btn-light"><i class="bi bi-download me-1" aria-hidden="true"></i> {{ __('Excel') }}</a>
                    <a href="{{ route('batches.export', ['batch' => $batch, 'report' => 'recap', 'format' => 'pdf']) }}" class="btn btn-light"><i class="bi bi-download me-1" aria-hidden="true"></i> {{ __('PDF') }}</a>
                </div>
            @endif
        </div>

        @if ($recap->isEmpty())
            <x-notice icon="clipboard-check" :heading="__('Nothing to recap yet')" :text="__('Items count here once their order has the down payment or the full amount received.')" />
        @else
            <div class="list-group list-group-flush">
                @foreach ($recap as $product)
                    <section class="vstack gap-2 list-group-item" aria-labelledby="recap-product-{{ $product['product']->id }}">
                        <div class="d-flex align-items-baseline justify-content-between gap-3">
                            <h2 id="recap-product-{{ $product['product']->id }}">{{ $product['product']->name }}</h2>
                            <p class="fw-bold flex-shrink-0 font-monospace">{{ trans_choice('{1} 1 pc|[2,*] :count pcs', $product['qty']) }}</p>
                        </div>

                        <dl class="vstack gap-1">
                            @foreach ($product['lines'] as $line)
                                <div class="d-flex align-items-baseline justify-content-between gap-3">
                                    <dt class="text-body-secondary">{{ $line['name'] }}</dt>
                                    <dd class="flex-shrink-0 text-end font-monospace">
                                        <p>{{ $line['qty'] }}</p>
                                        <p class="text-body-secondary small">{{ rupiah($line['total']) }}</p>
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                    </section>
                @endforeach

                <div class="d-flex align-items-baseline justify-content-between gap-3 list-group-item">
                    <p class="fw-bold">{{ __('Total') }}</p>
                    <div class="text-end font-monospace">
                        <p class="fw-bold">{{ trans_choice('{1} 1 pc|[2,*] :count pcs', $recap->sum('qty')) }}</p>
                        <p class="text-body-secondary">{{ rupiah($recap->sum('total')) }}</p>
                    </div>
                </div>
            </div>
        @endif
    </div>
</x-layouts::app>
