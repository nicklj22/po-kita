@php
    $type = old('type', $paymentMethod?->type->value ?? \App\Enums\PaymentMethodType::Bank->value);
@endphp

<form
    method="POST"
    action="{{ $paymentMethod ? route('payment-methods.update', $paymentMethod) : route('payment-methods.store') }}"
    enctype="multipart/form-data"
    class="space-y-6"
    x-data="{ type: @js($type) }"
>
    @csrf
    @if ($paymentMethod)
        @method('PUT')
    @endif

    <flux:select name="type" :label="__('Type')" x-model="type">
        @foreach (\App\Enums\PaymentMethodType::cases() as $option)
            <flux:select.option :value="$option->value" :selected="$option->value === $type">{{ $option->label() }}</flux:select.option>
        @endforeach
    </flux:select>

    <flux:input
        name="provider"
        :label="__('Provider')"
        :description="__('The bank, e-wallet, or QRIS issuer, such as BCA or GoPay.')"
        :value="old('provider', $paymentMethod?->provider)"
        required
    />

    <flux:input name="account_name" :label="__('Account holder name')" :value="old('account_name', $paymentMethod?->account_name)" required />

    <div x-show="type !== 'qris'">
        <flux:input
            name="account_number"
            :label="__('Account number')"
            :description="__('For an e-wallet, the phone number linked to it.')"
            :value="old('account_number', $paymentMethod?->account_number)"
        />
    </div>

    <div x-show="type === 'qris'" class="flex items-end gap-4">
        @if ($paymentMethod?->qrisImageUrl())
            <img src="{{ $paymentMethod->qrisImageUrl() }}" alt="{{ __('Current QRIS code') }}" class="size-16 shrink-0 rounded-md border border-zinc-200 object-cover dark:border-zinc-700">
        @endif

        <x-file-input name="qris_image" accept="image/jpeg,image/png,image/webp" :label="__('QRIS image')" :description="__('JPG, PNG, or WebP, up to 2 MB.')" />
    </div>

    <div class="flex gap-2">
        <flux:button variant="primary" type="submit" class="h-11!" data-test="save-payment-method-button">{{ __('Save') }}</flux:button>
        <flux:button variant="ghost" class="h-11!" :href="route('payment-methods.index')" wire:navigate>{{ __('Cancel') }}</flux:button>
    </div>
</form>
