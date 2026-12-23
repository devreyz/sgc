@props([
    'title',
    'customer' => null,
    'statusLabel' => null,
    'statusTone' => 'neutral',
    'statusIcon' => null,
    'program' => null,
    'progress' => null,
])

<article {{ $attributes->merge(['class' => 'sgc-project-card']) }} data-tone="{{ $statusTone }}">
    <header class="sgc-project-card__head">
        <div class="sgc-project-card__badges">
            @if($program)
                <x-ui.badge tone="primary" icon="tag">{{ $program }}</x-ui.badge>
            @else
                <span></span>
            @endif

            @if($statusLabel)
                <x-ui.badge :tone="$statusTone" :icon="$statusIcon" :dot="! $statusIcon">{{ $statusLabel }}</x-ui.badge>
            @endif
        </div>

        <div>
            <h2 class="sgc-project-card__title" title="{{ $title }}">{{ $title }}</h2>
            @if($customer)
                <div class="sgc-project-card__customer">
                    <i class="ph ph-buildings" aria-hidden="true"></i>
                    <span>{{ $customer }}</span>
                </div>
            @endif
        </div>
    </header>

    <div class="sgc-project-card__body">
        @isset($meta)
            <div class="sgc-project-card__meta">{{ $meta }}</div>
        @endisset

        @isset($kpis)
            <div class="sgc-project-card__kpis">{{ $kpis }}</div>
        @endisset

        @if($progress !== null && (float) $progress > 0)
            <x-ui.progress :value="$progress" label="Andamento das entregas" :tone="$statusTone" />
        @endif

        {{ $slot }}
    </div>

    @if(isset($secondaryActions) || isset($primaryAction))
        <footer class="sgc-project-card__footer">
            @isset($secondaryActions)
                <div class="sgc-project-card__secondary-actions">{{ $secondaryActions }}</div>
            @endisset

            @isset($primaryAction)
                <div class="sgc-project-card__primary-action">{{ $primaryAction }}</div>
            @endisset
        </footer>
    @endif
</article>
