<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-zinc-50 antialiased dark:bg-zinc-900">
        <div class="grid min-h-svh grid-rows-[auto_1fr] lg:grid-cols-2 lg:grid-rows-1">
            <div class="relative flex flex-col bg-zinc-800 lg:p-10">
                <a href="{{ route('home') }}" class="mx-auto inline-flex min-h-11 items-center rounded-lg py-3 lg:mx-0 lg:self-start lg:py-0" wire:navigate>
                    <img src="{{ asset('logo.svg') }}" alt="{{ config('app.name', 'Laravel') }}" class="h-12 w-auto" />
                </a>

                <div class="hidden flex-1 flex-col items-center justify-center gap-10 py-10 lg:flex">
                    <x-sample-nota class="w-full max-w-xs" />
                    <p class="max-w-sm text-center text-2xl font-bold tracking-tight text-balance text-white">{{ __('Take pre-orders from one link.') }}</p>
                </div>

                <div class="tape absolute inset-x-0 bottom-0 h-1.5 lg:inset-x-auto lg:inset-y-0 lg:end-0 lg:h-auto lg:w-1.5" aria-hidden="true"></div>
            </div>

            <div class="flex flex-col items-center p-6 sm:justify-center md:p-10">
                <div class="flex w-full max-w-sm flex-col gap-6 py-4">
                    {{ $slot }}
                </div>

                <x-language-switch class="mt-6 self-center" />
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
