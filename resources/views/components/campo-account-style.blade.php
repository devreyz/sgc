@once
@push('styles')
<style>
    .campo-account {
        --account-rail: var(--sgc-rail, #214836);
        --account-accent: var(--sgc-accent, #dff18f);
        --account-on-accent: var(--sgc-on-accent, #1e3223);
    }
    .campo-account .campo-account-heading {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr);
        align-items: center;
        gap: .8rem;
        min-width: 0;
        min-height: 6.3rem;
        padding: clamp(.85rem, 3vw, 1.25rem);
        border: 1px solid var(--sgc-rail-divider, transparent);
        border-radius: 16px;
        background: var(--account-rail);
        box-shadow: none;
    }
    .campo-account .campo-account-heading h1 {
        margin: 0;
        color: var(--sgc-rail-text, #f5f9ee);
        font-size: clamp(1.2rem, 4vw, 1.65rem);
        font-weight: 780;
        line-height: 1.2;
        overflow-wrap: anywhere;
    }
    .campo-account .campo-account-heading p {
        margin: .25rem 0 0;
        color: var(--sgc-rail-muted, #c8d9ca);
        font-size: .83rem;
        white-space: normal;
        overflow-wrap: anywhere;
    }
    .campo-account .campo-account-heading .campo-account-mark,
    .campo-account :is(.profile-card-icon, .section-icon, .summary-icon) {
        display: grid;
        flex: 0 0 auto;
        place-items: center;
        width: 2.45rem;
        height: 2.45rem;
        border-radius: 10px;
        border-color: transparent;
        background: var(--account-accent);
        color: var(--account-on-accent);
        font-size: 1.22rem;
    }
    .campo-account :is(.profile-card-head, .section-head) {
        background: var(--ui-color-surface);
    }
    .campo-account :is(.profile-button, .btn):not(.secondary, .danger) {
        min-height: 44px;
        background: var(--account-accent);
        color: var(--account-on-accent);
        border-color: transparent;
        box-shadow: none;
    }
    .campo-account :is(.profile-button, .btn):not(.secondary, .danger):is(:hover, :focus-visible):not(:disabled) {
        background: var(--sgc-accent-hover, var(--account-accent));
        color: var(--account-on-accent);
        border-color: transparent;
    }
    .campo-account :is(a, button, input, select):focus-visible {
        outline: 2px solid var(--ui-color-focus);
        outline-offset: 2px;
    }
</style>
@endpush
@endonce
