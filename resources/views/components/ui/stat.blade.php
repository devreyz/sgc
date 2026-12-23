@props([
    'label',
    'value',
    'icon' => null,
    'tone' => 'primary',
    'hint' => null,
])

<div {{ $attributes->merge(['class' => 'sgc-stat']) }} data-tone="{{ $tone }}">
    @if($icon)
        <span class="sgc-stat__icon" aria-hidden="true">
            <i class="ph-duotone ph-{{ $icon }}"></i>
        </span>
    @endif
    <div class="sgc-stat__copy">
        <span class="sgc-stat__label">{{ $label }}</span>
        <strong class="sgc-stat__value">{{ $value }}</strong>
        @if($hint)
            <span class="sgc-stat__hint">{{ $hint }}</span>
        @endif
    </div>
</div>
