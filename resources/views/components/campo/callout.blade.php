@props([
    'title',
    'text' => null,
    'icon' => 'info',
    'tone' => 'emerald',
])

<div {{ $attributes->merge(['class' => 'cx-callout cx-tone-'.$tone]) }}>
    <span class="cx-callout-icon" aria-hidden="true">
        <i class="ph-duotone ph-{{ $icon }}"></i>
    </span>
    <div class="cx-callout-copy">
        <strong>{{ $title }}</strong>
        @if($text)<span>{{ $text }}</span>@endif
        @if(trim($slot) !== '')<span>{{ $slot }}</span>@endif
    </div>
    @isset($actions)
        <div class="cx-callout-actions">{{ $actions }}</div>
    @endisset
</div>
