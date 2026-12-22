@props(['product', 'variant' => null, 'quantity', 'canAdd'])

@php
    $name = $variant === null ? $product->name : $product->name.' ('.$variant->name.')';
    $arguments = $product->id.', '.($variant->id ?? 0);
@endphp

{{-- The buttons are not blocked while a request loads, which would lose a quick second tap. Livewire handles the taps in turn. --}}
<div class="d-flex align-items-center justify-content-between" role="group" aria-label="{{ __('Quantity of :name', ['name' => $name]) }}">
    <button type="button" class="btn btn-light btn-round" wire:click="remove({{ $arguments }})" @disabled($quantity === 0) aria-label="{{ __('Remove one :name', ['name' => $name]) }}">
        <i class="bi bi-dash-lg" aria-hidden="true"></i>
    </button>
    <span class="fw-bold" data-bump aria-live="polite">{{ $quantity }}</span>
    <button type="button" class="btn btn-dark btn-round" wire:click="add({{ $arguments }})" @disabled(! $canAdd) aria-label="{{ __('Add one :name', ['name' => $name]) }}">
        <i class="bi bi-plus-lg" aria-hidden="true"></i>
    </button>
</div>
