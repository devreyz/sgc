@if ($paginator->hasPages())
<nav role="navigation" aria-label="{{ __('Pagination Navigation') }}" class="bento-pagination">
    <style>
        .bento-pagination {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            flex-wrap: wrap;
            width: max-content;
            max-width: 100%;
            margin: 12px auto 0;
            padding: 5px;
            border: 1px solid var(--ui-color-border, #d5ded6);
            border-radius: 14px;
            background: var(--ui-color-surface-soft, #f2f5f1);
        }
        .bento-pagination a,
        .bento-pagination span {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 38px;
            height: 38px;
            padding: 0 11px;
            border-radius: 10px;
            font-size: .84rem;
            font-weight: 760;
            font-variant-numeric: tabular-nums;
            border: 1px solid var(--ui-color-border, var(--color-border, #d5ded6));
            background: var(--ui-color-surface, var(--color-surface, #fff));
            color: var(--ui-color-text, var(--color-text, #14231c));
            text-decoration: none;
            transition: background-color .16s ease, border-color .16s ease, color .16s ease, transform .12s ease;
            cursor: pointer;
            white-space: nowrap;
        }
        .bento-pagination a:hover {
            background: var(--ui-color-primary-soft, #e6f2eb);
            border-color: var(--ui-color-primary, #173d32);
            color: var(--ui-color-primary, #173d32);
        }
        .bento-pagination span[aria-current="page"] {
            border-color: transparent;
            background: var(--theme-gradient-brand, var(--ui-color-primary, #173d32));
            color: var(--theme-on-emerald, #ffffff);
            box-shadow: var(--ui-shadow-primary, none);
            padding: 0;
        }
        .bento-pagination span[aria-current="page"] > span {
            background: transparent;
            border-color: transparent;
            color: inherit;
        }
        .bento-pagination span.disabled {
            opacity: .38;
            cursor: not-allowed;
            pointer-events: none;
        }
        .bento-pagination .pg-info {
            border: 0;
            background: transparent;
            font-size: .82rem;
            font-weight: 620;
            color: var(--ui-color-text-secondary, var(--color-text-secondary, #5a6d63));
            padding: 0 .45rem;
            cursor: default;
            font-variant-numeric: tabular-nums;
        }
    </style>

    {{-- Previous --}}
    @if ($paginator->onFirstPage())
        <span class="disabled" aria-disabled="true" aria-label="{{ __('pagination.previous') }}">
            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <polyline points="15 18 9 12 15 6"/>
            </svg>
        </span>
    @else
        <a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="{{ __('pagination.previous') }}">
            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <polyline points="15 18 9 12 15 6"/>
            </svg>
        </a>
    @endif

    {{-- Page numbers --}}
    @foreach ($elements as $element)
        {{-- "Three Dots" separator --}}
        @if (is_string($element))
            <span aria-disabled="true">{{ $element }}</span>
        @endif

        @if (is_array($element))
            @foreach ($element as $page => $url)
                @if ($page == $paginator->currentPage())
                    <span aria-current="page">
                        <span>{{ $page }}</span>
                    </span>
                @else
                    <a href="{{ $url }}" aria-label="{{ __('Go to page :page', ['page' => $page]) }}">{{ $page }}</a>
                @endif
            @endforeach
        @endif
    @endforeach

    {{-- Next --}}
    @if ($paginator->hasMorePages())
        <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="{{ __('pagination.next') }}">
            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <polyline points="9 18 15 12 9 6"/>
            </svg>
        </a>
    @else
        <span class="disabled" aria-disabled="true" aria-label="{{ __('pagination.next') }}">
            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <polyline points="9 18 15 12 9 6"/>
            </svg>
        </span>
    @endif

    <span class="pg-info">{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} de {{ $paginator->total() }}</span>
</nav>
@endif
