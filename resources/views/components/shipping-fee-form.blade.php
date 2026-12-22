@props(['order', 'primary' => false])

<form method="POST" action="{{ route('orders.shipping-fee', $order) }}" class="flex flex-wrap items-end gap-3">
    @csrf
    @method('PATCH')

    <div class="min-w-0 flex-1 basis-56">
        <flux:input.group name="shipping_fee" :label="__('Shipping fee')">
            <flux:input.group.prefix>Rp</flux:input.group.prefix>
            <flux:input type="number" name="shipping_fee" min="0" max="10000000" :value="old('shipping_fee', $order->shipping_fee)" required />
        </flux:input.group>
    </div>
    <flux:button type="submit" :variant="$primary ? 'primary' : null" class="h-11!">{{ $primary ? __('Save shipping fee') : __('Save') }}</flux:button>
</form>
