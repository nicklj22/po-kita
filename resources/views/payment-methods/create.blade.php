<x-layouts::app :title="__('Add payment account')">
    <div class="w-full max-w-lg">
        <flux:heading size="xl" level="1">{{ __('Add payment account') }}</flux:heading>
        <flux:subheading size="lg" class="mb-6">{{ __('Buyers who pay by transfer send their money here.') }}</flux:subheading>

        @include('payment-methods.form', ['paymentMethod' => null])
    </div>
</x-layouts::app>
