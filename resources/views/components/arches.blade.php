@props(['products' => []])

{{-- The bag handle of the logo, as three shop windows. On the home page, tapping one puts that product in the example cart. --}}
@php($pictures = ['shoes', 'chocolate', 'tote-bag'])

<div {{ $attributes->class('arch-row') }} @if ($products) x-data @endif>
    @foreach ($pictures as $i => $picture)
        @if ($products)
            <button type="button" class="arch arch-button" x-on:click="$store.demo.add({{ $i }}); $store.demo.show('demo-buyer')">
                <img src="{{ asset("images/{$picture}.jpg") }}" alt="" width="600" height="600" @if ($i === 1) fetchpriority="high" @endif>
                <span class="arch-label"><i class="bi bi-plus-lg" aria-hidden="true"></i> {{ $products[$i]['name'] }}<span class="visually-hidden">, {{ __('add to the example cart') }}</span></span>
            </button>
        @else
            <div class="arch"><img src="{{ asset("images/{$picture}.jpg") }}" alt="" width="600" height="600"></div>
        @endif
    @endforeach
</div>
