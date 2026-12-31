@props([
    'title',
    'meta' => null,
    'icon' => null,
    'tone' => 'emerald',
    'href' => null,
    'unread' => false,
])

@if($href)
    <a href="{{ $href }}" {{ $attributes->class(['cx-row', 'cx-tone-'.$tone, 'is-unread' => $unread]) }}>
@else
    <div {{ $attributes->class(['cx-row', 'cx-tone-'.$tone, 'is-unread' => $unread]) }}>
@endif
    @if($icon)
        <span class="cx-row-icon" aria-hidden="true">
            <i class="ph-duotone ph-{{ $icon }}"></i>
        </span>
    @endif
    <div class="cx-row-copy">
        <strong>{{ $title }}</strong>
        @if($meta)<small>{{ $meta }}</small>@endif
    </div>
    @if(trim($slot) !== '')
        <div class="cx-row-aside">{{ $slot }}</div>
    @endif
    @if($href)
        <i class="ph ph-caret-right cx-row-arrow" aria-hidden="true"></i>
    @endif
@if($href)
    </a>
@else
    </div>
@endif
