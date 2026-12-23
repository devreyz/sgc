@props([
    'title',
    'subtitle' => null,
    'eyebrow' => null,
    'icon' => null,
    'tone' => 'primary',
])

<header {{ $attributes->merge(['class' => 'sgc-page-header']) }} data-tone="{{ $tone }}">
    <div class="sgc-page-header__main">
        @if($icon)
            <span class="sgc-page-header__icon" aria-hidden="true">
                <i class="ph-duotone ph-{{ $icon }}"></i>
            </span>
        @endif

        <div class="sgc-page-header__copy">
            @if($eyebrow)
                <p class="sgc-page-header__eyebrow">{{ $eyebrow }}</p>
            @endif

            <h1 class="sgc-page-header__title">{{ $title }}</h1>

            @if($subtitle)
                <p class="sgc-page-header__subtitle">{{ $subtitle }}</p>
            @endif

            @isset($meta)
                <div class="sgc-page-header__meta">{{ $meta }}</div>
            @endisset
        </div>
    </div>

    @isset($actions)
        <div class="sgc-page-header__actions">{{ $actions }}</div>
    @endisset
</header>
