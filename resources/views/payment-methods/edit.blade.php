<x-layouts::app :title="__('Edit payment account')">
    <div class="w-full max-w-lg">
        <flux:heading size="xl" level="1">{{ __('Edit payment account') }}</flux:heading>
        <flux:subheading size="lg" class="mb-6">{{ $paymentMethod->provider }}</flux:subheading>

        @include('payment-methods.form')
    </div>
</x-layouts::app>
