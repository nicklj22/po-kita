@props(['color' => 'light'])

<span {{ $attributes->class("badge bg-{$color}-subtle text-{$color}-emphasis") }}>{{ $slot }}</span>
