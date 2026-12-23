@props(['title' => null])

@php
    $user = auth()->user();
    $unread = $user->isAdmin() ? 0 : $user->unreadNotifications()->count();

    // Route, name, the routes where it is the current page, and a number to show.
    $links = $user->isAdmin()
        ? [
            ['admin.dashboard', __('Dashboard'), ['admin.dashboard'], 0],
            ['admin.sellers.index', __('Sellers'), ['admin.sellers.*'], 0],
            ['admin.reports.index', __('Reports'), ['admin.reports.*'], \App\Models\Report::query()->where('status', \App\Enums\ReportStatus::Open)->count()],
            ['admin.reviews.index', __('Reviews'), ['admin.reviews.*'], 0],
            ['admin.logins.index', __('Login history'), ['admin.logins.*'], 0],
        ]
        : [
            ['dashboard', __('Dashboard'), ['dashboard'], 0],
            ['batches.index', __('Batches'), ['batches.*', 'products.*'], 0],
            ['payments.index', __('Payments'), ['payments.*'], 0],
            ['notifications.index', __('Notifications'), ['notifications.*'], $unread],
            ['store.edit', __('Store profile'), ['store.*'], 0],
            ['payment-methods.index', __('Payment accounts'), ['payment-methods.*'], 0],
        ];
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body>
        <div class="frame d-lg-flex gap-3">
            <header class="navbar navbar-floating mb-3 d-lg-none" data-bs-theme="light">
                <x-app-logo href="{{ route('dashboard') }}" />

                <div class="d-flex gap-2">
                    @unless ($user->isAdmin())
                        <a
                            href="{{ route('notifications.index') }}"
                            class="btn btn-light btn-round position-relative"
                            aria-label="{{ $unread > 0 ? trans_choice('{1} Notifications, 1 unread|[2,*] Notifications, :count unread', $unread) : __('Notifications') }}"
                        >
                            <i class="bi bi-bell" aria-hidden="true"></i>
                            @if ($unread > 0)
                                <span class="badge rounded-pill text-bg-primary position-absolute top-0 start-100 translate-middle" aria-hidden="true">{{ $unread > 99 ? '99+' : $unread }}</span>
                            @endif
                        </a>
                    @endunless

                    <button type="button" class="btn btn-dark btn-round" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar" aria-label="{{ __('Menu') }}">
                        <i class="bi bi-list" aria-hidden="true"></i>
                    </button>
                </div>
            </header>

            <aside id="sidebar" class="sidebar offcanvas-lg offcanvas-start" tabindex="-1" aria-label="{{ __('Menu') }}">
                <div class="offcanvas-header">
                    <x-app-logo href="{{ route('dashboard') }}" />
                    <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#sidebar" aria-label="{{ __('Close') }}"></button>
                </div>

                <div class="offcanvas-body d-flex flex-column gap-3 h-100">
                    <x-app-logo href="{{ route('dashboard') }}" class="d-none d-lg-inline-flex px-2 py-3" />

                    <nav class="nav nav-pills flex-column gap-1">
                        @foreach ($links as [$route, $name, $pages, $count])
                            <a href="{{ route($route) }}" @class(['nav-link', 'active' => request()->routeIs($pages)]) @if (request()->routeIs($pages)) aria-current="page" @endif>
                                {{ $name }}
                                @if ($count > 0)
                                    <span class="badge rounded-pill text-bg-primary ms-auto">{{ $count }}</span>
                                @endif
                            </a>
                        @endforeach
                    </nav>

                    <div class="mt-auto vstack gap-3 flex-grow-0">
                        <x-language-switch class="align-self-start" />

                        <div class="dropup">
                            <button type="button" class="btn btn-light w-100 d-flex align-items-center gap-2 px-2 text-start" data-bs-toggle="dropdown" aria-expanded="false" data-test="sidebar-menu-button">
                                <span class="avatar" aria-hidden="true">{{ $user->initials() }}</span>
                                <span class="text-truncate">{{ $user->name }}</span>
                            </button>
                            <ul class="dropdown-menu w-100">
                                <li><span class="dropdown-item-text small text-body-secondary text-truncate">{{ $user->email }}</span></li>
                                <li><a class="dropdown-item" href="{{ route('profile.edit') }}">{{ __('Settings') }}</a></li>
                                <li>
                                    <form method="POST" action="{{ route('logout') }}">
                                        @csrf
                                        <button type="submit" class="dropdown-item" data-test="logout-button">{{ __('Log out') }}</button>
                                    </form>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </aside>

            <main class="sheet card">
                <div class="card-body p-3 p-lg-5">
                    {{ $slot }}
                </div>
            </main>
        </div>

        @include('partials.toast')
        @livewireScripts
    </body>
</html>
