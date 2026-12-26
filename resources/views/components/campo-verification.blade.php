@props(['valid', 'title', 'message'])

@once
    @push('head')
        <style>
            /* Sinorb Campo + Esmeralda — Verificação Pública (100% variáveis globais) */
            .campo-verification {
                position: relative;
                overflow: hidden;
                display: grid;
                justify-items: start;
                gap: .6rem;
                padding: 1.25rem 1.35rem;
                color: var(--theme-hero-text, var(--ui-color-surface));
                border-radius: var(--ui-radius-hero, 1.5rem);
                border: 1px solid color-mix(in srgb, var(--theme-accent, var(--ui-color-accent)) 18%, transparent);
                background: var(--theme-gradient-hero, var(--ui-color-primary));
                box-shadow: var(--ui-shadow-primary, var(--ui-shadow-sm));
            }
            .campo-verification::after {
                content: "";
                position: absolute;
                right: -45px;
                top: -45px;
                width: 170px;
                height: 170px;
                border-radius: 999px;
                border: 24px solid color-mix(in srgb, var(--theme-hero-text, var(--ui-color-surface)) 5%, transparent);
                pointer-events: none;
            }
            .campo-verification .campo-verification-mark {
                position: relative;
                z-index: 1;
                display: grid;
                place-items: center;
                width: 44px;
                height: 44px;
                border-radius: 50%;
                background: var(--theme-accent, var(--ui-color-accent));
                color: var(--theme-on-accent, var(--ui-color-text));
                font-size: 1.45rem;
                font-weight: 800;
            }
            .campo-verification[data-valid="0"] .campo-verification-mark {
                background: var(--ui-color-warning-soft);
                color: var(--ui-color-warning-strong, var(--ui-color-warning));
            }
            .campo-verification h1, .campo-verification p { position: relative; z-index: 1; margin: 0; color: inherit; }
            .campo-verification h1 { font-size: clamp(1.3rem, 4.5vw, 1.65rem); font-weight: 800; letter-spacing: -.025em; line-height: 1.2; }
            .campo-verification p { font-size: .88rem; opacity: .88; }
            .campo-verification-details { display: grid; gap: .6rem; margin: 0; }
            .campo-verification-details > div { padding: .75rem .9rem; border: 1px solid var(--ui-color-border); border-radius: var(--ui-radius-control, 12px); background: var(--ui-color-surface); overflow-wrap: anywhere; }
            .campo-verification-details dt { color: var(--ui-color-text-secondary); font-size: .78rem; }
            .campo-verification-details dd { margin: .1rem 0 0; font-weight: 700; color: var(--ui-color-text); }
        </style>
    @endpush
@endonce

<div class="campo-verification" data-valid="{{ $valid ? '1' : '0' }}">
    <span class="campo-verification-mark" aria-hidden="true">{{ $valid ? '✓' : '!' }}</span>
    <h1>{{ $title }}</h1>
    <p>{{ $message }}</p>
</div>
