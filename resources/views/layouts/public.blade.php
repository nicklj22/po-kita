@props(['title', 'description', 'image' => null, 'indexable' => true, 'wide' => false, 'hero' => null])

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
    <body class="min-h-screen bg-zinc-50 antialiased dark:bg-zinc-900">
        <header class="bg-zinc-800">
            <div @class(['mx-auto flex w-full items-center justify-between gap-3 px-4 py-2', $hero ? 'max-w-6xl' : ($wide ? 'max-w-4xl' : 'max-w-xl')])>
                <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center rounded-lg">
                    <img src="{{ asset('logo.svg') }}" alt="{{ config('app.name') }}" class="h-11 w-auto" />
                </a>

                <x-language-switch />
            </div>
            {{ $hero }}
            <div class="tape h-1.5" aria-hidden="true"></div>
        </header>

        <main @class(['mx-auto w-full px-4 py-6 sm:py-10', $hero ? 'max-w-6xl' : ($wide ? 'max-w-4xl' : 'max-w-xl')])>
            {{ $slot }}
        </main>

        @unless (request()->routeIs('orders.*'))
            <footer @class(['mx-auto w-full px-4 pb-6', $hero ? 'max-w-6xl' : ($wide ? 'max-w-4xl' : 'max-w-xl')])>
                <flux:text>
                    {{ __('Already ordered?') }}
                    <flux:link :href="route('orders.lookup')" class="inline-flex min-h-11 items-center">{{ __('Find your order') }}</flux:link>
                </flux:text>
            </footer>
        @endunless

        @fluxScripts
    </body>
</html>
