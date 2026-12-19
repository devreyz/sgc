@props(['compact' => false, 'variant' => 'campo', 'decorative' => false])
@php
    $symbol = $compact ? 'si' : 'sinorb';
    $tone = in_array($variant, ['campo','noturno','uma-cor','branco','preto'], true) ? $variant : 'campo';
@endphp
<img src="{{ asset("assets/sinorb/{$symbol}-{$tone}.svg") }}"
    alt="{{ $decorative ? '' : config('brand.name') }}" {{ $attributes }}>
