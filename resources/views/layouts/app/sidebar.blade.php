@php
    $unreadNotifications = auth()->user()->isAdmin() ? 0 : auth()->user()->unreadNotifications()->count();
    $openReports = auth()->user()->isAdmin() ? \App\Models\Report::query()->where('status', \App\Enums\ReportStatus::Open)->count() : 0;
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-zinc-50 dark:bg-zinc-900">
        <flux:sidebar sticky collapsible="mobile" class="border-e border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <flux:sidebar.nav>
                @if (auth()->user()->isAdmin())
                    <flux:sidebar.group :heading="__('Admin')" class="grid">
                        <flux:sidebar.item icon="home" :href="route('admin.dashboard')" :current="request()->routeIs('admin.dashboard')" wire:navigate>
                            {{ __('Dashboard') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="users" :href="route('admin.sellers.index')" :current="request()->routeIs('admin.sellers.*')" wire:navigate>
                            {{ __('Sellers') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="flag" :href="route('admin.reports.index')" :current="request()->routeIs('admin.reports.*')" :badge="$openReports ?: null" wire:navigate>
                            {{ __('Reports') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="arrow-right-end-on-rectangle" :href="route('admin.logins.index')" :current="request()->routeIs('admin.logins.*')" wire:navigate>
                            {{ __('Login history') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @else
                    <flux:sidebar.group :heading="__('Store')" class="grid">
                        <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                            {{ __('Dashboard') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="rectangle-stack" :href="route('batches.index')" :current="request()->routeIs('batches.*', 'products.*')" wire:navigate>
                            {{ __('Batches') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="document-check" :href="route('payments.index')" :current="request()->routeIs('payments.*')" wire:navigate>
                            {{ __('Payments') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="bell" :href="route('notifications.index')" :current="request()->routeIs('notifications.*')" :badge="$unreadNotifications ?: null" wire:navigate>
                            {{ __('Notifications') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="building-storefront" :href="route('store.edit')" :current="request()->routeIs('store.*')" wire:navigate>
                            {{ __('Store profile') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="banknotes" :href="route('payment-methods.index')" :current="request()->routeIs('payment-methods.*')" wire:navigate>
                            {{ __('Payment accounts') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endif
            </flux:sidebar.nav>

            <flux:spacer />

            <x-language-switch class="self-start" />

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            @unless (auth()->user()->isAdmin())
                <a
                    href="{{ route('notifications.index') }}"
                    wire:navigate
                    aria-label="{{ $unreadNotifications > 0 ? trans_choice('{1} Notifications, 1 unread|[2,*] Notifications, :count unread', $unreadNotifications) : __('Notifications') }}"
                    class="relative me-1 inline-flex size-11 items-center justify-center rounded-lg text-zinc-500 hover:bg-zinc-800/5 hover:text-zinc-800 dark:text-white/80 dark:hover:bg-white/10 dark:hover:text-white"
                >
                    <flux:icon.bell variant="outline" class="size-5" />
                    @if ($unreadNotifications > 0)
                        <span aria-hidden="true" class="absolute end-0.5 top-0.5 min-w-5 rounded-full bg-brand px-1 text-center text-xs leading-5 font-bold text-zinc-800 tabular-nums">{{ $unreadNotifications > 99 ? '99+' : $unreadNotifications }}</span>
                    @endif
                </a>
            @endunless

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
