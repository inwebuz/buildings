@props(['paginator'])

@if ($paginator->hasPages())
    <nav class="pager" aria-label="{{ __('site.search.pages') }}">
        @if ($paginator->previousPageUrl())
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev">← {{ __('site.search.prev') }}</a>
        @endif
        <span>{{ __('site.search.page', ['page' => $paginator->currentPage(), 'total' => $paginator->lastPage()]) }}</span>
        @if ($paginator->nextPageUrl())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next">{{ __('site.search.next') }} →</a>
        @endif
    </nav>
@endif
