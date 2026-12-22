@php
    $type = old('type', $paymentMethod?->type->value ?? \App\Enums\PaymentMethodType::Bank->value);
@endphp

<form
    method="POST"
    action="{{ $paymentMethod ? route('payment-methods.update', $paymentMethod) : route('payment-methods.store') }}"
    enctype="multipart/form-data"
    class="vstack gap-4"
    x-data="{ type: @js($type) }"
>
    @csrf
    @if ($paymentMethod)
        @method('PUT')
    @endif

    <x-select name="type" :label="__('Type')" x-model="type">
        @foreach (\App\Enums\PaymentMethodType::cases() as $option)
            <option value="{{ $option->value }}" @selected($option->value === $type)>{{ $option->label() }}</option>
        @endforeach
    </x-select>

    <x-input
        name="provider"
        :label="__('Provider')"
        :hint="__('The bank, e-wallet, or QRIS issuer, such as BCA or GoPay.')"
        :value="old('provider', $paymentMethod?->provider)"
        required
    />

    <x-input name="account_name" :label="__('Account holder name')" :value="old('account_name', $paymentMethod?->account_name)" required />

    <div x-show="type !== 'qris'">
        <x-input
            name="account_number"
            :label="__('Account number')"
            :hint="__('For an e-wallet, the phone number linked to it.')"
            :value="old('account_number', $paymentMethod?->account_number)"
        />
    </div>

    <div x-show="type === 'qris'">
        <div class="d-flex align-items-end gap-3">
            @if ($paymentMethod?->qrisImageUrl())
                <img src="{{ $paymentMethod->qrisImageUrl() }}" alt="{{ __('Current QRIS code') }}" class="thumb">
            @endif

            <x-file-input name="qris_image" accept="image/jpeg,image/png,image/webp" :label="__('QRIS image')" :hint="__('JPG, PNG, or WebP, up to 2 MB.')" />
        </div>
    </div>

    <div class="d-flex gap-2">
        <button type="submit" class="btn btn-primary" data-test="save-payment-method-button">{{ __('Save') }}</button>
        <a href="{{ route('payment-methods.index') }}" class="btn btn-link">{{ __('Cancel') }}</a>
    </div>
</form>
