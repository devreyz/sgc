@props([
    'id',
    'title',
    'subtitle' => null,
    'icon' => null,
    'variant' => 'sheet',
    'size' => 'md',
    'staticBackdrop' => false,
])

@php
    $titleId = $id . '-title';
    $sizeClass = match ($size) {
        'sm' => 'is-sm',
        'lg' => 'is-lg',
        'xl' => 'is-xl',
        default => 'is-md',
    };
    $isSheet = $variant === 'sheet';
@endphp

<div
    id="{{ $id }}"
    class="campo-overlay {{ $isSheet ? 'is-sheet' : 'is-modal' }}"
    role="dialog"
    aria-modal="true"
    aria-labelledby="{{ $titleId }}"
    aria-hidden="true"
    data-campo-modal
    @if($staticBackdrop) data-static-backdrop="true" @endif
    hidden
    {{ $attributes }}
>
    <div class="campo-modal-card {{ $isSheet ? 'campo-sheet' : '' }} {{ $sizeClass }}">
        @if($isSheet)
            <div class="campo-modal-grip" aria-hidden="true"></div>
        @endif

        <header class="campo-modal-head">
            <div class="campo-modal-head-main">
                @if($icon)
                    <span class="campo-modal-icon" aria-hidden="true">
                        <i class="ph {{ $icon }}"></i>
                    </span>
                @endif
                <div class="campo-modal-heading">
                    <h2 id="{{ $titleId }}" class="campo-modal-title">{{ $title }}</h2>
                    @if($subtitle)
                        <p class="campo-modal-subtitle">{{ $subtitle }}</p>
                    @endif
                </div>
            </div>

            <button
                type="button"
                class="campo-modal-close"
                data-campo-modal-close
                data-back-close
                aria-label="Fechar {{ $title }}"
            >
                <i class="ph ph-x" aria-hidden="true"></i>
            </button>
        </header>

        <div class="campo-modal-body">
            {{ $slot }}
        </div>

        @isset($footer)
            <footer class="campo-modal-foot">
                {{ $footer }}
            </footer>
        @endisset
    </div>
</div>
