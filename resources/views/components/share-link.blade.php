@props(['url', 'label', 'text' => null])

<div x-data="{ copied: false }" class="vstack gap-2">
    <input type="text" class="form-control font-monospace" x-ref="link" value="{{ $url }}" aria-label="{{ $label }}" readonly onclick="this.select()">
    <div class="d-flex flex-wrap gap-2">
        <x-copy-button copies="link" />
        @if ($text !== null)
            <a class="btn btn-light" href="{{ 'https://wa.me/?text='.rawurlencode($text.' '.$url) }}" target="_blank" rel="noopener"><i class="bi bi-whatsapp me-1" aria-hidden="true"></i> {{ __('Share on WhatsApp') }}</a>
        @endif
        {{ $slot }}
    </div>
</div>
