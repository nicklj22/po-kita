@props(['paginator'])

@if ($paginator->hasPages())
    <nav aria-label="{{ __('Pages') }}" class="flex items-center justify-between gap-3">
        @if ($paginator->onFirstPage())
            <flux:button icon="chevron-left" class="h-11!" disabled>{{ __('Previous') }}</flux:button>
        @else
            <flux:button icon="chevron-left" class="h-11!" :href="$paginator->previousPageUrl()" wire:navigate>{{ __('Previous') }}</flux:button>
        @endif

        <flux:text class="tabular-nums">{{ __('Page :page of :last', ['page' => $paginator->currentPage(), 'last' => $paginator->lastPage()]) }}</flux:text>

        @if ($paginator->hasMorePages())
            <flux:button icon:trailing="chevron-right" class="h-11!" :href="$paginator->nextPageUrl()" wire:navigate>{{ __('Next') }}</flux:button>
        @else
            <flux:button icon:trailing="chevron-right" class="h-11!" disabled>{{ __('Next') }}</flux:button>
        @endif
    </nav>
@endif
