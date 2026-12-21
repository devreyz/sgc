@props(['target','label'])
<div class="quick-tools" hidden data-quick-filter="{{ $target }}">
    <input type="search" autocomplete="off" aria-label="{{ $label }}" placeholder="{{ $label }}" class="campo-filter" aria-controls="{{ $target }}">
    <span role="status"></span>
</div>
