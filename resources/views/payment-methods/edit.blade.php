<x-layouts::app :title="__('Edit payment account')">
    <div class="col-lg-8 col-xl-6">
        <h1>{{ __('Edit payment account') }}</h1>
        <p class="text-body-secondary mb-4">{{ $paymentMethod->provider }}</p>

        @include('payment-methods.form')
    </div>
</x-layouts::app>
