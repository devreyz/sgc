@props([
    'items' => [],
    'active' => null,
    'portal' => 'custom',
    'ariaLabel' => 'Navegação principal',
])

@php
    $icons = [
        'dashboard'   => 'squares-four',
        'projects'    => 'folder-open',
        'deliveries'  => 'package',
        'ledger'      => 'notebook',
        'register'    => 'plus',
        'printables'  => 'printer',
        'conference'  => 'checks',
        'orders'      => 'clipboard-text',
        'financial'   => 'wallet',
        'create'      => 'plus',
        'history'     => 'clock-counter-clockwise',
        'default'     => 'squares-four',
    ];
@endphp

@if(! empty($items))
    <nav
        class="nav-tabs"
        data-portal-nav="{{ $portal }}"
        data-sgc-nav="campo"
        aria-label="{{ $ariaLabel }}"
    >
        <div class="app-nav-top">
            <span class="app-nav-section-label">Navegação</span>
            <button
                type="button"
                class="app-nav-collapse-btn"
                data-sidebar-toggle
                data-nav-label="Recolher menu"
                aria-controls="app-portal-navigation"
                aria-pressed="false"
                aria-label="Recolher navegação"
                title="Recolher navegação"
            >
                <span class="app-nav-icon" aria-hidden="true">
                    <i class="ph ph-caret-double-left"></i>
                </span>
                <span class="app-nav-collapse-label">Recolher menu</span>
            </button>
        </div>
        @foreach($items as $item)
            @php
                $key = $item['key'] ?? 'default';
                $type = $item['type'] ?? 'link';
                $mobileHidden = ($item['mobile'] ?? true) === false;
                $label = (string) ($item['label'] ?? '');
                $mobileLabel = $item['mobile_label'] ?? null;
                $hasShortLabel = filled($mobileLabel) && $mobileLabel !== $label;

                $isActive = ($item['active'] ?? null)
                    ?? ($active === $key);

                $requestedIcon = $item['icon'] ?? $key;
                $icon = $icons[$requestedIcon]
                    ?? $requestedIcon
                    ?? $icons['default'];

                $labelMarkup = $hasShortLabel
                    ? '<span class="app-nav-label app-nav-label--full">' . e($label) . '</span>'
                        . '<span class="app-nav-label app-nav-label--short">' . e($mobileLabel) . '</span>'
                    : '<span class="app-nav-label">' . e($label) . '</span>';

                $content = '
                    <span class="app-nav-icon" aria-hidden="true">
                        <i class="ph-duotone ph-' . e($icon) . '"></i>
                    </span>
                    ' . $labelMarkup . '
                ';

                $classes = trim(
                    'nav-tab'
                    . ($isActive ? ' active' : '')
                    . ($mobileHidden ? ' nav-tab-mobile-hidden' : '')
                    . ($hasShortLabel ? ' has-short-label' : '')
                );
            @endphp

            @if($type === 'form')
                <form
                    action="{{ $item['url'] ?? '#' }}"
                    method="POST"
                >
                    @csrf

                    @if(! in_array(
                        strtoupper($item['method'] ?? 'POST'),
                        ['GET', 'POST'],
                        true
                    ))
                        @method($item['method'])
                    @endif

                    <button
                        type="submit"
                        class="{{ $classes }}"
                        data-nav-key="{{ $key }}"
                        data-nav-label="{{ $label }}"
                        title="{{ $label }}"
                        @if($isActive)
                            aria-current="page"
                        @endif
                    >
                        {!! $content !!}
                    </button>
                </form>

            @elseif($type === 'button')
                <button
                    type="button"
                    class="{{ $classes }}"
                    data-nav-key="{{ $key }}"
                    data-nav-label="{{ $label }}"
                    title="{{ $label }}"
                    data-nav-event="{{ $item['action'] ?? $key }}"
                    @if($isActive)
                        aria-current="page"
                    @endif
                >
                    {!! $content !!}
                </button>

            @else
                <a
                    href="{{ $item['url'] ?? '#' }}"
                    class="{{ $classes }}"
                    data-nav-key="{{ $key }}"
                    data-nav-label="{{ $label }}"
                    title="{{ $label }}"
                    @if($isActive)
                        aria-current="page"
                    @endif
                >
                    {!! $content !!}
                </a>
            @endif
        @endforeach
    </nav>
@endif
