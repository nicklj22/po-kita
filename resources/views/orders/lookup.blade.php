<x-layouts::public
    :title="__('Find your order')"
    :description="__('Get back to your order with its code and your WhatsApp number.')"
    :indexable="false"
>
    <div class="space-y-6">
        <div class="space-y-1">
            <flux:heading size="xl" level="1">{{ __('Find your order') }}</flux:heading>
            <flux:text>{{ __('Lost your order link? Your order code and WhatsApp number open the page again.') }}</flux:text>
        </div>

        <div class="nota-shadow">
            <form method="POST" action="{{ route('orders.lookup') }}" class="nota">
                @csrf

                <div class="space-y-6 px-5 py-4">
                    <flux:input
                        name="code"
                        :label="__('Order code')"
                        :description="__('Six letters and numbers, on your order page and in every email about the order.')"
                        :value="old('code')"
                        class:input="uppercase"
                        autocomplete="off"
                        autocapitalize="characters"
                        maxlength="20"
                        required
                    />

                    <flux:input
                        name="last_digits"
                        :label="__('Last 4 digits of your WhatsApp number')"
                        :value="old('last_digits')"
                        inputmode="numeric"
                        autocomplete="off"
                        maxlength="4"
                        required
                    />

                    <flux:button type="submit" variant="primary" class="h-12! w-full text-base!">{{ __('Open my order') }}</flux:button>
                </div>
            </form>
        </div>

        <flux:text>{{ __('Can\'t find the code? Ask the seller to send you the order link.') }}</flux:text>
    </div>
</x-layouts::public>
