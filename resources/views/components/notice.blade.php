@props(['icon', 'heading', 'text' => null, 'color' => $icon === 'check-circle' ? 'success' : 'light'])

<div {{ $attributes->class("alert alert-{$color} d-flex gap-3 mb-0") }} role="{{ $color === 'danger' ? 'alert' : 'status' }}">
    <i class="bi bi-{{ $icon }}" aria-hidden="true"></i>
    <div>
        <p class="fw-bold">{{ $heading }}</p>
        @if ($text)
            <p>{{ $text }}</p>
        @endif
        {{ $slot }}
    </div>
</div>
