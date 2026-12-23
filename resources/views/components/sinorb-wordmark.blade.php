@props(['width' => 104, 'onDark' => false])
@if($onDark)
    <span {{ $attributes->class('sinorb-wordmark sinorb-wordmark--dark') }}><x-sinorb variant="noturno" :width="$width" /></span>
@else
    <span {{ $attributes->class('sinorb-wordmark') }}><x-sinorb class="sinorb-wordmark-light" :width="$width" /><x-sinorb variant="noturno" class="sinorb-wordmark-dark" :width="$width" /></span>
@endif
