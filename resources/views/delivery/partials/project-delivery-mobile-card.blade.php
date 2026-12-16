@php
$distQty = $delivery['distributed_qty'] ?? 0;
$totalQty = $delivery['quantity'];
$distPercent = $totalQty > 0 ? min(round(($distQty / $totalQty) * 100), 100) : 0;
$overDistributed = $distQty > $totalQty;
$distDisplayPercent = $overDistributed ? 100 : $distPercent;
$limit = $delivery['limit'] ?? [];
$associateLimit = $limit['associate_limit'] ?? null;
$associateRemaining = $limit['associate_remaining'] ?? null;
$limitPercent = $limit['associate_percent'] ?? null;
$limitTone = $limitPercent === null
    ? 'slate'
    : ($limitPercent >= 100 ? 'red' : ($limitPercent >= 80 ? 'amber' : 'green'));
$visualStatus = $delivery['status_value'] === 'approved' && $distPercent >= 100 && ! $overDistributed
    ? 'distributed'
    : $delivery['status_value'];
$stateLabel = $overDistributed
    ? 'Distribuicao acima da quantidade registrada'
    : ($delivery['status_value'] === 'approved' && $distPercent >= 100
        ? 'Aprovada e 100% distribuida'
        : ($delivery['status_value'] === 'approved'
            ? 'Aprovada com distribuicao pendente'
            : ($delivery['status_value'] === 'pending' ? 'Pendente de aprovacao' : $delivery['status'])));
if ($overDistributed) {
    $stateIcon = '<i class="ph-duotone ph-warning"></i>';
} elseif (
    $delivery['status_value'] === 'approved'
    && $distPercent >= 100
) {
    $stateIcon = '<i class="ph-duotone ph-check-circle"></i>';
} elseif ($delivery['status_value'] === 'approved') {
    $stateIcon = '<i class="ph-duotone ph-plus-circle"></i>';
} elseif ($delivery['status_value'] === 'pending') {
    $stateIcon = '<i class="ph-duotone ph-clock"></i>';
} else {
    $stateIcon = '<i class="ph-duotone ph-x-circle"></i>';
}
@endphp

@once
<style>
    .delivery-card-v2 {
        --dc-tone: #64748b;
        --dc-soft: var(--ui-color-neutral-soft);
        --dc-border: var(--color-border, #dce7e0);
        --dc-text: var(--color-text, #102018);
        --dc-secondary: var(--color-text-secondary, #52645a);
        --dc-muted: var(--color-text-muted, #809087);
        --dc-surface: var(--color-surface, #fff);
        --dc-bg: var(--color-bg, #f7faf8);

        min-width: 0;
        overflow: hidden;
        border: 1px solid var(--dc-border);
        border-left: 3px solid var(--dc-tone);
        border-radius: 12px;
        background: var(--dc-surface);
        box-shadow: 0 3px 12px rgba(15, 35, 24, .035);
    }

    .delivery-card-v2.status-pending {
        --dc-tone: #c87408;
        --dc-soft: var(--ui-color-warning-soft);
    }

    .delivery-card-v2.status-approved {
        --dc-tone: #2563eb;
        --dc-soft: var(--ui-color-info-soft);
    }

    .delivery-card-v2.status-distributed {
        --dc-tone: #168a4d;
        --dc-soft: var(--ui-color-success-soft);
    }

    .delivery-card-v2.status-rejected {
        --dc-tone: #cf3f3f;
        --dc-soft: var(--ui-color-danger-soft);
    }

    .delivery-card-v2.status-cancelled {
        --dc-tone: #64748b;
        --dc-soft: var(--ui-color-neutral-soft);
    }

    .delivery-card-v2 *,
    .delivery-card-v2 *::before,
    .delivery-card-v2 *::after {
        box-sizing: border-box;
    }

    .delivery-card-v2 .dc-head {
        display: grid;
        min-width: 0;
        grid-template-columns: minmax(0, 1fr) auto;
        gap: .55rem;
        align-items: start;
        padding: .62rem .68rem .56rem;
        border-bottom: 1px solid color-mix(in srgb, var(--dc-tone) 10%, var(--dc-border));
        background:
            radial-gradient(circle at 100% 0, color-mix(in srgb, var(--dc-tone) 7%, transparent), transparent 9rem),
            linear-gradient(180deg, color-mix(in srgb, var(--dc-soft) 42%, var(--ui-color-surface)), var(--ui-color-surface));
    }

    .delivery-card-v2 .dc-main {
        min-width: 0;
    }

    .delivery-card-v2 .dc-product-line {
        display: flex;
        min-width: 0;
        gap: .42rem;
        align-items: center;
    }

    .delivery-card-v2 .dc-product {
        min-width: 0;
        overflow: hidden;
        color: var(--dc-text);
        font-size: .84rem;
        font-weight: 840;
        letter-spacing: -.015em;
        line-height: 1.28;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .delivery-card-v2 .mc-state-icon {
        display: block;
        width: 24px;
        height: 24px;
        border: 1px solid color-mix(in srgb, var(--dc-tone) 18%, transparent);
        border-radius: 999px;
        background: var(--dc-soft);
        color: var(--dc-tone);
        line-height: 0;
    }

    .delivery-card-v2 .mc-state-icon > i {
        font-size: 23px;
    }

    .delivery-card-v2 .dc-context {
        display: flex;
        min-width: 0;
        gap: .3rem .55rem;
        align-items: center;
        flex-wrap: wrap;
        margin-top: .18rem;
        color: var(--dc-muted);
        font-size: .67rem;
        line-height: 1.3;
    }

    .delivery-card-v2 .dc-context-item {
        display: inline-flex;
        min-width: 0;
        gap: .22rem;
        align-items: center;
    }

    .delivery-card-v2 .dc-context-item > i,
    .delivery-card-v2 .dc-context-item > svg {
        display: block;
        width: 11px;
        height: 11px;
        flex: 0 0 auto;
    }

    .delivery-card-v2 .dc-associate {
        min-width: 0;
        max-width: min(56vw, 310px);
        overflow: hidden;
        color: var(--dc-secondary);
        font-weight: 720;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .delivery-card-v2 .dc-side {
        display: grid;
        grid-auto-flow: column;
        grid-auto-columns: max-content;
        gap: .42rem;
        align-items: center;
    }

    .delivery-card-v2 .dc-qty {
        color: var(--dc-text);
        font-size: .8rem;
        font-weight: 850;
        line-height: 1.2;
        white-space: nowrap;
    }

   

    .delivery-card-v2 .delivery-chk {
        width: 16px;
        height: 16px;
        margin: 0;
        accent-color: var(--dc-tone);
        cursor: pointer;
    }

    .delivery-card-v2 .dc-body {
        display: grid;
        min-width: 0;
        gap: .42rem;
        padding: .52rem .68rem .58rem;
    }

    .delivery-card-v2 .dc-signals {
        display: flex;
        min-width: 0;
        gap: .3rem;
        align-items: center;
        flex-wrap: wrap;
    }

    .delivery-card-v2 .dc-signal,
    .delivery-card-v2 .mc-net,
    .delivery-card-v2 .pd-issue-btn {
        display: inline-flex;
        min-height: 24px;
        gap: .2rem;
        align-items: center;
        justify-content: center;
        padding: .16rem .38rem;
        border-radius: 999px;
        font-size: .63rem;
        font-weight: 790;
        line-height: 1;
        white-space: nowrap;
    }

    .delivery-card-v2 .dc-signal.billed {
        background: var(--ui-color-violet-soft);
        color: #6d28d9;
    }

    .delivery-card-v2 .mc-net {
        background: var(--ui-color-success-soft);
        color: #168a4d;
    }

    .delivery-card-v2 .pd-issue-btn {
        border: 1px solid rgba(200, 116, 8, .16);
        background: var(--ui-color-warning-soft);
        color: #a35f05;
        cursor: pointer;
    }

    .delivery-card-v2 .pd-issue-btn.critical {
        border-color: rgba(207, 63, 63, .16);
        background: var(--ui-color-danger-soft);
        color: #b42318;
    }

    .delivery-card-v2 .pd-issue-btn.info {
        border-color: rgba(37, 99, 235, .14);
        background: var(--ui-color-info-soft);
        color: #2563eb;
    }

    .delivery-card-v2 .pd-issue-btn > i,
    .delivery-card-v2 .pd-issue-btn > svg {
        display: block;
        width: 11px;
        height: 11px;
        flex: 0 0 auto;
    }

    .delivery-card-v2 .dc-meter {
        display: grid;
        min-width: 0;
        gap: .28rem;
        padding: .38rem .46rem;
        border: 1px solid color-mix(in srgb, var(--dc-border) 82%, transparent);
        border-radius: 9px;
        background: color-mix(in srgb, var(--dc-bg) 76%, var(--ui-color-surface));
    }

    .delivery-card-v2 .dc-meter-head {
        display: grid;
        min-width: 0;
        grid-template-columns: minmax(0, 1fr) auto;
        gap: .5rem;
        align-items: center;
    }

    .delivery-card-v2 .dc-meter-label {
        display: inline-flex;
        min-width: 0;
        gap: .26rem;
        align-items: center;
        color: var(--dc-secondary);
        font-size: .64rem;
        font-weight: 720;
    }

    .delivery-card-v2 .dc-meter-label > i,
    .delivery-card-v2 .dc-meter-label > svg {
        display: block;
        width: 11px;
        height: 11px;
        flex: 0 0 auto;
        color: var(--dc-tone);
    }

    .delivery-card-v2 .dc-meter-value {
        color: var(--dc-text);
        font-size: .66rem;
        font-weight: 800;
        white-space: nowrap;
    }

    .delivery-card-v2 .dc-track,
    .delivery-card-v2 .mc-dist-bar-bg {
        width: 100%;
        height: 6px;
        overflow: hidden;
        border-radius: 999px;
        background: #e7ece9;
    }

    .delivery-card-v2 .dc-track > span {
        display: block;
        height: 100%;
        border-radius: inherit;
    }

    .delivery-card-v2 .dc-distribution {
        --dist-tone: #0284c7;
        --dist-soft: #edf8fe;
    }

    .delivery-card-v2.status-distributed .dc-distribution {
        --dist-tone: #168a4d;
        --dist-soft: var(--ui-color-success-soft);
    }

    .delivery-card-v2 .mc-dist-indicator {
        display: grid;
        min-width: 0;
        grid-template-columns: minmax(70px, 1fr) auto;
        gap: .42rem;
        align-items: center;
        border-radius: 7px;
        cursor: pointer;
        outline: none;
    }

    .delivery-card-v2 .mc-dist-indicator:focus-visible {
        box-shadow: 0 0 0 3px color-mix(in srgb, var(--dist-tone) 12%, transparent);
    }

    .delivery-card-v2 .mc-dist-indicator:hover .mc-dist-bar-bg {
        background: #dce4df;
    }

    .delivery-card-v2 .mc-dist-bar-fill.partial {
        background: linear-gradient(90deg, #7dd3fc, #3c80a0);
    }

    .delivery-card-v2 .mc-dist-bar-fill.full {
        background: linear-gradient(90deg, #86efac, #168a4d);
    }

    .delivery-card-v2 .mc-dist-bar-fill.over {
        background: linear-gradient(90deg, #fca5a5, #cf3f3f);
    }

    .delivery-card-v2 .mc-dist-text {
        min-width: 34px;
        color: var(--dist-tone);
        font-size: .68rem;
        font-weight: 840;
        text-align: right;
        white-space: nowrap;
    }

    .delivery-card-v2 .dc-actions {
        display: flex;
        min-width: 0;
        gap: .28rem;
        align-items: center;
        justify-content: flex-end;
        padding-top: .06rem;
    }

    .delivery-card-v2 .dc-action {
        --action-tone: #64748b;
        --action-soft: var(--ui-color-neutral-soft);
        display: inline-flex;
        min-width: 34px;
        min-height: 34px;
        gap: .28rem;
        align-items: center;
        justify-content: center;
        padding: .4rem .48rem;
        border: 1px solid color-mix(in srgb, var(--action-tone) 14%, var(--dc-border));
        border-radius: 8px;
        background: var(--ui-color-surface);
        color: var(--action-tone);
        cursor: pointer;
        font: inherit;
        font-size: .67rem;
        font-weight: 770;
        line-height: 1;
        text-decoration: none;
        white-space: nowrap;
        transition: background .14s ease, border-color .14s ease, transform .14s ease;
    }

    .delivery-card-v2 .dc-action:hover:not(:disabled),
    .delivery-card-v2 .dc-action:focus-visible:not(:disabled) {
        border-color: color-mix(in srgb, var(--action-tone) 24%, var(--dc-border));
        background: var(--action-soft);
        outline: none;
        transform: translateY(-1px);
    }

    .delivery-card-v2 .dc-action:disabled {
        cursor: not-allowed;
        opacity: .48;
    }

    .delivery-card-v2 .dc-action > i,
    .delivery-card-v2 .dc-action > svg {
        display: block;
        width: 14px;
        height: 14px;
        flex: 0 0 auto;
        margin: 0;
    }

    .delivery-card-v2 .dc-action.approve {
        --action-tone: #168a4d;
        --action-soft: var(--ui-color-success-soft);
    }

    .delivery-card-v2 .dc-action.reject,
    .delivery-card-v2 .dc-action.delete {
        --action-tone: #cf3f3f;
        --action-soft: var(--ui-color-danger-soft);
    }

    .delivery-card-v2 .dc-action.edit {
        --action-tone: #2563eb;
        --action-soft: var(--ui-color-info-soft);
    }

    .delivery-card-v2 .dc-action.distribute {
        --action-tone: #7c3aed;
        --action-soft: var(--ui-color-violet-soft);
    }

    .delivery-card-v2 .dc-action.notes {
        --action-tone: #64748b;
        --action-soft: var(--ui-color-neutral-soft);
    }

    .delivery-card-v2 .dc-action-label {
        display: none;
    }

    @media (min-width: 680px) {
        .delivery-card-v2 .dc-action {
            min-width: 0;
            padding-right: .56rem;
            padding-left: .56rem;
        }

        .delivery-card-v2 .dc-action-label {
            display: inline;
        }
    }

    @media (max-width: 480px) {
        .delivery-card-v2 .dc-head {
            padding: .56rem .58rem .5rem;
        }

        .delivery-card-v2 .dc-body {
            gap: .36rem;
            padding: .46rem .58rem .52rem;
        }

        .delivery-card-v2 .dc-context {
            gap: .22rem .46rem;
        }

        .delivery-card-v2 .dc-associate {
            max-width: 58vw;
        }

        .delivery-card-v2 .dc-qty {
            font-size: 1rem;
        }

        .delivery-card-v2 .dc-actions {
            gap: .24rem;
        }

        .delivery-card-v2 .dc-action {
            width: 34px;
            min-width: 34px;
            height: 34px;
            min-height: 34px;
            padding: 0;
        }
    }

    @media (max-width: 360px) {
        .delivery-card-v2 .dc-context-item.date {
            display: none;
        }

        .delivery-card-v2 .dc-product {
            font-size: .8rem;
        }

    }
</style>

<style id="delivery-card-v3-refinement">
    /*
     * Card mobile/tablet no mesmo padrão do workspace Project Deliveries.
     * Mantém todas as classes funcionais mc-* e data-* esperadas pelo JS.
     */
    .delivery-card-v2 {
        --dc-green:#168a4d;
        --dc-green-soft:var(--ui-color-success-soft);
        --dc-blue:#2563eb;
        --dc-blue-soft:var(--ui-color-info-soft);
        --dc-sky:#0284c7;
        --dc-sky-soft:#edf8fe;
        --dc-violet:#7c3aed;
        --dc-violet-soft:var(--ui-color-violet-soft);
        --dc-amber:#c87408;
        --dc-amber-soft:var(--ui-color-warning-soft);
        --dc-red:#cf3f3f;
        --dc-red-soft:var(--ui-color-danger-soft);
        --dc-slate:#64748b;
        --dc-slate-soft:var(--ui-color-neutral-soft);

        border-radius:12px !important;
        border-left-width:3px !important;
        box-shadow:0 2px 9px rgba(15,35,24,.025) !important;
        transition:border-color .14s ease,box-shadow .14s ease,transform .14s ease;
    }

    .delivery-card-v2:hover {
        border-color:color-mix(in srgb,var(--dc-tone) 19%,var(--dc-border));
        box-shadow:0 6px 18px rgba(15,35,24,.05) !important;
        transform:translateY(-1px);
    }

    .delivery-card-v2 .dc-head {
        min-height:47px;
        grid-template-columns:minmax(0,1fr) auto;
        gap:.45rem;
        align-items:center;
        padding:.5rem .56rem !important;
        background:
            radial-gradient(circle at 100% 0,color-mix(in srgb,var(--dc-tone) 8%,transparent),transparent 10rem),
            linear-gradient(90deg,var(--dc-soft),var(--ui-color-surface) 74%) !important;
    }

    

    .delivery-card-v2 .dc-product {
        font-size:.79rem !important;
        font-weight:850 !important;
    }

    .delivery-card-v2 .mc-state-icon {
        display:inline-flex !important;
        width:27px !important;
        height:27px !important;
        align-items:center;
        justify-content:center;
        border-radius:8px !important;
    }

    

    .delivery-card-v2 .dc-signals {
        grid-column:1 / -1;
        gap:.22rem;
        margin-top:.02rem;
    }

    .delivery-card-v2 .dc-signal,
    .delivery-card-v2 .mc-net,
    .delivery-card-v2 .pd-issue-btn {
        min-height:22px;
        padding:.12rem .32rem;
        border:1px solid transparent;
        font-size:.57rem;
    }

    .delivery-card-v2 .dc-signal.billed {
        border-color:rgba(124,58,237,.11);
        background:var(--dc-violet-soft);
        color:var(--dc-violet);
    }

    .delivery-card-v2 .mc-net {
        border-color:rgba(22,138,77,.10);
        background:var(--dc-green-soft);
        color:var(--dc-green);
    }

    .delivery-card-v2 .dc-signals .ph-duotone,
    .delivery-card-v2 .pd-issue-btn .ph-duotone {
        font-size:12px !important;
    }

    .delivery-card-v2 .dc-context {
        gap:.22rem .5rem;
        margin-top:.15rem;
        font-size:.63rem;
    }

    .delivery-card-v2 .dc-context-item > .ph-duotone {
        width:auto !important;
        height:auto !important;
        font-size:12px !important;
        color:var(--dc-tone);
    }

    .delivery-card-v2 .dc-associate {
        font-weight:760;
    }

    .delivery-card-v2 .dc-qty {
        font-size:.92rem !important;
        font-weight:900 !important;
        font-variant-numeric:tabular-nums;
        letter-spacing:-.015em;
    }

    .delivery-card-v2 .dc-body {
        gap:.42rem;
        padding:.48rem .54rem .54rem !important;
        background:var(--ui-color-surface) !important;
    }

    .delivery-card-v2 .dc-meter {
        gap:.25rem;
        padding:.36rem .42rem;
        border:1px solid var(--dc-border);
        border-radius:9px;
        background:var(--dc-bg);
    }

    .delivery-card-v2 .dc-meter-label {
        font-size:.6rem;
        font-weight:760;
    }

    .delivery-card-v2 .dc-meter-label > .ph-duotone {
        width:auto !important;
        height:auto !important;
        font-size:12px !important;
    }

    .delivery-card-v2 .dc-meter-value {
        font-size:.62rem;
        font-weight:850;
        font-variant-numeric:tabular-nums;
    }

    .delivery-card-v2 .dc-limit-meter {
        --limit-tone:var(--dc-slate);
        --limit-soft:var(--dc-slate-soft);
    }

    .delivery-card-v2 .dc-limit-meter.green {
        --limit-tone:var(--dc-green);
        --limit-soft:var(--dc-green-soft);
    }

    .delivery-card-v2 .dc-limit-meter.amber {
        --limit-tone:var(--dc-amber);
        --limit-soft:var(--dc-amber-soft);
    }

    .delivery-card-v2 .dc-limit-meter.red {
        --limit-tone:var(--dc-red);
        --limit-soft:var(--dc-red-soft);
    }

    .delivery-card-v2 .dc-limit-meter .dc-meter-label > .ph-duotone,
    .delivery-card-v2 .dc-limit-meter .dc-meter-value {
        color:var(--limit-tone);
    }

    .delivery-card-v2 .dc-limit-meter .dc-track {
        background:var(--limit-soft);
    }

    .delivery-card-v2 .dc-limit-meter .dc-track > span {
        background:var(--limit-tone) !important;
    }

    .delivery-card-v2 .dc-distribution {
        --dist-tone:var(--dc-sky);
        --dist-soft:var(--dc-sky-soft);
    }

    .delivery-card-v2.status-distributed .dc-distribution {
        --dist-tone:var(--dc-green);
        --dist-soft:var(--dc-green-soft);
    }

    .delivery-card-v2 .dc-distribution:has(.mc-dist-bar-fill.over) {
        --dist-tone:var(--dc-red);
        --dist-soft:var(--dc-red-soft);
    }

    .delivery-card-v2 .dc-distribution .dc-meter-label > .ph-duotone,
    .delivery-card-v2 .dc-distribution .dc-meter-value {
        color:var(--dist-tone);
    }

    .delivery-card-v2 .mc-dist-indicator {
        min-height:30px;
        padding:.2rem .26rem;
        border:1px solid color-mix(in srgb,var(--dist-tone) 10%,var(--dc-border));
        border-radius:8px;
        background:var(--ui-color-surface);
    }

    .delivery-card-v2 .mc-dist-bar-bg {
        height:7px;
        background:color-mix(in srgb,var(--dist-soft) 72%,var(--dc-border));
    }

    .delivery-card-v2 .mc-dist-bar-fill.partial {
        background:var(--dc-sky) !important;
    }

    .delivery-card-v2 .mc-dist-bar-fill.full {
        background:var(--dc-green) !important;
    }

    .delivery-card-v2 .mc-dist-bar-fill.over {
        background:var(--dc-red) !important;
    }

    .delivery-card-v2 .mc-dist-text {
        color:var(--dist-tone);
        font-size:.64rem;
        font-weight:880;
        font-variant-numeric:tabular-nums;
    }

    .delivery-card-v2 .dc-actions {
        gap:.22rem;
        padding-top:.02rem;
    }

    .delivery-card-v2 .dc-action {
        min-width:35px;
        min-height:35px;
        padding:.36rem .44rem;
        border-radius:9px;
        background:var(--action-soft);
        font-size:.62rem;
        font-weight:790;
    }

    .delivery-card-v2 .dc-action > .ph-duotone {
        width:auto !important;
        height:auto !important;
        font-size:15px !important;
        line-height:1 !important;
    }

    .delivery-card-v2 .dc-action.approve {
        border-color:rgba(22,138,77,.13);
    }

    .delivery-card-v2 .dc-action.reject,
    .delivery-card-v2 .dc-action.delete {
        border-color:rgba(207,63,63,.12);
    }

    .delivery-card-v2 .dc-action.edit {
        border-color:rgba(37,99,235,.12);
    }

    .delivery-card-v2 .dc-action.distribute {
        border-color:rgba(124,58,237,.13);
    }

    .delivery-card-v2 .dc-action.notes {
        border-color:rgba(100,116,139,.12);
    }

    .delivery-card-v2 .ph-duotone {
        font-family:"Phosphor-Duotone" !important;
        font-style:normal !important;
        font-weight:normal !important;
    }

    @media(max-width:679px) {
        .delivery-card-v2 .dc-action {
            width:36px !important;
            min-width:36px !important;
            height:36px !important;
            min-height:36px !important;
            padding:0 !important;
            font-size:0 !important;
        }

        .delivery-card-v2 .dc-action-label {
            display:none !important;
        }
    }

    @media(max-width:390px) {
        .delivery-card-v2 .dc-body {
            padding:.44rem .5rem .5rem !important;
        }

        .delivery-card-v2 .dc-meter {
            padding:.34rem .38rem;
        }

        .delivery-card-v2 .dc-actions {
            justify-content:flex-end;
        }
    }
</style>
@endonce

@unless($stylesOnly ?? false)
<div class="mobile-card delivery-card-v2 status-{{ $visualStatus }} variant-c"
     id="mobile-row-{{ $delivery['id'] }}"
     data-delivery-id="{{ $delivery['id'] }}"
     data-total-qty="{{ $totalQty }}"
     data-unit="{{ $delivery['unit'] }}"
     data-product="{{ $delivery['product_name'] }}"
     data-distributed="{{ $distQty }}"
     data-distributions-b64="{{ base64_encode(json_encode($delivery['distributions'])) }}"
     data-filter-date="{{ $delivery['delivery_date_raw'] }}"
     data-filter-associate="{{ $delivery['associate_name'] }}"
     data-filter-product="{{ $delivery['product_name'] }}"
     data-filter-status="{{ $delivery['status_value'] }}"
>
    <div class="dc-head mc-head">
        <div class="dc-main">
            <div class="dc-product-line">
                <div class="dc-product mc-head-product" title="{{ $delivery['product_name'] }}">
                    <x-campo-product-icon :name="$delivery['product_name']" :size="26" :src="$delivery['icon_url'] ?? null"/> {{ $delivery['product_name'] }}
                </div>

                <span
                    class="mc-state-icon"
                    role="img"
                    title="{{ $stateLabel }}"
                    aria-label="{{ $stateLabel }}"
                >
                    {!! $stateIcon !!}
                </span>
                @if($delivery['has_billed'] || ($delivery['issue_count'] ?? 0) > 0 || $delivery['dist_net_value'] > 0)
            <div class="dc-signals">
                @if($delivery['has_billed'])
                    <span class="dc-signal billed" title="Entrega faturada">
                        <i class="ph-duotone ph-receipt"></i>
                        Faturada
                    </span>
                @endif

                @if(($delivery['issue_count'] ?? 0) > 0)
                    <button
                        type="button"
                        class="pd-issue-btn {{ $delivery['issue_severity'] ?? 'warning' }}"
                        onclick="openIntegrityModal({{ $delivery['id'] }})"
                        title="Ver pendências desta entrega"
                        aria-label="Ver {{ $delivery['issue_count'] }} pendência(s) desta entrega"
                    >
                        <i class="ph-duotone ph-warning"></i>
                        {{ $delivery['issue_count'] }}
                    </button>
                @elseif($delivery['dist_net_value'] > 0)
                    <span class="mc-net" title="Valor líquido distribuído">
                        <i class="ph-duotone ph-currency-circle-dollar"></i>
                        R$ {{ number_format($delivery['dist_net_value'], 2, ',', '.') }}
                    </span>
                @endif
            </div>
        @endif
            </div>

            <div class="dc-context">
                <span class="dc-context-item">
                    <i class="ph-duotone ph-user-circle"></i>
                    <span class="dc-associate" title="{{ $delivery['associate_name'] }}">
                        {{ $delivery['associate_name'] }}
                    </span>
                </span>

                <span class="dc-context-item date">
                    <i class="ph-duotone ph-calendar-dots"></i>
                    <span>{{ $delivery['delivery_date'] }}</span>
                </span>
            </div>
        </div>

        <div class="dc-side">
            <strong class="dc-qty mc-head-qty">
                {{ number_format($totalQty, 3, ',', '.') }} {{ $delivery['unit'] }}
            </strong>
        </div>
    </div>

    <div class="dc-body mc-body">
        

        @if($associateLimit !== null)
            <div class="dc-meter dc-limit-meter {{ $limitTone }}">
                <div class="dc-meter-head">
                    <span class="dc-meter-label">
                        <i class="ph-duotone ph-gauge"></i>
                        Cota do associado
                    </span>

                    <strong class="dc-meter-value">
                        {{ number_format($associateRemaining, 3, ',', '.') }} {{ $delivery['unit'] }} livres
                    </strong>
                </div>

                <div
                    class="dc-track"
                    role="progressbar"
                    aria-label="Uso da cota do associado"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    aria-valuenow="{{ min(100, $limitPercent ?? 0) }}"
                >
                    <span
                        style="width:{{ min(100, $limitPercent ?? 0) }}%"
                    ></span>
                </div>
            </div>
        @endif

        <div class="dc-meter dc-distribution">
            <div class="dc-meter-head">
                <span class="dc-meter-label">
                    <i class="ph-duotone ph-git-merge"></i>
                    Distribuição
                </span>

                <strong class="dc-meter-value">
                    @if($overDistributed)
                        Excedeu {{ number_format($distQty - $totalQty, 3, ',', '.') }} {{ $delivery['unit'] }}
                    @elseif($distPercent >= 100)
                        Concluída
                    @else
                        {{ number_format(max(0, $totalQty - $distQty), 3, ',', '.') }} {{ $delivery['unit'] }} restantes
                    @endif
                </strong>
            </div>

            <div
                class="mc-dist-indicator"
                role="button"
                tabindex="0"
                data-summary="1"
                aria-label="{{ $overDistributed ? 'Distribuição acima da quantidade registrada. Abrir resumo' : ($distPercent >= 100 ? 'Distribuição concluída. Abrir resumo' : 'Abrir resumo da distribuição') }}"
                title="{{ $overDistributed ? 'Excede. Total dist.: '.number_format($distQty,2,',','.').' '.$delivery['unit'] : ($distPercent >= 100 ? 'Totalmente distribuido' : 'A distribuir: '.number_format($totalQty - $distQty, 2, ',', '.').' '.$delivery['unit']) }}"
            >
                <div class="mc-dist-bar-bg">
                    <div
                        class="mc-dist-bar-fill {{ $overDistributed ? 'over' : ($distPercent >= 100 ? 'full' : 'partial') }}"
                        style="width:{{ $distDisplayPercent }}%;height:100%;border-radius:99px"
                    ></div>
                </div>

                <span class="mc-dist-text">
                    {{ $overDistributed ? '! '.number_format($distQty,1) : $distPercent }}%
                </span>
            </div>
        </div>

        <div class="dc-actions mc-actions" aria-label="Ações da entrega">
            @if(filled($delivery['notes'] ?? null))
                <button
                    type="button"
                    class="delivery-note-trigger dc-action notes"
                    data-delivery-notes="{{ $delivery['notes'] }}"
                    data-delivery-notes-title="Observações da entrega"
                    data-delivery-notes-meta="{{ $delivery['product_name'] }} · {{ $delivery['associate_name'] }}"
                    title="Ver observações"
                    aria-label="Ver observações da entrega"
                >
                    <i class="ph-duotone ph-chat-text"></i>
                    <span class="dc-action-label">Observações</span>
                </button>
            @endif

            @if($delivery['status_value'] === 'pending')
                <button
                    class="btn-approve btn-xs dc-action approve"
                    data-id="{{ $delivery['id'] }}"
                    title="Aprovar entrega"
                    aria-label="Aprovar entrega de {{ $delivery['product_name'] }}"
                >
                    <i class="ph-duotone ph-check-circle"></i>
                    <span class="dc-action-label">Aprovar</span>
                </button>

                <button
                    class="btn-reject btn-xs dc-action reject"
                    data-id="{{ $delivery['id'] }}"
                    title="Rejeitar entrega"
                    aria-label="Rejeitar entrega de {{ $delivery['product_name'] }}"
                >
                    <i class="ph-duotone ph-x-circle"></i>
                    <span class="dc-action-label">Rejeitar</span>
                </button>

                <button
                    class="btn-edit btn-xs dc-action edit"
                    data-id="{{ $delivery['id'] }}"
                    data-date="{{ $delivery['delivery_date_raw'] }}"
                    data-qty="{{ $delivery['quantity'] }}"
                    data-price="{{ $delivery['unit_price'] }}"
                    data-quality="{{ $delivery['quality_grade'] }}"
                    data-notes="{{ $delivery['notes'] }}"
                    data-unit="{{ $delivery['unit'] }}"
                    data-distributions="{{ json_encode($delivery['distributions']) }}"
                    title="Editar entrega"
                    aria-label="Editar entrega de {{ $delivery['product_name'] }}"
                >
                    <i class="ph-duotone ph-pencil-simple"></i>
                    <span class="dc-action-label">Editar</span>
                </button>
                <button
                        class="btn-delete-approved btn-xs dc-action delete"
                        data-id="{{ $delivery['id'] }}"
                        title="Excluir entrega"
                        aria-label="Excluir entrega de {{ $delivery['product_name'] }}"
                    >
                        <i class="ph-duotone ph-trash"></i>
                        <span class="dc-action-label">Excluir</span>
                    </button>
            @elseif($delivery['status_value'] === 'approved')
                <button
                    class="btn-distribute btn-xs dc-action distribute"
                    data-id="{{ $delivery['id'] }}"
                    data-product="{{ $delivery['product_name'] }}"
                    data-unit="{{ $delivery['unit'] }}"
                    data-qty="{{ $delivery['quantity'] }}"
                    data-distributed="{{ $delivery['distributed_qty'] }}"
                    data-existing="{{ json_encode($delivery['distributions']) }}"
                    data-participants="{{ json_encode($customers->pluck('id')->values()->all()) }}"
                    data-default-customer-id="{{ $delivery['default_customer_id'] ?? '' }}"
                    data-notes="{{ $delivery['notes'] ?? '' }}"
                    data-context="{{ $delivery['sales_project_id'] }}:{{ $delivery['associate_id'] }}"
                    title="Distribuir entrega"
                    aria-label="Distribuir {{ $delivery['product_name'] }}"
                >
                    <i class="ph-duotone ph-git-merge"></i>
                    <span class="dc-action-label">Distribuir</span>
                </button>

                <button
                    class="btn-edit btn-xs dc-action edit"
                    data-id="{{ $delivery['id'] }}"
                    data-date="{{ $delivery['delivery_date_raw'] }}"
                    data-qty="{{ $delivery['quantity'] }}"
                    data-price="{{ $delivery['unit_price'] }}"
                    data-quality="{{ $delivery['quality_grade'] }}"
                    data-notes="{{ $delivery['notes'] }}"
                    data-unit="{{ $delivery['unit'] }}"
                    data-distributions="{{ json_encode($delivery['distributions']) }}"
                    title="Editar entrega"
                    aria-label="Editar entrega de {{ $delivery['product_name'] }}"
                >
                    <i class="ph-duotone ph-pencil-simple"></i>
                    <span class="dc-action-label">Editar</span>
                </button>

                @unless($delivery['has_billed'])
                    <button
                        class="btn-delete-approved btn-xs dc-action delete"
                        data-id="{{ $delivery['id'] }}"
                        title="Excluir entrega"
                        aria-label="Excluir entrega de {{ $delivery['product_name'] }}"
                    >
                        <i class="ph-duotone ph-trash"></i>
                        <span class="dc-action-label">Excluir</span>
                    </button>
                @endunless
            @elseif($delivery['status_value'] === 'rejected')
                <button
                    class="btn-delete-approved btn-xs dc-action delete"
                    data-id="{{ $delivery['id'] }}"
                    title="Excluir entrega rejeitada"
                    aria-label="Excluir entrega rejeitada de {{ $delivery['product_name'] }}"
                >
                    <i class="ph-duotone ph-trash"></i>
                    <span class="dc-action-label">Excluir</span>
                </button>
            @endif
        </div>
    </div>
</div>
@endunless
