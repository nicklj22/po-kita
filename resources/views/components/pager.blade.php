@props(['paginator'])

@if ($paginator->hasPages())
    <nav aria-label="{{ __('Pages') }}" class="d-flex align-items-center justify-content-between gap-3">
        <a @class(['btn btn-light', 'disabled' => $paginator->onFirstPage()]) @if ($paginator->onFirstPage()) aria-disabled="true" @else href="{{ $paginator->previousPageUrl() }}" @endif>{{ __('Previous') }}</a>

        <span class="font-monospace small">{{ __('Page :page of :last', ['page' => $paginator->currentPage(), 'last' => $paginator->lastPage()]) }}</span>

        <a @class(['btn btn-light', 'disabled' => ! $paginator->hasMorePages()]) @if ($paginator->hasMorePages()) href="{{ $paginator->nextPageUrl() }}" @else aria-disabled="true" @endif>{{ __('Next') }}</a>
    </nav>
@endif
