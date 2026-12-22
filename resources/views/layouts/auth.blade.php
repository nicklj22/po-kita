@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body>
        <div class="frame">
            <div class="row g-3 min-vh-frame">
                <div class="col-lg-6">
                    <div class="window h-100 d-flex flex-column pb-0" data-bs-theme="dark">
                        <a href="{{ route('home') }}" class="align-self-center align-self-lg-start p-2 mb-3">
                            <img src="{{ asset('logo.svg') }}" alt="{{ config('app.name', 'Laravel') }}" height="48">
                        </a>

                        <div class="d-none d-lg-flex flex-column flex-grow-1 justify-content-between gap-5 px-4">
                            <p class="display-hero pt-5">{!! __('Take pre-orders from <em>one link.</em>') !!}</p>
                            <x-arches />
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <main class="card h-100">
                        <div class="card-body d-flex flex-column justify-content-center p-4 p-lg-5">
                            <div class="row justify-content-center">
                                <div class="col-md-8 col-lg-10 col-xl-8 vstack gap-4">
                                    {{ $slot }}
                                </div>
                            </div>
                            <x-language-switch class="align-self-center mt-5" />
                        </div>
                    </main>
                </div>
            </div>
        </div>

        @livewireScripts
    </body>
</html>
