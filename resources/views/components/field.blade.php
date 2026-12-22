@props(['id', 'name' => null, 'label' => null, 'hint' => null])

{{-- What every form field shares: its label, a hint, and the validation message from Laravel. --}}
<div {{ $attributes }}>
    @if ($label)
        <label for="{{ $id }}" class="form-label">{{ $label }}</label>
    @endif
    @if ($hint)
        <div id="{{ $id }}-hint" class="form-text mt-0 mb-2">{{ $hint }}</div>
    @endif

    {{ $slot }}

    @if ($name)
        @error($name)
            <div id="{{ $id }}-error" class="invalid-feedback d-block">{{ $message }}</div>
        @enderror
    @endif
</div>
