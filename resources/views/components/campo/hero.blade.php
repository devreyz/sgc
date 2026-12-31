@props([
    'title',
    'subtitle' => null,
    'eyebrow' => null,
    'eyebrowIcon' => null,
    'backUrl' => null,
    'backLabel' => null,
])

<header {{ $attributes->merge(['class' => 'cx-hero cx-rings']) }}>
    <div class="cx-hero-top">
        <div class="cx-hero-main">
            @if($backUrl)
                <a class="cx-hero-back" href="{{ $backUrl }}">
                    <i class="ph ph-arrow-left" aria-hidden="true"></i>
                    <span>{{ $backLabel ?: 'Voltar' }}</span>
                </a>
            @endif
            @if($eyebrow)
                <span class="cx-hero-eyebrow">
                    @if($eyebrowIcon)<i class="ph-duotone ph-{{ $eyebrowIcon }}" aria-hidden="true"></i>@endif
                    <span>{{ $eyebrow }}</span>
                </span>
            @endif
            <h1 class="cx-hero-title">{{ $title }}</h1>
            @if($subtitle)
                <p class="cx-hero-sub">{{ $subtitle }}</p>
            @endif
        </div>

        @isset($side)
            <div class="cx-hero-side">{{ $side }}</div>
        @endisset
    </div>

    @isset($actions)
        <nav class="cx-hero-bar" aria-label="Ações principais">{{ $actions }}</nav>
    @endisset

    @if(trim($slot) !== '')
        {{ $slot }}
    @endif
</header>
