@props(['title', 'description', 'image' => null, 'indexable' => true, 'hero' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')

        <meta name="description" content="{{ $description }}" />
        @unless ($indexable)
            <meta name="robots" content="noindex" />
        @endunless
        <meta property="og:type" content="website" />
        <meta property="og:url" content="{{ url()->current() }}" />
        <meta property="og:title" content="{{ $title }}" />
        <meta property="og:description" content="{{ $description }}" />
        <meta property="og:image" content="{{ $image ?? asset('apple-touch-icon.png') }}" />
    </head>
    <body>
        <div class="frame vstack gap-3">
            <header class="window" data-bs-theme="dark">
                <nav class="navbar navbar-floating" data-bs-theme="light">
                    <a href="{{ route('home') }}" class="navbar-brand p-0">
                        <img src="{{ asset('logo.svg') }}" alt="{{ config('app.name', 'Laravel') }}" class="navbar-logo">
                    </a>

                    <x-language-switch />
                </nav>

                {{ $hero }}
            </header>

            <main>
                {{ $slot }}
            </main>

            @unless (request()->routeIs('orders.*'))
                <footer class="px-4">
                    {{ __('Already ordered?') }}
                    <a href="{{ route('orders.lookup') }}" class="link-tap">{{ __('Find your order') }}</a>
                </footer>
            @endunless
        </div>

        @livewireScripts
    </body>
</html>
