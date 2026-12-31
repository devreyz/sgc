@props([
    'title',
    'text' => null,
    'icon' => 'folder-dashed',
])

<div {{ $attributes->merge(['class' => 'cx-empty']) }}>
    <span class="cx-empty-icon" aria-hidden="true">
        <i class="ph-duotone ph-{{ $icon }}"></i>
    </span>
    <strong>{{ $title }}</strong>
    @if($text)<span>{{ $text }}</span>@endif
    @isset($actions)
        <div class="cx-empty-actions">{{ $actions }}</div>
    @endisset
</div>
