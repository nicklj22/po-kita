@props(['batch'])

@php
    $links = [
        'batches.show' => __('Details'),
        'batches.orders.index' => __('Orders'),
        'batches.recap' => __('Recap'),
    ];
@endphp

<nav aria-label="{{ __('Batch pages') }}" class="nav nav-pills nav-pills-sheet gap-1">
    @foreach ($links as $route => $label)
        <a href="{{ route($route, $batch) }}" @class(['nav-link', 'active' => request()->routeIs($route)]) @if (request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
