@props([
    'action' => '',
    'searchName' => 'search',
    'searchValue' => null,
    'placeholder' => 'Buscar...',
    'clearUrl' => null,
    'ariaLabel' => 'Buscar e filtrar',
])

<section {{ $attributes->merge(['class' => 'sgc-filter-bar']) }} aria-label="{{ $ariaLabel }}">
    <form method="GET" action="{{ $action }}" class="sgc-filter-bar__search-row">
        @isset($hiddenFields)
            {{ $hiddenFields }}
        @endisset

        <label class="sgc-search-field">
            <span class="sr-only">{{ $placeholder }}</span>
            <i class="ph ph-magnifying-glass sgc-search-field__icon" aria-hidden="true"></i>
            <input
                class="sgc-search-field__input"
                type="search"
                name="{{ $searchName }}"
                value="{{ $searchValue }}"
                placeholder="{{ $placeholder }}"
                autocomplete="off"
            >
            @if(filled($searchValue) && $clearUrl)
                <a class="sgc-search-field__clear" href="{{ $clearUrl }}" aria-label="Limpar busca" title="Limpar busca">
                    <i class="ph ph-x" aria-hidden="true"></i>
                </a>
            @endif
        </label>

        <button class="sgc-btn sgc-btn--primary" type="submit" aria-label="Buscar">
            <i class="ph ph-magnifying-glass" aria-hidden="true"></i>
            <span class="hidden sm:inline">Buscar</span>
        </button>
    </form>

    @if(trim((string) $slot) !== '')
        <nav class="sgc-filter-pills" aria-label="Filtros rápidos">
            {{ $slot }}
        </nav>
    @endif
</section>
