{{-- The orange next step, for a link that opens another page. A form uses a plain btn-primary. --}}
<a {{ $attributes->class('btn-next') }}>
    <span class="btn btn-primary">{{ $slot }}</span>
    <span class="btn btn-primary" aria-hidden="true"><i class="bi bi-arrow-right"></i></span>
</a>
