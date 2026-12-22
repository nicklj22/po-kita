{{-- An invented order that shows what a buyer gets. --}}
@php
    $items = [['Kit Kat Matcha', 2, 45000], ['Tokyo Banana', 1, 165000]];
    $total = collect($items)->sum(fn (array $item) => $item[1] * $item[2]);
@endphp

<figure {{ $attributes->class('nota-shadow print-in rotate-2') }}>
    <div class="nota px-5 text-zinc-800 dark:bg-white!">
        <div class="flex items-start justify-between gap-3 pt-3">
            <div>
                <p class="text-xs font-semibold text-zinc-500">{{ __('Order code') }}</p>
                <p class="text-2xl font-extrabold tracking-wider">K7Q3MX</p>
            </div>
            <span class="rounded-md bg-brand px-2 py-1 text-xs font-bold text-zinc-800">{{ __('Down payment paid') }}</span>
        </div>

        <ul class="mt-4 space-y-2 border-y border-dashed border-zinc-300 py-4 text-sm">
            @foreach ($items as [$name, $quantity, $price])
                <li class="flex justify-between gap-4">
                    <span>{{ $quantity }} × {{ $name }}</span>
                    <span class="font-semibold tabular-nums">{{ rupiah($quantity * $price) }}</span>
                </li>
            @endforeach
        </ul>

        <dl class="space-y-2 py-4 text-sm">
            <div class="flex justify-between gap-4 text-base font-bold">
                <dt>{{ __('Total') }}</dt>
                <dd class="whitespace-nowrap tabular-nums">{{ rupiah($total) }}</dd>
            </div>
            <div class="flex justify-between gap-4 text-zinc-600">
                <dt>{{ __('Down payment, paid now') }}</dt>
                <dd class="whitespace-nowrap tabular-nums">{{ rupiah(intdiv($total, 2)) }}</dd>
            </div>
            <div class="flex justify-between gap-4 text-zinc-600">
                <dt>{{ __('Rest, paid when your order is ready') }}</dt>
                <dd class="whitespace-nowrap tabular-nums">{{ rupiah($total - intdiv($total, 2)) }}</dd>
            </div>
        </dl>
    </div>
    <figcaption class="sr-only">{{ __('Example of an order page') }}</figcaption>
</figure>
