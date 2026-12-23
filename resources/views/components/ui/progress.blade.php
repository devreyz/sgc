@props([
    'value' => 0,
    'label' => 'Progresso',
    'tone' => 'primary',
])

@php
    $raw = (float) $value;
    $safe = min(100, max(0, $raw));
@endphp

<div {{ $attributes->merge(['class' => 'sgc-progress']) }} data-tone="{{ $tone }}">
    <div class="sgc-progress__head">
        <span>{{ $label }}</span>
        <strong>{{ number_format($raw, 1, ',', '.') }}%</strong>
    </div>
    <div
        class="sgc-progress__track"
        role="progressbar"
        aria-label="{{ $label }}"
        aria-valuemin="0"
        aria-valuemax="100"
        aria-valuenow="{{ round($safe) }}"
    >
        <div class="sgc-progress__fill" style="width: {{ $safe }}%"></div>
    </div>
</div>
