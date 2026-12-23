@props([
    'variant' => 'secondary',
    'size' => 'md',
    'href' => null,
    'icon' => null,
    'iconEnd' => null,
    'type' => 'button',
    'block' => false,
])

@php
    $classes = trim(implode(' ', array_filter([
        'sgc-btn',
        match ($variant) {
            'primary' => 'sgc-btn--primary',
            'accent' => 'sgc-btn--accent',
            'danger' => 'sgc-btn--danger',
            'ghost' => 'sgc-btn--ghost',
            default => '',
        },
        match ($size) {
            'sm' => 'sgc-btn--sm',
            'lg' => 'sgc-btn--lg',
            default => '',
        },
        $block ? 'sgc-btn--block' : '',
    ])));
@endphp

@if($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if($icon)
            <i class="ph ph-{{ $icon }}" aria-hidden="true"></i>
        @endif
        <span>{{ $slot }}</span>
        @if($iconEnd)
            <i class="ph ph-{{ $iconEnd }}" aria-hidden="true"></i>
        @endif
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if($icon)
            <i class="ph ph-{{ $icon }}" aria-hidden="true"></i>
        @endif
        <span>{{ $slot }}</span>
        @if($iconEnd)
            <i class="ph ph-{{ $iconEnd }}" aria-hidden="true"></i>
        @endif
    </button>
@endif
