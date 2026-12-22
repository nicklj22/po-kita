@props(['name' => null, 'label' => null, 'hint' => null, 'id' => null, 'type' => 'text', 'before' => null, 'after' => null, 'wrapper' => ''])

@php
    // Livewire fields have wire:model instead of a name.
    $field = $name ?? ($attributes->wire('model')->value() ?: null);
    $id ??= $field;
    $invalid = $field !== null && $errors->has($field);
    $describedBy = trim($attributes->get('aria-describedby').' '.($hint ? "{$id}-hint " : '').($invalid ? "{$id}-error" : ''));

    $control = $attributes->except('aria-describedby')->class(['form-control', 'is-invalid' => $invalid])->merge(array_filter([
        'id' => $id,
        'name' => $name,
        'type' => $type,
        'aria-invalid' => $invalid ? 'true' : null,
        'aria-describedby' => $describedBy ?: null,
    ]));
@endphp

<x-field :$id :name="$field" :$label :$hint class="{{ $wrapper }}">
    @if ($type === 'password')
        <div class="input-group" x-data="{ shown: false }">
            <input {{ $control }} x-bind:type="shown ? 'text' : 'password'">
            <button type="button" class="btn btn-light rounded-end" x-on:click="shown = ! shown" x-bind:aria-pressed="shown" aria-label="{{ __('Show password') }}">
                <i class="bi" x-bind:class="shown ? 'bi-eye-slash' : 'bi-eye'" aria-hidden="true"></i>
            </button>
        </div>
    @elseif ($before || $after)
        <div class="input-group">
            @if ($before)
                <span class="input-group-text">{{ $before }}</span>
            @endif
            <input {{ $control }}>
            @if ($after)
                <span class="input-group-text">{{ $after }}</span>
            @endif
        </div>
    @else
        <input {{ $control }}>
    @endif
</x-field>
