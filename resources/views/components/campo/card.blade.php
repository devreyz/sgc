@props([
    'title' => null,
    'subtitle' => null,
    'icon' => null,
    'tone' => 'emerald',
    'flush' => false,
])

<section {{ $attributes->class(['cx-card', 'cx-card--flush' => $flush]) }}>
    @if($title || isset($actions))
        <header class="cx-card-head">
            <div class="cx-card-title-wrap cx-tone-{{ $tone }}">
                @if($icon)
                    <span class="cx-card-icon" aria-hidden="true">
                        <i class="ph-duotone ph-{{ $icon }}"></i>
                    </span>
                @endif
                <div class="cx-card-heading">
                    @if($title)<h2>{{ $title }}</h2>@endif
                    @if($subtitle)<p>{{ $subtitle }}</p>@endif
                </div>
            </div>
            @isset($actions)
                <div class="cx-card-actions">{{ $actions }}</div>
            @endisset
        </header>
    @endif

    @if($flush)
        {{ $slot }}
    @else
        <div class="cx-card-body">{{ $slot }}</div>
    @endif
</section>
