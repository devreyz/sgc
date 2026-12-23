<style>
    /* Sinorb Campo + Esmeralda — Secretaria (100% variáveis globais, claro + escuro) */
    .secretary-workspace {
        --secretary-ink: var(--ui-color-text);
        --secretary-muted: var(--ui-color-text-secondary);
        --secretary-line: var(--ui-color-border);
        --secretary-surface: var(--ui-color-surface);
        --secretary-soft: var(--ui-color-surface-soft);
        --secretary-action: var(--ui-color-primary);
        color: var(--secretary-ink);
    }
    .secretary-workspace .secretary-panel {
        border: 1px solid var(--secretary-line);
        border-radius: var(--ui-radius-card, 1.25rem);
        background: var(--secretary-surface);
        box-shadow: var(--ui-shadow-sm);
    }
    .secretary-workspace .secretary-heading {
        position: relative;
        overflow: hidden;
        display: flex;
        align-items: center;
        gap: .9rem;
        padding: clamp(1rem, 2.2vw, 1.35rem);
    }
    .secretary-workspace .secretary-heading::before {
        content: "";
        position: absolute;
        inset: 0 0 auto;
        height: 3px;
        background: var(--theme-gradient-accent-bar, var(--ui-color-accent));
    }
    .secretary-heading h1 {
        margin: 0;
        line-height: 1.2;
        font-size: clamp(1.1rem, 2.1vw, 1.45rem);
        font-weight: 800;
        letter-spacing: -.025em;
        color: var(--ui-color-text);
    }
    .secretary-heading p {
        margin: .25rem 0 0;
        color: var(--secretary-muted);
        font-size: .84rem;
    }
    .secretary-heading .secretary-heading-icon {
        display: grid;
        flex: 0 0 44px;
        height: 44px;
        place-items: center;
        border: 1px solid color-mix(in srgb, var(--ui-color-primary) 20%, transparent);
        border-radius: 13px;
        background: var(--ui-color-brand-soft, var(--ui-color-primary-soft));
        color: var(--ui-color-primary);
        font-size: 1.2rem;
    }
    .secretary-heading .secretary-heading-main { min-width: 0; flex: 1; }
    .secretary-workspace .secretary-control {
        width: 100%;
        min-height: 44px;
        padding: .58rem .78rem;
        border: 1px solid var(--ui-color-border-strong, var(--secretary-line));
        border-radius: var(--ui-radius-control, 12px);
        background: var(--secretary-surface);
        color: var(--ui-color-text);
        font: inherit;
    }
    .secretary-workspace .secretary-control:focus {
        border-color: var(--ui-color-primary);
        box-shadow: 0 0 0 3px color-mix(in srgb, var(--ui-color-primary) 16%, transparent);
        outline: none;
    }
    .secretary-control:focus-visible,
    .secretary-workspace :is(a, button):focus-visible {
        outline: 2px solid var(--ui-color-focus-ring, var(--ui-color-primary));
        outline-offset: 2px;
    }
    .secretary-workspace .secretary-action {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: .45rem;
        min-height: 42px;
        padding: .5rem .88rem;
        border: 1px solid var(--ui-color-border-strong, var(--secretary-line));
        border-radius: var(--ui-radius-control, 12px);
        background: var(--secretary-surface);
        color: var(--ui-color-text);
        font-size: .82rem;
        font-weight: 700;
        text-decoration: none;
        cursor: pointer;
    }
    .secretary-workspace .secretary-action:hover {
        background: var(--secretary-soft);
        border-color: var(--ui-color-primary);
        color: var(--ui-color-primary);
    }
    .secretary-workspace .secretary-action[aria-current],
    .secretary-workspace .secretary-action--primary {
        background: var(--theme-gradient-brand, var(--ui-color-primary));
        border-color: transparent;
        color: var(--theme-on-emerald, var(--ui-color-surface));
        box-shadow: var(--ui-shadow-primary, none);
    }
    .secretary-workspace .secretary-action[aria-current]:hover,
    .secretary-workspace .secretary-action--primary:hover {
        filter: brightness(1.06);
        color: var(--theme-on-emerald, var(--ui-color-surface));
    }
    .secretary-workspace dialog {
        margin: auto;
        border: 1px solid var(--ui-color-border);
        border-radius: 22px;
        background: var(--ui-color-surface);
        color: var(--ui-color-text);
        box-shadow: var(--ui-shadow-lg);
        max-height: 90dvh;
        overscroll-behavior: contain;
    }
    .secretary-workspace dialog::backdrop {
        background: var(--ui-color-backdrop, var(--ui-color-overlay));
        backdrop-filter: blur(8px);
        -webkit-backdrop-filter: blur(8px);
    }
    @media (max-width: 767px) {
        .secretary-workspace { padding-bottom: calc(6.5rem + env(safe-area-inset-bottom)); }
    }
    @media (max-width: 640px) {
        .secretary-workspace dialog {
            inset: auto 0 0;
            margin: 0;
            width: 100%;
            max-width: 100%;
            border-radius: 22px 22px 0 0;
            border-bottom: 0;
        }
    }
    @media (prefers-reduced-motion: no-preference) {
        .secretary-action { transition: background-color .15s ease, border-color .15s ease, color .15s ease, filter .15s ease; }
        .secretary-workspace dialog[open] { animation: secretary-dialog-in .18s cubic-bezier(.16, 1, .3, 1); }
        @keyframes secretary-dialog-in { from { opacity: 0; transform: translateY(10px) scale(.98); } to { opacity: 1; transform: none; } }
    }
</style>
