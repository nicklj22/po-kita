<x-layouts::public
    :title="__('Find your order')"
    :description="__('Get back to your order with its code and your WhatsApp number.')"
    :indexable="false"
>
    <x-slot:hero>
        <div class="vstack gap-2 px-2 px-lg-4 py-4">
            <h1 class="display-5 fw-bold">{{ __('Find your order') }}</h1>
            <p class="text-body-secondary">{{ __('Lost your order link? Your order code and WhatsApp number open the page again.') }}</p>
        </div>
    </x-slot:hero>

    <div class="row justify-content-center">
        <div class="col-lg-7 vstack gap-3">
            <form method="POST" action="{{ route('orders.lookup') }}" class="card">
                @csrf

                <div class="card-body vstack gap-4">
                    <x-input
                        name="code"
                        :label="__('Order code')"
                        :hint="__('Six letters and numbers, on your order page and in every email about the order.')"
                        :value="old('code')"
                        class="text-uppercase"
                        autocomplete="off"
                        autocapitalize="characters"
                        maxlength="20"
                        required
                    />

                    <x-input
                        name="last_digits"
                        :label="__('Last 4 digits of your WhatsApp number')"
                        :value="old('last_digits')"
                        inputmode="numeric"
                        autocomplete="off"
                        maxlength="4"
                        required
                    />

                    <button type="submit" class="btn btn-primary btn-lg">{{ __('Open my order') }}</button>
                </div>
            </form>

            <p class="px-4">{{ __('Can\'t find the code? Ask the seller to send you the order link.') }}</p>
        </div>
    </div>
</x-layouts::public>
