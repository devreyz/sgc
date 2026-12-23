@props([
    'title' => null,
    'subtitle' => null,
    'icon' => null,
    'tone' => 'primary',
    'count' => null,
    'flush' => false,
])

<section {{ $attributes->merge(['class' => 'sgc-section']) }}>
    @if($title || $icon || isset($actions) || $count !== null)
        <header class="sgc-section__head" data-tone="{{ $tone }}">
            <div class="sgc-section__title-wrap">
                @if($icon)
                    <span class="sgc-section__icon" aria-hidden="true">
                        <i class="ph-duotone ph-{{ $icon }}"></i>
                    </span>
                @endif
                <div class="sgc-section__copy">
                    @if($title)
                        <h2>{{ $title }}</h2>
                    @endif
                    @if($subtitle)
                        <p>{{ $subtitle }}</p>
                    @endif
                </div>
            </div>

            <div class="sgc-section__actions">
                @if($count !== null)
                    <span class="sgc-section__count">{{ $count }}</span>
                @endif
                @isset($actions)
                    {{ $actions }}
                @endisset
            </div>
        </header>
    @endif

    <div @class(['sgc-section__body', 'sgc-section__body--flush' => $flush])>
        {{ $slot }}
    </div>

    @isset($footer)
        <footer class="sgc-section__footer">{{ $footer }}</footer>
    @endisset
</section>
