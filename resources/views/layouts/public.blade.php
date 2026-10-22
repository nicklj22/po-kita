@props(['title', 'description', 'image' => null, 'indexable' => true])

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
        <main class="mx-auto w-full max-w-xl px-4 py-6 sm:py-10">
            {{ $slot }}
        </main>

        @fluxScripts
    </body>
</html>
