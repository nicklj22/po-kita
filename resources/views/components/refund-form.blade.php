@props(['order'])

<form method="POST" action="{{ route('orders.refund', $order) }}" enctype="multipart/form-data" {{ $attributes->class('space-y-4') }}>
    @csrf
    @method('PATCH')

    <x-file-input
        name="proof"
        accept="image/jpeg,image/png,image/webp,application/pdf"
        :label="__('Proof of the refund')"
        :description="__('A screenshot, photo, or PDF of the transfer, up to 2 MB. The buyer can see it.')"
        required
    />

    {{ $slot }}
</form>
