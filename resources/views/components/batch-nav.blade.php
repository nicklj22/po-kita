@props(['batch'])

@php
    $links = [
        'batches.show' => __('Details'),
        'batches.orders.index' => __('Orders'),
        'batches.recap' => __('Recap'),
    ];
@endphp

<nav aria-label="{{ __('Batch pages') }}" class="flex gap-6 border-b border-zinc-200 dark:border-zinc-700">
    @foreach ($links as $route => $label)
        @php($current = request()->routeIs($route))

        <a
            href="{{ route($route, $batch) }}"
            wire:navigate
            @if ($current) aria-current="page" @endif
            @class([
                '-mb-px inline-flex h-11 min-w-11 items-center justify-center border-b-2 text-sm font-medium',
                'border-zinc-800 text-zinc-800 dark:border-white dark:text-white' => $current,
                'border-transparent text-zinc-600 hover:text-zinc-800 dark:text-zinc-300 dark:hover:text-white' => ! $current,
            ])
        >{{ $label }}</a>
    @endforeach
</nav>
