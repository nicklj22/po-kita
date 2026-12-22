@props(['order', 'primary' => false])

<form method="POST" action="{{ route('orders.shipping-fee', $order) }}" class="d-flex flex-wrap align-items-end gap-3">
    @csrf
    @method('PATCH')

    <x-input type="number" name="shipping_fee" min="0" max="10000000" before="Rp" :label="__('Shipping fee')" :value="old('shipping_fee', $order->shipping_fee)" wrapper="col-12 col-md" required />
    <button type="submit" class="btn {{ $primary ? 'btn-primary' : 'btn-light' }}">{{ $primary ? __('Save shipping fee') : __('Save') }}</button>
</form>
