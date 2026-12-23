@props([
    'tone' => 'neutral',
    'icon' => null,
    'dot' => false,
])

<span {{ $attributes->class(['sgc-badge', 'sgc-badge--dot' => $dot]) }} data-tone="{{ $tone }}">
    @if($icon)
        <i class="ph ph-{{ $icon }}" aria-hidden="true"></i>
    @endif
    <span>{{ $slot }}</span>
</span>
