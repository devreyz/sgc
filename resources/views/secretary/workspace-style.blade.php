<style>
    .secretary-workspace {
        --secretary-ink: var(--ui-color-text, var(--color-text));
        --secretary-muted: var(--ui-color-text-muted, var(--color-text-secondary));
        --secretary-line: var(--ui-color-border, var(--color-border));
        --secretary-surface: var(--ui-color-surface, var(--color-surface));
        --secretary-soft: var(--ui-color-bg, var(--color-bg));
        --secretary-action: var(--ui-color-primary-strong, #214d3a);
        color: var(--secretary-ink);
    }
    .secretary-workspace .secretary-panel {
        border: 1px solid var(--secretary-line);
        border-radius: 15px;
        background: var(--secretary-surface);
        box-shadow: 0 2px 12px #12261b08;
    }
    .secretary-workspace .secretary-heading {
        display: flex;
        align-items: center;
        gap: .8rem;
        padding: clamp(.8rem, 2vw, 1.2rem);
    }
    .secretary-heading h1 { margin: 0; line-height: 1.2; font-size: clamp(1.05rem, 2vw, 1.35rem); font-weight: 780; }
    .secretary-heading p { margin: .25rem 0 0; color: var(--secretary-muted); font-size: .82rem; }
    .secretary-heading .secretary-heading-icon {
        display: grid;
        flex: 0 0 42px;
        height: 42px;
        place-items: center;
        border: 1px solid var(--secretary-line);
        border-radius: 11px;
        background: var(--secretary-soft);
        color: var(--secretary-ink);
        font-size: 1.15rem;
    }
    .secretary-heading .secretary-heading-main { min-width: 0; flex: 1; }
    .secretary-workspace .secretary-control {
        width: 100%;
        min-height: 44px;
        padding: .55rem .7rem;
        border: 1px solid var(--secretary-line);
        border-radius: 10px;
        background: var(--secretary-soft);
        color: inherit;
        font: inherit;
    }
    .secretary-control:focus-visible,.secretary-workspace :is(a, button):focus-visible { outline: 2px solid var(--ui-color-focus, #638b74); outline-offset: 1px; }
    .secretary-workspace .secretary-action {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: .4rem;
        min-height: 40px;
        padding: .45rem .75rem;
        border: 1px solid var(--secretary-line);
        border-radius: 10px;
        background: var(--secretary-soft);
        color: inherit;
        font-size: .79rem;
        font-weight: 720;
    }
    .secretary-workspace .secretary-action[aria-current], .secretary-workspace .secretary-action--primary {
        background: var(--sgc-accent, #cfe866);
        border-color: transparent;
        color: #20351f;
    }
    @media (prefers-reduced-motion:no-preference) {
        .secretary-action { transition: background-color .15s ease, border-color .15s ease; }
        .secretary-workspace dialog[open] { animation: secretary-dialog-in .17s ease-out; }
        @keyframes secretary-dialog-in { from { opacity:0; transform:translateY(8px) } to { opacity:1; transform:none } }
    }
</style>
