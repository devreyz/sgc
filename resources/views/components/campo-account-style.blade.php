@once
@push('styles')
<style>
    /* Sinorb Campo + Esmeralda — Conta, Perfil, Avisos, Segurança, Carteira e Drive */
    .campo-account {
        --account-hero: var(--theme-gradient-hero, var(--ui-color-primary));
        --account-hero-ink: var(--theme-hero-text, var(--ui-color-surface));
        --account-brand: var(--theme-gradient-brand, var(--ui-color-primary));
        --account-on-brand: var(--theme-on-emerald, var(--ui-color-surface));
        --account-accent: var(--theme-accent, var(--ui-color-accent));
    }
    .campo-account .campo-account-heading {
        position: relative;
        overflow: hidden;
        display: grid;
        grid-template-columns: auto minmax(0, 1fr);
        align-items: center;
        gap: .9rem;
        min-width: 0;
        min-height: 6.4rem;
        padding: clamp(1rem, 3vw, 1.45rem);
        border: 1px solid color-mix(in srgb, var(--account-accent) 18%, transparent);
        border-radius: var(--ui-radius-hero, 1.5rem);
        background: var(--account-hero);
        box-shadow: var(--ui-shadow-primary, var(--ui-shadow-sm));
    }
    .campo-account .campo-account-heading::after {
        content: "";
        position: absolute;
        right: -50px;
        top: -50px;
        width: 190px;
        height: 190px;
        border-radius: 999px;
        border: 28px solid color-mix(in srgb, var(--account-hero-ink) 5%, transparent);
        pointer-events: none;
    }
    .campo-account .campo-account-heading h1 {
        margin: 0;
        color: var(--account-hero-ink);
        font-size: clamp(1.2rem, 4vw, 1.68rem);
        font-weight: 800;
        letter-spacing: -.03em;
        line-height: 1.18;
        overflow-wrap: anywhere;
    }
    .campo-account .campo-account-heading p {
        margin: .28rem 0 0;
        color: color-mix(in srgb, var(--account-hero-ink) 78%, transparent);
        font-size: .84rem;
        white-space: normal;
        overflow-wrap: anywhere;
    }
    .campo-account .campo-account-heading .campo-account-mark {
        display: grid;
        flex: 0 0 auto;
        place-items: center;
        width: 2.75rem;
        height: 2.75rem;
        border-radius: 14px;
        border: 1px solid color-mix(in srgb, var(--account-hero-ink) 16%, transparent);
        background: color-mix(in srgb, var(--account-hero-ink) 14%, transparent);
        color: var(--account-accent);
        font-size: 1.3rem;
    }
    .campo-account :is(.profile-card-icon, .section-icon, .summary-icon) {
        display: grid;
        flex: 0 0 auto;
        place-items: center;
        width: 2.5rem;
        height: 2.5rem;
        border-radius: 12px;
        border-color: transparent;
        background: var(--ui-color-brand-soft, var(--ui-color-primary-soft));
        color: var(--ui-color-primary);
        font-size: 1.22rem;
    }
    .campo-account :is(.profile-card-head, .section-head) {
        background: var(--ui-color-surface);
        border-color: var(--ui-color-border);
    }
    .campo-account :is(.profile-button, .btn):not(.secondary, .danger) {
        min-height: 44px;
        border-radius: var(--ui-radius-control, 12px);
        background: var(--account-brand);
        color: var(--account-on-brand);
        border-color: transparent;
        box-shadow: var(--ui-shadow-primary, none);
        font-weight: 700;
    }
    .campo-account :is(.profile-button, .btn):not(.secondary, .danger):is(:hover, :focus-visible):not(:disabled) {
        filter: brightness(1.06);
        background: var(--account-brand);
        color: var(--account-on-brand);
        border-color: transparent;
    }
    .campo-account :is(a, button, input, select):focus-visible {
        outline: 2px solid var(--ui-color-focus-ring, var(--ui-color-primary));
        outline-offset: 2px;
    }
    @media (max-width: 767px) {
        .campo-account { padding-bottom: calc(6.5rem + env(safe-area-inset-bottom)); }
    }
</style>
@endpush
@endonce
