@props([
    'label',
    'value',
    'icon' => null,
    'tone' => 'emerald',
    'hint' => null,
    'href' => null,
])

@if($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => 'cx-stat cx-tone-'.$tone]) }}>
@else
    <div {{ $attributes->merge(['class' => 'cx-stat cx-tone-'.$tone]) }}>
@endif
    @if($icon)
        <span class="cx-stat-icon" aria-hidden="true">
            <i class="ph-duotone ph-{{ $icon }}"></i>
        </span>
    @endif
    <span class="cx-stat-copy">
        <strong class="cx-stat-value">{{ $value }}</strong>
        <span class="cx-stat-label">{{ $label }}</span>
        @if($hint)
            <span class="cx-stat-hint">{{ $hint }}</span>
        @endif
    </span>
@if($href)
    </a>
@else
    </div>
@endif
