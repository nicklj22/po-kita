@props(['heading' => '', 'subheading' => ''])

<div class="row g-4">
    <div class="col-lg-3">
        {{-- A Livewire update has another route, so without wire:ignore the current page would lose its mark after a save. --}}
        <nav class="nav nav-pills nav-pills-sheet flex-lg-column gap-1" aria-label="{{ __('Settings') }}" wire:ignore>
            @foreach (['profile.edit' => __('Profile'), 'security.edit' => __('Security'), 'appearance.edit' => __('Appearance')] as $route => $name)
                <a href="{{ route($route) }}" @class(['nav-link', 'active' => request()->routeIs($route)]) @if (request()->routeIs($route)) aria-current="page" @endif>{{ $name }}</a>
            @endforeach
        </nav>
    </div>

    <div class="col-lg-9 col-xl-7 vstack gap-4">
        <div>
            <h2>{{ $heading }}</h2>
            <p class="text-body-secondary">{{ $subheading }}</p>
        </div>

        {{ $slot }}
    </div>
</div>
