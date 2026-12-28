@once
@push('styles')
<style>
    /* Aliases leves de compatibilidade para views que ainda usam .campo-account.
       Todos os estilos principais vivem em resources/css/campo-account.css. */
    .campo-account {
        --account-hero: var(--theme-gradient-hero, var(--ui-color-primary));
        --account-hero-ink: var(--theme-hero-text, var(--ui-color-surface));
        --account-brand: var(--theme-gradient-brand, var(--ui-color-primary));
        --account-on-brand: var(--theme-on-emerald, var(--ui-color-surface));
        --account-accent: var(--theme-accent, var(--ui-color-primary));
    }
    .campo-account .campo-account-heading {
        position: relative;
        overflow: hidden;
        display: grid;
        grid-template-columns: auto minmax(0, 1fr);
        align-items: center;
        gap: .9rem;
        min-width: 0;
        min-height: 6rem;
        padding: clamp(1rem, 3vw, 1.45rem);
        border: 1px solid color-mix(in srgb, var(--account-accent) 18%, transparent);
        border-radius: var(--ui-radius-hero, 1.5rem);
        background: var(--account-hero);
        box-shadow: var(--ui-shadow-primary, var(--ui-shadow-sm));
    }
    .campo-account .campo-account-heading h1 {
        margin: 0;
        color: var(--account-hero-ink);
        font-size: clamp(1.25rem, 3.6vw, 1.68rem);
        font-weight: 800;
        letter-spacing: -.03em;
        line-height: 1.2;
    }
    .campo-account .campo-account-heading p {
        margin: .25rem 0 0;
        color: color-mix(in srgb, var(--account-hero-ink) 80%, transparent);
        font-size: .875rem;
    }
    .campo-account .campo-account-heading .campo-account-mark {
        display: grid;
        place-items: center;
        width: 2.9rem;
        height: 2.9rem;
        border-radius: 14px;
        border: 1px solid color-mix(in srgb, var(--account-hero-ink) 16%, transparent);
        background: color-mix(in srgb, var(--account-hero-ink) 12%, transparent);
        color: var(--account-accent);
        font-size: 1.35rem;
    }
</style>
@endpush
@endonce
