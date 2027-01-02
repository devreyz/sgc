<style>
    /* Sinorb Campo + Esmeralda — Portal Financeiro (100% variáveis globais, claro + escuro) */
    .fin-shell {
        width: 100%;
        max-width: var(--app-workspace-max, 1760px);
        margin: 0 auto;
        display: grid;
        gap: 1.15rem;
        color: var(--ui-color-text);
    }
    .fin-head {
        position: relative;
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 1rem;
        flex-wrap: wrap;
        padding: clamp(1.15rem, 2.6vw, 1.55rem);
        border: 1px solid rgb(255 255 255 / 0.14);
        border-radius: var(--ui-radius-hero, 1.45rem);
        background:
            radial-gradient(circle at 92% -12%, color-mix(in srgb, var(--theme-accent, #cfe866) 22%, transparent) 0%, transparent 48%),
            var(--theme-gradient-hero, linear-gradient(135deg, #173d32 0%, #0f2f25 100%));
        box-shadow: 0 14px 32px rgba(15, 47, 37, 0.16);
        color: var(--theme-hero-text, #f6faef);
    }
    .fin-head h1 {
        margin: 0;
        font-size: clamp(1.35rem, 2.4vw, 1.85rem);
        font-weight: 820;
        letter-spacing: -.03em;
        line-height: 1.16;
        color: var(--theme-hero-text, #f6faef);
    }
    .fin-head p {
        margin: .28rem 0 0;
        color: color-mix(in srgb, var(--theme-hero-text, #f6faef) 82%, transparent);
        font-size: .9rem;
    }
    .fin-head .fin-btn:not(.fin-btn-primary) {
        background: rgb(255 255 255 / 0.13);
        border-color: rgb(255 255 255 / 0.24);
        color: var(--theme-hero-text, #f6faef);
    }
    .fin-head .fin-btn:not(.fin-btn-primary):hover:not(:disabled) {
        background: rgb(255 255 255 / 0.22);
        border-color: color-mix(in srgb, var(--theme-accent, #cfe866) 60%, transparent);
        color: #ffffff;
    }
    .fin-head .fin-btn-primary {
        background: var(--theme-accent, #cfe866);
        border-color: transparent;
        color: var(--theme-on-accent, #133126);
        box-shadow: 0 8px 18px rgba(0, 0, 0, 0.18);
        font-weight: 800;
    }
    .fin-head .fin-btn-primary:hover:not(:disabled) {
        background: var(--theme-accent, #cfe866);
        color: var(--theme-on-accent, #133126);
        filter: brightness(1.05);
    }
    .fin-actions {
        display: flex;
        gap: .55rem;
        align-items: center;
        flex-wrap: wrap;
    }
    .fin-btn {
        min-height: 42px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: .45rem;
        padding: .58rem .95rem;
        border: 1px solid var(--ui-color-border-strong, var(--ui-color-border));
        border-radius: var(--ui-radius-control, 12px);
        background: var(--ui-color-surface);
        color: var(--ui-color-text);
        font-size: .82rem;
        font-weight: 700;
        text-decoration: none;
        cursor: pointer;
        transition: background .15s, border-color .15s, color .15s, filter .15s, transform .15s;
    }
    .fin-btn:hover:not(:disabled) {
        border-color: var(--ui-color-primary);
        background: var(--ui-color-surface-soft);
        color: var(--ui-color-primary);
    }
    .fin-btn svg { width: 17px; height: 17px; }
    .fin-btn-primary {
        border-color: transparent;
        background: var(--theme-gradient-brand, var(--ui-color-primary));
        color: var(--theme-on-emerald, var(--ui-color-surface));
        box-shadow: var(--ui-shadow-primary, none);
    }
    .fin-btn-primary:hover:not(:disabled) {
        filter: brightness(1.06);
        background: var(--theme-gradient-brand, var(--ui-color-primary));
        color: var(--theme-on-emerald, var(--ui-color-surface));
        transform: translateY(-1px);
    }
    .fin-btn-danger {
        border-color: var(--ui-color-danger-border, var(--ui-color-danger));
        color: var(--ui-color-danger-strong, var(--ui-color-danger));
        background: var(--ui-color-danger-soft);
    }
    .fin-btn-danger:hover:not(:disabled) {
        border-color: var(--ui-color-danger);
        background: color-mix(in srgb, var(--ui-color-danger) 14%, var(--ui-color-surface));
        color: var(--ui-color-danger-strong, var(--ui-color-danger));
    }
    .fin-btn:disabled { opacity: .55; cursor: not-allowed; }
    .fin-grid {
        display: grid;
        grid-template-columns: repeat(12, minmax(0, 1fr));
        gap: .9rem;
    }
    .fin-card {
        grid-column: span 12;
        min-width: 0;
        padding: 1.15rem 1.25rem;
        border: 1px solid var(--ui-color-border);
        border-radius: var(--ui-radius-card, 1.25rem);
        background: var(--ui-color-surface);
        box-shadow: var(--ui-shadow-sm);
    }
    .fin-main { grid-column: span 7; }
    .fin-side { grid-column: span 5; }
    .fin-stat { grid-column: span 3; }
    .fin-stat span {
        display: block;
        color: var(--ui-color-text-secondary);
        font-size: .74rem;
        font-weight: 700;
    }
    .fin-stat strong {
        display: block;
        margin-top: .35rem;
        font-size: 1.32rem;
        font-weight: 800;
        letter-spacing: -.03em;
        font-variant-numeric: tabular-nums;
        color: var(--ui-color-text);
    }
    .fin-stat small {
        display: block;
        margin-top: .18rem;
        color: var(--ui-color-text-muted);
        font-size: .72rem;
    }
    .fin-section-title {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: .7rem;
        margin: 0 0 .85rem;
    }
    .fin-section-title h2 {
        margin: 0;
        font-size: 1rem;
        font-weight: 800;
        letter-spacing: -.015em;
        color: var(--ui-color-text);
    }
    .fin-section-title a {
        font-size: .78rem;
        color: var(--ui-color-primary);
        font-weight: 750;
        text-decoration: none;
    }
    .fin-section-title a:hover { text-decoration: underline; }
    .fin-tool-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: .65rem;
    }
    .fin-tool {
        display: flex;
        align-items: center;
        gap: .75rem;
        min-width: 0;
        padding: .85rem;
        border: 1px solid var(--ui-color-border);
        border-radius: var(--ui-radius-card, 1rem);
        background: var(--ui-color-surface);
        color: var(--ui-color-text);
        text-decoration: none;
        transition: border-color .15s, background .15s, transform .15s;
    }
    .fin-tool:hover {
        border-color: var(--ui-color-primary);
        background: var(--ui-color-surface-soft);
        transform: translateY(-1px);
    }
    .fin-tool-icon {
        width: 40px;
        height: 40px;
        display: grid;
        place-items: center;
        flex: 0 0 auto;
        border-radius: 12px;
        background: var(--ui-color-brand-soft, var(--ui-color-primary-soft));
        color: var(--ui-color-primary);
    }
    .fin-tool-icon svg { width: 19px; height: 19px; }
    .fin-tool strong, .fin-tool span {
        display: block;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .fin-tool strong { font-size: .82rem; font-weight: 750; color: var(--ui-color-text); }
    .fin-tool span { margin-top: .14rem; color: var(--ui-color-text-muted); font-size: .72rem; }
    .fin-table-wrap {
        overflow: auto;
        border: 1px solid var(--ui-color-border);
        border-radius: var(--ui-radius-card, 1rem);
        background: var(--ui-color-surface);
    }
    .fin-table {
        width: 100%;
        border-collapse: collapse;
        font-size: .8rem;
    }
    .fin-table th, .fin-table td {
        padding: .72rem .8rem;
        border-bottom: 1px solid var(--ui-color-border);
        text-align: left;
        vertical-align: middle;
        white-space: nowrap;
        color: var(--ui-color-text);
    }
    .fin-table th {
        background: var(--ui-color-table-head, var(--ui-color-surface-soft));
        font-size: .7rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: .04em;
        color: var(--ui-color-text-secondary);
    }
    .fin-table tbody tr:hover {
        background: var(--ui-color-row-hover, var(--ui-color-surface-soft));
    }
    .fin-table tr:last-child td { border-bottom: 0; }
    .fin-money { font-weight: 800; font-variant-numeric: tabular-nums; }
    .fin-income { color: var(--ui-color-success-strong, var(--ui-color-success)); }
    .fin-expense { color: var(--ui-color-danger-strong, var(--ui-color-danger)); }
    .fin-badge {
        display: inline-flex;
        align-items: center;
        padding: .24rem .58rem;
        border: 1px solid var(--ui-color-border);
        border-radius: 999px;
        font-size: .68rem;
        font-weight: 750;
        background: var(--ui-color-surface-soft);
        color: var(--ui-color-text-secondary);
    }
    .fin-badge-issued {
        color: var(--ui-color-success-strong, var(--ui-color-success));
        border-color: var(--ui-color-success-border, transparent);
        background: var(--ui-color-success-soft);
    }
    .fin-badge-cancelled {
        color: var(--ui-color-danger-strong, var(--ui-color-danger));
        border-color: var(--ui-color-danger-border, transparent);
        background: var(--ui-color-danger-soft);
    }
    .fin-filter {
        display: grid;
        grid-template-columns: minmax(180px, 2fr) repeat(3, minmax(130px, 1fr)) auto;
        gap: .6rem;
        align-items: end;
    }
    .fin-field { display: grid; gap: .34rem; min-width: 0; }
    .fin-field label, .fin-label {
        font-size: .72rem;
        font-weight: 750;
        color: var(--ui-color-text-secondary);
    }
    .fin-input, .fin-select, .fin-textarea {
        width: 100%;
        min-height: 44px;
        padding: .58rem .75rem;
        border: 1px solid var(--ui-color-border-strong, var(--ui-color-border));
        border-radius: var(--ui-radius-control, 12px);
        background: var(--ui-color-surface);
        color: var(--ui-color-text);
        font: inherit;
        font-size: .88rem;
        transition: border-color .15s, box-shadow .15s;
    }
    .fin-textarea { min-height: 82px; resize: vertical; }
    .fin-input:focus, .fin-select:focus, .fin-textarea:focus {
        outline: none;
        border-color: var(--ui-color-primary);
        box-shadow: 0 0 0 3px color-mix(in srgb, var(--ui-color-primary) 16%, transparent);
    }
    .fin-form-grid {
        display: grid;
        grid-template-columns: repeat(12, minmax(0, 1fr));
        gap: .75rem;
    }
    .fin-col-3 { grid-column: span 3; }
    .fin-col-4 { grid-column: span 4; }
    .fin-col-6 { grid-column: span 6; }
    .fin-col-8 { grid-column: span 8; }
    .fin-col-12 { grid-column: span 12; }
    .fin-error {
        color: var(--ui-color-danger-strong, var(--ui-color-danger));
        font-size: .72rem;
        font-weight: 600;
    }
    .fin-alert {
        padding: .82rem .95rem;
        border: 1px solid var(--ui-color-success-border, var(--ui-color-border));
        border-left: 3px solid var(--ui-color-success, var(--ui-color-primary));
        border-radius: var(--ui-radius-control, 12px);
        background: var(--ui-color-success-soft);
        color: var(--ui-color-success-strong, var(--ui-color-text));
        font-size: .82rem;
    }
    .fin-alert-error {
        border-color: var(--ui-color-danger-border, var(--ui-color-danger));
        border-left-color: var(--ui-color-danger);
        background: var(--ui-color-danger-soft);
        color: var(--ui-color-danger-strong, var(--ui-color-danger));
    }
    .fin-item {
        display: grid;
        grid-template-columns: minmax(180px, 4fr) minmax(90px, 1fr) minmax(80px, 1fr) minmax(120px, 1.4fr) minmax(120px, 1.4fr) 44px;
        gap: .55rem;
        align-items: end;
        padding: .75rem 0;
        border-bottom: 1px solid var(--ui-color-border);
    }
    .fin-item:last-child { border-bottom: 0; }
    .fin-item-total {
        min-height: 44px;
        display: flex;
        align-items: center;
        font-weight: 800;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
        color: var(--ui-color-text);
    }
    .fin-icon-btn {
        width: 42px;
        height: 42px;
        display: grid;
        place-items: center;
        border: 1px solid var(--ui-color-danger-border, var(--ui-color-border));
        border-radius: var(--ui-radius-control, 12px);
        background: var(--ui-color-danger-soft);
        color: var(--ui-color-danger-strong, var(--ui-color-danger));
        cursor: pointer;
    }
    .fin-icon-btn svg { width: 17px; height: 17px; }
    .fin-total {
        display: flex;
        justify-content: flex-end;
        align-items: baseline;
        gap: .75rem;
        padding-top: .85rem;
    }
    .fin-total span { font-size: .78rem; color: var(--ui-color-text-secondary); }
    .fin-total strong { font-size: 1.42rem; font-weight: 800; font-variant-numeric: tabular-nums; color: var(--ui-color-text); }
    .fin-detail-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: .75rem;
    }
    .fin-detail {
        padding: .85rem;
        border: 1px solid var(--ui-color-border);
        border-radius: var(--ui-radius-control, 12px);
        background: var(--ui-color-surface-soft);
    }
    .fin-detail span {
        display: block;
        font-size: .68rem;
        color: var(--ui-color-text-secondary);
        font-weight: 700;
    }
    .fin-detail strong {
        display: block;
        margin-top: .22rem;
        font-size: .84rem;
        overflow-wrap: anywhere;
        color: var(--ui-color-text);
    }
    .fin-empty {
        padding: 1.8rem;
        text-align: center;
        color: var(--ui-color-text-muted);
        font-size: .84rem;
    }
    .fin-pagination { margin-top: .85rem; }
    .fin-danger-box {
        border-color: var(--ui-color-danger-border, var(--ui-color-danger));
        background: var(--ui-color-danger-soft);
    }
    @media (max-width: 900px) {
        .fin-main, .fin-side { grid-column: span 12; }
        .fin-stat { grid-column: span 6; }
        .fin-tool-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .fin-filter { grid-template-columns: 1fr 1fr; }
        .fin-filter .fin-search { grid-column: 1 / -1; }
        .fin-col-3, .fin-col-4 { grid-column: span 6; }
        .fin-item { grid-template-columns: 2fr 1fr 1fr; }
        .fin-item .fin-reference { grid-column: 1 / 3; }
        .fin-item-total { justify-content: flex-end; }
        .fin-detail-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 767px) {
        .fin-shell { padding-bottom: calc(6.5rem + env(safe-area-inset-bottom)); }
    }
    @media (max-width: 600px) {
        .fin-shell { gap: .75rem; }
        .fin-head { align-items: stretch; padding: 1rem; }
        .fin-head .fin-actions { width: 100%; }
        .fin-head .fin-btn { flex: 1; }
        .fin-stat { grid-column: span 6; padding: .9rem; }
        .fin-stat strong { font-size: 1.05rem; }
        .fin-tool-grid { grid-template-columns: 1fr; }
        .fin-filter { grid-template-columns: 1fr; }
        .fin-filter .fin-search { grid-column: auto; }
        .fin-col-3, .fin-col-4, .fin-col-6, .fin-col-8 { grid-column: span 12; }
        .fin-item { grid-template-columns: 1fr 1fr; padding: .85rem 0; }
        .fin-item .fin-description, .fin-item .fin-reference { grid-column: 1 / -1; }
        .fin-item-total { justify-content: flex-start; }
        .fin-detail-grid { grid-template-columns: 1fr; }
        .fin-table th, .fin-table td { padding: .62rem .68rem; }
        .fin-actions .fin-btn { flex: 1; }
    }
    .fin-dialog {
        width: min(92vw, 520px);
        max-height: 90dvh;
        border: 1px solid var(--ui-color-border);
        border-radius: var(--ui-radius-card);
        padding: 0;
        background: var(--ui-color-surface);
        color: var(--ui-color-text);
        overflow-wrap: anywhere;
    }
    .fin-dialog::backdrop { background: rgb(7 24 17 / .5); }
    .fin-actions .fin-btn { min-width: 0; max-width: 100%; white-space: normal; overflow-wrap: anywhere; text-align: center; }
    .fin-field { min-width: 0; }
</style>
