@props(['product', 'variant' => null, 'quantity', 'canAdd'])

@php
    $name = $variant === null ? $product->name : $product->name.' ('.$variant->name.')';
    $arguments = $product->id.', '.($variant->id ?? 0);
@endphp

{{-- Flux blocks a button while its request loads, which would lose a quick second tap. Livewire handles the taps in turn. --}}
<div class="flex shrink-0 items-center gap-1" role="group" aria-label="{{ __('Quantity of :name', ['name' => $name]) }}">
    <flux:button
        square
        variant="outline"
        icon="minus"
        class="size-11!"
        wire:click="remove({{ $arguments }})"
        :disabled="$quantity === 0"
        :aria-label="__('Remove one :name', ['name' => $name])"
        :loading="false"
    />
    <span class="w-8 text-center font-medium tabular-nums text-zinc-800 dark:text-white" aria-live="polite">{{ $quantity }}</span>
    <flux:button
        square
        :variant="$canAdd && $quantity === 0 ? 'primary' : 'outline'"
        icon="plus"
        class="size-11!"
        wire:click="add({{ $arguments }})"
        :disabled="! $canAdd"
        :aria-label="__('Add one :name', ['name' => $name])"
        :loading="false"
    />
</div>
