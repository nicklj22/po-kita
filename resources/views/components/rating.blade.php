@props(['rating'])

{{-- The number is always written out, so nobody has to count stars. --}}
<span {{ $attributes->class('d-inline-flex align-items-center gap-2') }}>
    <span class="text-nowrap" aria-hidden="true">
        @for ($star = 1; $star <= 5; $star++)
            <i class="bi bi-star{{ $star <= $rating ? '-fill' : '' }}"></i>
        @endfor
    </span>
    {{ __(':rating of 5', ['rating' => $rating]) }}
</span>
