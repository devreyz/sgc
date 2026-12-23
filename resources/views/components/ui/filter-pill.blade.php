@props([
    'href',
    'active' => false,
    'icon' => null,
    'count' => null,
])

<a
    href="{{ $href }}"
    {{ $attributes->class(['sgc-filter-pill', 'is-active' => $active]) }}
    @if($active) aria-current="page" @endif
>
    @if($icon)
        <i class="ph ph-{{ $icon }}" aria-hidden="true"></i>
    @endif
    <span>{{ $slot }}</span>
    @if($count !== null)
        <span class="sgc-filter-pill__count">{{ $count }}</span>
    @endif
</a>
