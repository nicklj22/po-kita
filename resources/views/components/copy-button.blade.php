@props(['copies', 'label' => __('Copy link')])

{{-- Copies the element with this x-ref, and says so for two seconds. Needs x-data="{ copied: false }" around both. --}}
<button type="button" {{ $attributes->class('btn btn-light') }} x-on:click="copied = await copyText($refs.{{ $copies }}); setTimeout(() => copied = false, 2000)">
    <i class="bi bi-copy me-1" aria-hidden="true"></i>
    <span x-show="! copied">{{ $label }}</span>
    <span x-show="copied" x-cloak>{{ __('Copied') }}</span>
</button>
