@php
    $steps = [
        __('Open a PO batch with your products, prices and a closing date.'),
        __('Share the link on WhatsApp or Instagram. Buyers order and pay by bank transfer or QRIS, no account needed.'),
        __('Check payment proofs, update order statuses, and export the recap.'),
    ];

    // The third item is a button that shows it in the example PO.
    $features = [
        [__('Closes on time'), __('Orders stop at the closing time, or as soon as everything is sold out.'), __('Close the example PO'), "toggleOpen(false); \$store.demo.show('demo-buyer')"],
        [__('Never oversold'), __('Set a quota per product. Two buyers cannot both get the last one.'), __('Buy the last chocolates'), "buyOut(1); \$store.demo.show('demo-buyer')"],
        [__('Down payment first'), __('Ask for a down payment now and the rest when the goods arrive.'), __('Ask for 30% first'), "percent = 30; \$store.demo.show('demo-seller')"],
        [__('A recap that is ready to use'), __('See what to buy or make, and download it as Excel or PDF.'), __('See the example recap'), "show('demo-seller')"],
    ];

    $products = [
        ['name' => __('Running shoes'), 'price' => 450000, 'quota' => 4, 'image' => asset('images/shoes.jpg')],
        ['name' => __('Chocolate box'), 'price' => 250000, 'quota' => 6, 'image' => asset('images/chocolate.jpg')],
        ['name' => __('Canvas tote bag'), 'price' => 80000, 'quota' => 10, 'image' => asset('images/tote-bag.jpg')],
    ];
@endphp

<x-layouts::public
    :title="__('Take pre-orders from one link')"
    :description="__('Open a PO, share one link, and buyers order and pay without an account. PO-Kita keeps the recap of orders and payments for you.')"
>
    <x-slot:hero>
        <section class="row align-items-end gy-4 gx-lg-5 px-2 px-lg-4 mb-n3" aria-labelledby="intro-heading">
            <div class="col-lg-7 col-xl-6 py-5">
                <div class="vstack gap-4 py-lg-4">
                    <h1 id="intro-heading" class="display-hero">{!! __('Take pre-orders from <em>one link.</em>') !!}</h1>
                    <p class="slogan">{{ __('Orders made simple') }}</p>
                    <p>{{ __('Open a PO, share one link, and buyers order and pay without an account. PO-Kita keeps the recap of orders and payments for you.') }}</p>

                    <div class="d-flex flex-wrap gap-3">
                        @auth
                            <x-next-link href="{{ route('dashboard') }}">{{ __('Go to dashboard') }}</x-next-link>
                        @else
                            <a href="{{ route('login') }}" class="btn btn-light">{{ __('Log in') }}</a>
                            @if (Route::has('register'))
                                <x-next-link href="{{ route('register') }}">{{ __('Create a seller account') }}</x-next-link>
                            @endif
                        @endauth
                    </div>
                </div>
            </div>

            <div class="col-lg-5 col-xl-6">
                <x-arches :products="$products" />
            </div>
        </section>
    </x-slot:hero>

    <div class="vstack gap-3">
        <section class="card" aria-labelledby="steps-heading">
            <div class="card-body p-4 p-lg-5 vstack gap-4">
                <h2 id="steps-heading">{{ __('How it works') }}</h2>

                <ol class="row g-4 list-unstyled">
                    @foreach ($steps as $step)
                        <li class="col-md-4 d-flex gap-3">
                            <span class="font-monospace" aria-hidden="true">{{ $loop->iteration }}</span>
                            <p>{{ $step }}</p>
                        </li>
                    @endforeach
                </ol>
            </div>
        </section>

        <x-home-demo :products="$products" />

        <section class="row g-4 p-4 p-lg-5" aria-labelledby="features-heading">
            <div class="col-lg-4">
                <h2 id="features-heading" class="h1">{{ __('Less chat, fewer mistakes') }}</h2>
            </div>

            <dl class="col-lg-8 row row-cols-1 row-cols-sm-2 g-4 mt-0" x-data>
                @foreach ($features as [$name, $text, $label, $action])
                    <div class="col">
                        <dt class="h3">{{ $name }}</dt>
                        <dd class="mt-2 text-body-secondary">{{ $text }}</dd>
                        <dd><button type="button" class="btn btn-link px-0" x-on:click="$store.demo.{{ $action }}">{{ $label }}</button></dd>
                    </div>
                @endforeach
            </dl>
        </section>
    </div>
</x-layouts::public>
