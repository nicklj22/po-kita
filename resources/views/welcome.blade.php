@php
    $steps = [
        __('Open a PO batch with your products, prices and a closing date.'),
        __('Share the link on WhatsApp or Instagram. Buyers order and pay by bank transfer or QRIS, no account needed.'),
        __('Check payment proofs, update order statuses, and export the recap.'),
    ];
@endphp

<x-layouts::public
    :title="__('Take pre-orders from one link')"
    :description="__('Open a PO, share one link, and buyers order and pay without an account. PO-Kita keeps the recap of orders and payments for you.')"
>
    <div class="space-y-10">
        <section class="space-y-5" aria-labelledby="intro-heading">
            <img src="{{ asset('logo.svg') }}" alt="{{ config('app.name') }}" class="h-12 w-auto" />

            <div class="space-y-3">
                <flux:heading size="xl" level="1" id="intro-heading">{{ __('Take pre-orders from one link.') }}</flux:heading>
                <flux:text size="lg">{{ __('Open a PO, share one link, and buyers order and pay without an account. PO-Kita keeps the recap of orders and payments for you.') }}</flux:text>
            </div>

            <div class="flex flex-wrap gap-3">
                @auth
                    <flux:button variant="primary" :href="route('dashboard')" class="h-11!">{{ __('Go to dashboard') }}</flux:button>
                @else
                    <flux:button variant="primary" :href="route('login')" class="h-11!">{{ __('Log in') }}</flux:button>
                    @if (Route::has('register'))
                        <flux:button :href="route('register')" class="h-11!">{{ __('Create a seller account') }}</flux:button>
                    @endif
                @endauth
            </div>
        </section>

        <section class="space-y-3" aria-labelledby="steps-heading">
            <flux:heading size="lg" level="2" id="steps-heading">{{ __('How it works') }}</flux:heading>

            <ol class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 bg-white dark:divide-zinc-700 dark:border-zinc-700 dark:bg-zinc-800">
                @foreach ($steps as $step)
                    <li class="flex gap-3 p-4">
                        <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-zinc-100 text-sm font-medium text-zinc-800 dark:bg-zinc-700 dark:text-zinc-100">{{ $loop->iteration }}</span>
                        <flux:text class="pt-0.5">{{ $step }}</flux:text>
                    </li>
                @endforeach
            </ol>
        </section>
    </div>
</x-layouts::public>
