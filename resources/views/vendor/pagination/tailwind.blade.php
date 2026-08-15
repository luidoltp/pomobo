@if ($paginator->hasPages())
    <nav class="pomobo-pagination" role="navigation" aria-label="{{ __('pagination.navigation') }}" data-testid="pagination">
        <p class="pagination-summary">
            {{ __('pagination.showing', [
                'first' => $paginator->firstItem(),
                'last' => $paginator->lastItem(),
                'total' => $paginator->total(),
            ]) }}
        </p>

        <div class="pagination-mobile">
            @if ($paginator->onFirstPage())
                <span class="pagination-control is-disabled" aria-disabled="true" aria-label="{{ __('pagination.previous') }}" data-testid="pagination-previous">
                    <svg class="pagination-icon" viewBox="0 0 20 20" aria-hidden="true"><path d="m12.5 4.5-5.5 5.5 5.5 5.5"/></svg>
                </span>
            @else
                <a class="pagination-control" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="{{ __('pagination.previous') }}" data-testid="pagination-previous">
                    <svg class="pagination-icon" viewBox="0 0 20 20" aria-hidden="true"><path d="m12.5 4.5-5.5 5.5 5.5 5.5"/></svg>
                </a>
            @endif
            <span class="pagination-current" aria-current="page">{{ __('pagination.page_of', ['page' => $paginator->currentPage(), 'pages' => $paginator->lastPage()]) }}</span>
            @if ($paginator->hasMorePages())
                <a class="pagination-control" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="{{ __('pagination.next') }}" data-testid="pagination-next">
                    <svg class="pagination-icon" viewBox="0 0 20 20" aria-hidden="true"><path d="m7.5 4.5 5.5 5.5-5.5 5.5"/></svg>
                </a>
            @else
                <span class="pagination-control is-disabled" aria-disabled="true" aria-label="{{ __('pagination.next') }}" data-testid="pagination-next">
                    <svg class="pagination-icon" viewBox="0 0 20 20" aria-hidden="true"><path d="m7.5 4.5 5.5 5.5-5.5 5.5"/></svg>
                </span>
            @endif
        </div>

        <div class="pagination-pages">
            @if ($paginator->onFirstPage())
                <span class="pagination-control is-disabled" aria-disabled="true" aria-label="{{ __('pagination.previous') }}" data-testid="pagination-previous">
                    <svg class="pagination-icon" viewBox="0 0 20 20" aria-hidden="true"><path d="m12.5 4.5-5.5 5.5 5.5 5.5"/></svg>
                </span>
            @else
                <a class="pagination-control" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="{{ __('pagination.previous') }}" data-testid="pagination-previous">
                    <svg class="pagination-icon" viewBox="0 0 20 20" aria-hidden="true"><path d="m12.5 4.5-5.5 5.5 5.5 5.5"/></svg>
                </a>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="pagination-ellipsis" aria-hidden="true">{{ $element }}</span>
                @elseif (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page === $paginator->currentPage())
                            <span class="pagination-page is-active" aria-current="page" aria-label="{{ __('pagination.current_page', ['page' => $page]) }}">{{ $page }}</span>
                        @else
                            <a class="pagination-page" href="{{ $url }}" aria-label="{{ __('pagination.go_to_page', ['page' => $page]) }}">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a class="pagination-control" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="{{ __('pagination.next') }}" data-testid="pagination-next">
                    <svg class="pagination-icon" viewBox="0 0 20 20" aria-hidden="true"><path d="m7.5 4.5 5.5 5.5-5.5 5.5"/></svg>
                </a>
            @else
                <span class="pagination-control is-disabled" aria-disabled="true" aria-label="{{ __('pagination.next') }}" data-testid="pagination-next">
                    <svg class="pagination-icon" viewBox="0 0 20 20" aria-hidden="true"><path d="m7.5 4.5 5.5 5.5-5.5 5.5"/></svg>
                </span>
            @endif
        </div>
    </nav>
@endif
