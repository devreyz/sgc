@props([
    'title',
    'subtitle' => null,
    'icon' => 'squares-four',
    'tone' => 'emerald',
    'href' => '#',
    'highlight' => false,
])

<a href="{{ $href }}" {{ $attributes->class(['cx-tile', 'cx-tone-'.$tone, 'is-highlight' => $highlight]) }}>
    <span class="cx-tile-icon" aria-hidden="true">
        <i class="ph-duotone ph-{{ $icon }}"></i>
    </span>
    <span class="cx-tile-copy">
        <strong>{{ $title }}</strong>
        @if($subtitle)<small>{{ $subtitle }}</small>@endif
    </span>
    <i class="ph ph-caret-right cx-row-arrow" aria-hidden="true"></i>
</a>
