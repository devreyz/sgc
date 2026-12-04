@props(['panel', 'label', 'icon'])

<div {{ $attributes->class(['home-disclosure']) }}>
    <button type="button" class="home-disclosure-toggle" data-home-disclosure aria-expanded="false" aria-controls="{{ $panel }}">
        <i class="ph-duotone {{ $icon }}" aria-hidden="true"></i>
        <span>{{ $label }}</span>
        <i class="ph ph-caret-down" aria-hidden="true"></i>
    </button>
    <div class="home-disclosure-content" id="{{ $panel }}" hidden>{{ $slot }}</div>
</div>
