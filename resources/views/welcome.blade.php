@php
    $steps = [
        ['rectangle-stack', __('Open a PO batch with your products, prices and a closing date.')],
        ['link', __('Share the link on WhatsApp or Instagram. Buyers order and pay by bank transfer or QRIS, no account needed.')],
        ['clipboard-document-check', __('Check payment proofs, update order statuses, and export the recap.')],
    ];

    $features = [
        ['clock', __('Closes on time'), __('Orders stop at the closing time, or as soon as everything is sold out.')],
        ['shield-check', __('Never oversold'), __('Set a quota per product. Two buyers cannot both get the last one.')],
        ['banknotes', __('Down payment first'), __('Ask for a down payment now and the rest when the goods arrive.')],
        ['table-cells', __('A recap that is ready to use'), __('See what to buy or make, and download it as Excel or PDF.')],
    ];
@endphp

<x-layouts::public
    :title="__('Take pre-orders from one link')"
    :description="__('Open a PO, share one link, and buyers order and pay without an account. PO-Kita keeps the recap of orders and payments for you.')"
>
    <x-slot:hero>
        <section class="mx-auto grid w-full max-w-6xl items-center gap-12 px-4 pt-8 pb-16 sm:pt-14 lg:grid-cols-[1.2fr_1fr] lg:pb-24" aria-labelledby="intro-heading">
            <div class="space-y-6">
                <h1 id="intro-heading" class="text-4xl leading-[1.08] font-extrabold tracking-tight text-balance text-white sm:text-6xl">{{ __('Take pre-orders from one link.') }}</h1>
                <p class="max-w-xl text-lg leading-relaxed text-pretty text-zinc-200">{{ __('Open a PO, share one link, and buyers order and pay without an account. PO-Kita keeps the recap of orders and payments for you.') }}</p>

                <div class="flex flex-wrap gap-3 pt-2">
                    @auth
                        <flux:button variant="primary" :href="route('dashboard')" class="h-12! px-6!">{{ __('Go to dashboard') }}</flux:button>
                    @else
                        <flux:button :href="route('login')" class="h-12! border-zinc-600! bg-transparent! px-6! text-white! hover:bg-zinc-700!">{{ __('Log in') }}</flux:button>
                        @if (Route::has('register'))
                            <flux:button variant="primary" :href="route('register')" class="h-12! px-6!">{{ __('Create a seller account') }}</flux:button>
                        @endif
                    @endauth
                </div>
            </div>

            <x-sample-nota class="mx-auto w-full max-w-sm" />
        </section>
    </x-slot:hero>

    <div class="space-y-16 py-6 sm:space-y-24 sm:py-10">
        <section class="space-y-8" aria-labelledby="steps-heading">
            <flux:heading level="2" id="steps-heading" class="text-3xl!">{{ __('How it works') }}</flux:heading>

            <ol class="grid gap-4 md:grid-cols-3">
                @foreach ($steps as [$icon, $step])
                    <li class="card flex gap-4 p-5 md:flex-col md:p-6">
                        <span class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-brand text-xl font-extrabold text-zinc-800">{{ $loop->iteration }}</span>
                        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-200">{{ $step }}</p>
                    </li>
                @endforeach
            </ol>
        </section>

        <section class="grid gap-8 lg:grid-cols-[1fr_2fr]" aria-labelledby="features-heading">
            <flux:heading level="2" id="features-heading" class="text-3xl!">{{ __('Less chat, fewer mistakes') }}</flux:heading>

            <dl class="grid gap-x-10 gap-y-8 sm:grid-cols-2">
                @foreach ($features as [$icon, $name, $text])
                    <div class="border-t-2 border-zinc-800 pt-4 dark:border-zinc-500">
                        <dt class="flex items-center gap-2 text-lg font-bold text-zinc-800 dark:text-white">
                            <flux:icon :name="$icon" variant="outline" class="size-6 text-accent-content" />
                            {{ $name }}
                        </dt>
                        <dd class="mt-2 leading-relaxed text-zinc-600 dark:text-zinc-300">{{ $text }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    </div>
</x-layouts::public>
