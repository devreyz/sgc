@props([
    'tone' => 'neutral',
    'dot' => false,
    'lg' => false,
])

<span {{ $attributes->class(['cx-pill', 'cx-tone-'.$tone, 'cx-pill--dot' => $dot, 'cx-pill--lg' => $lg]) }}>
    {{ $slot }}
</span>
