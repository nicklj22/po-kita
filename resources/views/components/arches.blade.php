{{-- The bag handle of the logo, as three shop windows. Decoration, so screen readers skip the pictures. --}}
<div {{ $attributes->class('arch-row') }}>
    <div class="arch"><img src="{{ asset('images/shoes.jpg') }}" alt=""></div>
    <div class="arch"><img src="{{ asset('images/chocolate.jpg') }}" alt=""></div>
    <div class="arch d-flex align-items-end justify-content-center text-center fw-bold p-2 pb-4">{{ __('T-shirts and tote bags') }}</div>
</div>
