@props([
    'title',
    'description' => null,
    'icon' => 'folder-open',
])

<div {{ $attributes->merge(['class' => 'sgc-empty']) }}>
    <span class="sgc-empty__icon" aria-hidden="true">
        <i class="ph-duotone ph-{{ $icon }}"></i>
    </span>
    <h3 class="sgc-empty__title">{{ $title }}</h3>
    @if($description)
        <p class="sgc-empty__text">{{ $description }}</p>
    @endif
    @isset($action)
        <div class="mt-2">{{ $action }}</div>
    @endisset
</div>
