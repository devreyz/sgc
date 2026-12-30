<!DOCTYPE html>
<html lang="pt-BR" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#173c2e">
    @include('components.campo-public-theme')

    <title>
        {{ $documentView
            ? 'Comprovante '.$documentView['reference']
            : 'Comprovante indisponível' }}
    </title>

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.2/src/fill/style.css"
    >

    <style>
        :root {
            color-scheme: light;

            --green: #173d32;
            --green-strong: #0f2f25;
            --green-mid: #1f5c46;
            --green-soft: #e6f2eb;
            --green-border: #b8d8c6;

            --accent: #cfe866;
            --accent-hover: #d9f172;
            --accent-ink: #133126;

            --blue: #1e4ed8;
            --blue-soft: #eaf1fe;
            --blue-border: #bfd3fb;

            --amber: #9a5808;
            --amber-soft: #fef4df;
            --amber-border: #f0d091;

            --red: #a4262c;
            --red-soft: #fdeeee;
            --red-border: #f2c4c4;

            --text: #14231c;
            --text-2: #43574d;
            --muted: #61746b;

            --border: #d5ded6;
            --border-soft: #e5ebe4;

            --surface: #ffffff;
            --surface-soft: #f2f5f1;
            --surface-elevated: #fafbf9;

            --page: linear-gradient(180deg, #e7f0ea 0%, #f3f5f0 240px, #f4f5f0 100%);
            --hero: linear-gradient(135deg, #f3f8f0 0%, #e5f1e7 100%);
            --shadow-card: 0 18px 44px rgba(15, 47, 37, .09), 0 2px 8px rgba(15, 47, 37, .04);
            --shadow-dialog: 0 28px 70px rgba(9, 25, 19, .28);
            --backdrop: rgba(10, 22, 17, .56);
        }

        html[data-theme="dark"] {
            color-scheme: dark;

            --green: #8cd4ac;
            --green-strong: #b4e8cb;
            --green-mid: #2a785b;
            --green-soft: rgba(74, 194, 134, .16);
            --green-border: rgba(114, 212, 162, .34);

            --accent: #cfe866;
            --accent-hover: #dcf27d;
            --accent-ink: #102a1f;

            --blue: #8ab9ff;
            --blue-soft: rgba(96, 165, 250, .15);
            --blue-border: rgba(138, 185, 255, .32);

            --amber: #f5c66b;
            --amber-soft: rgba(245, 198, 107, .14);
            --amber-border: rgba(245, 198, 107, .34);

            --red: #ff9c9a;
            --red-soft: rgba(248, 113, 113, .14);
            --red-border: rgba(255, 148, 145, .32);

            --text: #eef5ef;
            --text-2: #bdd0c4;
            --muted: #93aba0;

            --border: rgba(169, 206, 186, .18);
            --border-soft: rgba(169, 206, 186, .11);

            --surface: #14221c;
            --surface-soft: #1b2c25;
            --surface-elevated: #172720;

            --page: linear-gradient(180deg, #0b1812 0%, #0e1915 260px, #0d1612 100%);
            --hero: linear-gradient(135deg, #1b3227 0%, #13251d 100%);
            --shadow-card: 0 22px 54px rgba(0, 0, 0, .42), 0 2px 10px rgba(0, 0, 0, .26);
            --shadow-dialog: 0 28px 80px rgba(0, 0, 0, .62);
            --backdrop: rgba(3, 10, 7, .72);
        }

        *, *::before, *::after {
            box-sizing: border-box;
        }

        html {
            min-height: 100%;
            background: var(--page);
        }

        body {
            min-height: 100dvh;
            margin: 0;
            background: var(--page);
            color: var(--text);
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            font-size: 15px;
            line-height: 1.48;
            -webkit-font-smoothing: antialiased;
        }

        button, input, select, textarea {
            font: inherit;
        }

        a {
            color: inherit;
        }

        .page {
            width: min(100% - 1.5rem, 880px);
            margin: 0 auto;
            padding: max(1rem, env(safe-area-inset-top)) 0 max(2.25rem, env(safe-area-inset-bottom));
        }

        /* =====================================================
           TOPO CAMPO ESMERALDA
           ===================================================== */

        .topbar {
            display: flex;
            min-height: 54px;
            gap: .65rem;
            align-items: center;
            justify-content: space-between;
            padding: .7rem .95rem;
            margin-bottom: .95rem;
            border-radius: 18px;
            background: linear-gradient(135deg, #173d32 0%, #0f2f25 100%);
            border: 1px solid rgba(255, 255, 255, .12);
            box-shadow: 0 12px 26px rgba(15, 47, 37, .18);
            color: #f6faef;
        }

        .brand {
            display: inline-flex;
            gap: .55rem;
            align-items: center;
            min-width: 0;
            color: #f6faef;
            font-size: .95rem;
            font-weight: 800;
            letter-spacing: -.015em;
        }

        .brand i {
            color: var(--accent);
            font-size: 1.28rem;
            flex: none;
        }

        .topbar-right {
            display: inline-flex;
            align-items: center;
            gap: .5rem;
            flex: none;
        }

        .reference-top {
            padding: .28rem .65rem;
            border-radius: 999px;
            background: rgba(255, 255, 255, .13);
            border: 1px solid rgba(255, 255, 255, .16);
            color: #f0f7f2;
            font-size: .78rem;
            font-weight: 700;
            letter-spacing: .03em;
            white-space: nowrap;
        }

        .receipt-theme {
            display: inline-grid;
            place-items: center;
            width: 40px;
            height: 40px;
            padding: 0;
            border: 1px solid rgba(255, 255, 255, .24);
            border-radius: 12px;
            background: rgba(255, 255, 255, .11);
            color: #f6faef;
            font-size: 1.12rem;
            cursor: pointer;
            transition: background-color .15s ease, border-color .15s ease, transform .15s ease;
        }

        .receipt-theme:hover {
            background: rgba(255, 255, 255, .2);
            border-color: rgba(207, 232, 102, .6);
        }

        .receipt-theme:active {
            transform: scale(.95);
        }

        /* =====================================================
           SUPERFÍCIE DO COMPROVANTE
           ===================================================== */

        .document {
            overflow: hidden;
            border: 1px solid var(--border);
            border-radius: 24px;
            background: var(--surface);
            box-shadow: var(--shadow-card);
        }

        /* =====================================================
           HERO
           ===================================================== */

        .hero {
            position: relative;
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            gap: 1.15rem;
            align-items: center;
            padding: 1.35rem 1.4rem;
            background: var(--hero);
            border-bottom: 1px solid var(--border);
        }

        .hero-main {
            min-width: 0;
        }

        .eyebrow {
            display: inline-flex;
            gap: .38rem;
            align-items: center;
            padding: .26rem .62rem;
            border-radius: 999px;
            background: var(--green-soft);
            border: 1px solid var(--green-border);
            color: var(--green-strong);
            font-size: .78rem;
            font-weight: 760;
        }

        .eyebrow i {
            font-size: .95rem;
        }

        .reference {
            margin-top: .7rem;
            color: var(--muted);
            font-size: .78rem;
            font-weight: 740;
            letter-spacing: .06em;
            text-transform: uppercase;
        }

        .number {
            margin: .14rem 0 0;
            color: var(--text);
            font-size: clamp(1.25rem, 3vw, 1.55rem);
            font-weight: 850;
            letter-spacing: -.025em;
            line-height: 1.18;
        }

        .hero-finance {
            display: flex;
            min-width: 0;
            gap: .85rem;
            align-items: flex-end;
            margin-top: .9rem;
            flex-wrap: wrap;
        }

        .amount-block {
            min-width: 0;
        }

        .amount-block small {
            display: block;
            margin-bottom: .16rem;
            color: var(--muted);
            font-size: .78rem;
            font-weight: 680;
        }

        .amount {
            color: var(--text);
            font-size: clamp(1.7rem, 5.4vw, 2.35rem);
            font-weight: 900;
            letter-spacing: -.045em;
            line-height: 1.04;
            font-variant-numeric: tabular-nums;
        }

        .status {
            --tone: var(--text-2);
            --soft: var(--surface-soft);
            --tone-border: var(--border);

            display: inline-flex;
            min-height: 34px;
            gap: .36rem;
            align-items: center;
            padding: .34rem .76rem;
            border: 1px solid var(--tone-border);
            border-radius: 999px;
            background: var(--soft);
            color: var(--tone);
            font-size: .8rem;
            font-weight: 780;
            white-space: nowrap;
        }

        .status::before {
            content: "";
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: var(--tone);
            flex: none;
        }

        .status.success {
            --tone: var(--green-strong);
            --soft: var(--green-soft);
            --tone-border: var(--green-border);
        }

        .status.warning {
            --tone: var(--amber);
            --soft: var(--amber-soft);
            --tone-border: var(--amber-border);
        }

        .status.info {
            --tone: var(--blue);
            --soft: var(--blue-soft);
            --tone-border: var(--blue-border);
        }

        .status.danger {
            --tone: var(--red);
            --soft: var(--red-soft);
            --tone-border: var(--red-border);
        }

        .qr-shell {
            display: grid;
            gap: .4rem;
            justify-items: center;
        }

        .qr {
            display: block;
            width: 96px;
            height: 96px;
            padding: 7px;
            border: 1px solid var(--border);
            border-radius: 14px;
            background: #ffffff;
            box-shadow: 0 6px 18px rgba(15, 47, 37, .08);
        }

        .qr-shell small {
            color: var(--muted);
            font-size: .74rem;
            font-weight: 680;
            text-align: center;
        }

        /* =====================================================
           AVISOS DE VERSÃO
           ===================================================== */

        .version-banner {
            display: grid;
            gap: .3rem;
            margin: 0;
            padding: 1rem 1.25rem;
            border-bottom: 1px solid var(--border);
            font-size: .9rem;
            line-height: 1.5;
        }

        .version-banner strong {
            display: inline-flex;
            align-items: center;
            gap: .4rem;
            font-size: .92rem;
            font-weight: 800;
        }

        .version-banner span {
            color: var(--text-2);
        }

        .version-banner a {
            color: var(--green-strong);
            font-weight: 760;
            text-decoration: underline;
            text-underline-offset: 2px;
        }

        .version-banner.is-equivalent {
            background: var(--green-soft);
            border-bottom-color: var(--green-border);
            color: var(--green-strong);
        }

        .version-banner.is-obsolete {
            background: var(--red-soft);
            border-bottom-color: var(--red-border);
            color: var(--red);
        }

        /* =====================================================
           BOTÕES DE PDF / IMPRESSÃO
           ===================================================== */

        .document-print-action {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: .65rem;
            padding: .95rem 1.25rem;
            border-bottom: 1px solid var(--border);
            background: var(--surface-soft);
        }

        .btn {
            display: inline-flex;
            min-height: 44px;
            gap: .45rem;
            align-items: center;
            justify-content: center;
            padding: .55rem .95rem;
            border: 1px solid var(--border);
            border-radius: 13px;
            background: var(--surface);
            color: var(--text);
            cursor: pointer;
            font-size: .9rem;
            font-weight: 760;
            text-decoration: none;
            transition: background-color .15s ease, border-color .15s ease, transform .15s ease, box-shadow .15s ease;
        }

        .btn:hover:not(:disabled) {
            background: var(--surface-soft);
            border-color: var(--green-border);
        }

        .btn:active:not(:disabled) {
            transform: scale(.98);
        }

        .btn i {
            font-size: 1.12rem;
            flex: none;
        }

        .btn.is-emerald {
            border-color: transparent;
            background: linear-gradient(135deg, #173d32 0%, #22644c 100%);
            color: #ffffff;
            box-shadow: 0 8px 18px rgba(23, 61, 50, .2);
        }

        .btn.is-emerald:hover:not(:disabled) {
            filter: brightness(1.06);
        }

        html[data-theme="dark"] .btn.is-emerald {
            background: linear-gradient(135deg, #277358 0%, #1d5743 100%);
        }

        .btn.primary {
            border-color: transparent;
            background: var(--accent);
            color: var(--accent-ink);
            box-shadow: 0 6px 16px rgba(17, 51, 39, .14);
        }

        .btn.primary:hover:not(:disabled) {
            background: var(--accent-hover);
        }

        .btn.danger {
            border-color: var(--red-border);
            background: var(--red-soft);
            color: var(--red);
        }

        .btn.danger:hover:not(:disabled) {
            filter: brightness(0.97);
        }

        .btn:disabled {
            cursor: wait;
            opacity: .58;
        }

        .btn:focus-visible,
        .dialog-close:focus-visible,
        .history-toggle:focus-visible,
        .receipt-theme:focus-visible {
            outline: 2px solid var(--green);
            outline-offset: 2px;
        }

        @media print {
            .document-print-action,
            .action-area,
            dialog,
            .receipt-theme {
                display: none !important;
            }
        }

        /* =====================================================
           RESUMO FINANCEIRO (KPI STRIP)
           ===================================================== */

        .summary {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: .65rem;
            padding: 1rem 1.25rem;
            border-bottom: 1px solid var(--border);
            background: var(--surface);
        }

        .summary-item {
            min-width: 0;
            padding: .85rem .95rem;
            border: 1px solid var(--border-soft);
            border-radius: 15px;
            background: var(--surface-elevated);
        }

        .summary-item small,
        .summary-item strong {
            display: block;
        }

        .summary-item small {
            color: var(--muted);
            font-size: .78rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .04em;
        }

        .summary-item strong {
            margin-top: .22rem;
            overflow: hidden;
            color: var(--text);
            font-size: 1.08rem;
            font-weight: 850;
            font-variant-numeric: tabular-nums;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .summary-item.paid {
            border-color: var(--green-border);
            background: var(--green-soft);
        }

        .summary-item.paid strong {
            color: var(--green-strong);
        }

        .summary-item.balance {
            border-color: var(--amber-border);
            background: var(--amber-soft);
        }

        .summary-item.balance strong {
            color: var(--amber);
        }

        /* =====================================================
           INFORMAÇÕES DO DOCUMENTO
           ===================================================== */

        .info-strip {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            border-bottom: 1px solid var(--border);
        }

        .info-item {
            display: grid;
            min-width: 0;
            gap: .16rem;
            padding: .9rem 1.25rem;
            border-bottom: 1px solid var(--border-soft);
        }

        .info-item:nth-child(even) {
            border-left: 1px solid var(--border-soft);
        }

        .info-item:nth-last-child(-n+2) {
            border-bottom: 0;
        }

        .info-item small {
            color: var(--muted);
            font-size: .78rem;
            font-weight: 700;
        }

        .info-item strong {
            color: var(--text);
            font-size: .95rem;
            font-weight: 760;
            line-height: 1.35;
            overflow-wrap: anywhere;
        }

        /* =====================================================
           AÇÕES OPERACIONAIS
           ===================================================== */

        .action-area {
            display: grid;
            gap: .8rem;
            padding: 1.15rem 1.25rem;
            border-bottom: 1px solid var(--border);
            background: var(--surface-elevated);
        }

        .action-area-head {
            display: flex;
            gap: .6rem;
            align-items: baseline;
            justify-content: space-between;
            flex-wrap: wrap;
        }

        .action-area-head strong {
            color: var(--text);
            font-size: .98rem;
            font-weight: 820;
        }

        .action-area-head span {
            color: var(--muted);
            font-size: .84rem;
        }

        .actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
            gap: .65rem;
        }

        .actions .btn {
            min-height: 48px;
            border-radius: 14px;
            font-size: .94rem;
        }

        /* =====================================================
           HISTÓRICO (ACORDEÃO CAMPO)
           ===================================================== */

        .history-panel {
            background: var(--surface);
        }

        .history-panel > summary {
            display: flex;
            min-height: 62px;
            gap: .75rem;
            align-items: center;
            padding: .9rem 1.25rem;
            cursor: pointer;
            list-style: none;
            transition: background-color .15s ease;
        }

        .history-panel > summary:hover {
            background: var(--surface-soft);
        }

        .history-panel > summary::-webkit-details-marker {
            display: none;
        }

        .history-icon-wrap {
            display: grid;
            place-items: center;
            width: 38px;
            height: 38px;
            border-radius: 11px;
            background: var(--green-soft);
            border: 1px solid var(--green-border);
            color: var(--green-strong);
            font-size: 1.15rem;
            flex: none;
        }

        .history-toggle-copy {
            min-width: 0;
            flex: 1;
        }

        .history-toggle-copy strong,
        .history-toggle-copy small {
            display: block;
        }

        .history-toggle-copy strong {
            color: var(--text);
            font-size: .95rem;
            font-weight: 800;
        }

        .history-toggle-copy small {
            margin-top: .08rem;
            color: var(--muted);
            font-size: .82rem;
        }

        .history-count {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 28px;
            height: 26px;
            padding: 0 .5rem;
            border-radius: 999px;
            background: var(--surface-soft);
            border: 1px solid var(--border);
            color: var(--text-2);
            font-size: .78rem;
            font-weight: 780;
        }

        .history-caret {
            color: var(--muted);
            font-size: 1.05rem;
            transition: transform .18s ease;
            flex: none;
        }

        .history-panel[open] .history-caret {
            transform: rotate(180deg);
        }

        .history {
            display: grid;
            gap: .6rem;
            padding: .25rem 1.25rem 1.25rem;
        }

        .event {
            display: grid;
            grid-template-columns: 38px minmax(0, 1fr);
            gap: .75rem;
            align-items: center;
            padding: .75rem .85rem;
            border: 1px solid var(--border-soft);
            border-radius: 14px;
            background: var(--surface-elevated);
        }

        .event-icon {
            display: grid;
            width: 38px;
            height: 38px;
            place-items: center;
            border-radius: 11px;
            background: var(--green-soft);
            color: var(--green-strong);
            font-size: 1.12rem;
            flex: none;
        }

        .event-icon.is-warning {
            background: var(--amber-soft);
            color: var(--amber);
        }

        .event-icon.is-danger {
            background: var(--red-soft);
            color: var(--red);
        }

        .event-copy {
            min-width: 0;
        }

        .event-copy p,
        .event-copy small {
            display: block;
            margin: 0;
        }

        .event-copy p {
            color: var(--text);
            font-size: .92rem;
            font-weight: 760;
            line-height: 1.3;
        }

        .event-copy small {
            margin-top: .14rem;
            color: var(--muted);
            font-size: .82rem;
        }

        /* =====================================================
           ACESSO RESTRITO / INDISPONÍVEL
           ===================================================== */

        .restricted {
            display: grid;
            min-height: 260px;
            gap: .7rem;
            place-items: center;
            padding: 2rem 1.25rem;
            text-align: center;
        }

        .restricted-icon {
            display: grid;
            width: 58px;
            height: 58px;
            place-items: center;
            border-radius: 16px;
            background: var(--surface-soft);
            border: 1px solid var(--border);
            color: var(--text-2);
            font-size: 1.6rem;
        }

        .restricted h1 {
            margin: 0;
            font-size: 1.2rem;
            font-weight: 840;
        }

        .restricted p {
            max-width: 440px;
            margin: 0;
            color: var(--text-2);
            font-size: .92rem;
            line-height: 1.55;
        }

        .restricted a {
            margin-top: .25rem;
        }

        /* =====================================================
           MODAIS & BOTTOM SHEETS CAMPO
           ===================================================== */

        .finance-dialog {
            width: min(94vw, 520px);
            max-width: 520px;
            max-height: min(90dvh, 760px);
            margin: auto;
            padding: 0;
            overflow: hidden;
            border: 1px solid var(--border);
            border-radius: 22px;
            background: var(--surface);
            color: var(--text);
            box-shadow: var(--shadow-dialog);
        }

        .finance-dialog::backdrop {
            background: var(--backdrop);
            backdrop-filter: blur(6px);
            -webkit-backdrop-filter: blur(6px);
        }

        .finance-dialog[open] {
            animation: finance-modal-in .22s cubic-bezier(.16, 1, .3, 1);
        }

        .finance-dialog[open]::backdrop {
            animation: finance-backdrop-in .2s ease-out;
        }

        .sheet-grip {
            display: none;
        }

        .dialog-layout {
            display: grid;
            max-height: min(90dvh, 760px);
            grid-template-rows: auto minmax(0, 1fr) auto;
            background: var(--surface);
        }

        .dialog-head {
            display: flex;
            gap: .75rem;
            align-items: center;
            justify-content: space-between;
            padding: 1.05rem 1.2rem;
            border-bottom: 1px solid var(--border);
            background: var(--hero);
        }

        .dialog-title {
            display: grid;
            min-width: 0;
            grid-template-columns: 42px minmax(0, 1fr);
            gap: .7rem;
            align-items: center;
        }

        .dialog-icon {
            display: grid;
            width: 42px;
            height: 42px;
            place-items: center;
            border-radius: 13px;
            background: var(--green-soft);
            border: 1px solid var(--green-border);
            color: var(--green-strong);
            font-size: 1.25rem;
        }

        .dialog-icon.is-danger {
            background: var(--red-soft);
            border-color: var(--red-border);
            color: var(--red);
        }

        .dialog-title-copy {
            min-width: 0;
        }

        .dialog-title-copy small,
        .dialog-title-copy strong {
            display: block;
        }

        .dialog-title-copy small {
            color: var(--muted);
            font-size: .78rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .05em;
        }

        .dialog-title-copy strong {
            margin-top: .08rem;
            color: var(--text);
            font-size: 1.08rem;
            font-weight: 840;
            line-height: 1.2;
        }

        .dialog-close {
            display: grid;
            width: 40px;
            height: 40px;
            place-items: center;
            border: 1px solid var(--border);
            border-radius: 12px;
            background: var(--surface);
            color: var(--text-2);
            cursor: pointer;
            font-size: 1.1rem;
            flex: none;
            transition: background-color .15s ease, color .15s ease, border-color .15s ease;
        }

        .dialog-close:hover {
            background: var(--surface-soft);
            color: var(--text);
            border-color: var(--green-border);
        }

        .dialog-body {
            min-height: 0;
            overflow-y: auto;
            overscroll-behavior: contain;
            padding: 1.15rem 1.2rem;
            background: var(--surface);
        }

        .async-financial-form {
            display: grid;
            gap: .95rem;
        }

        .grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: .85rem;
        }

        .field {
            display: grid;
            min-width: 0;
            gap: .36rem;
        }

        .field.full {
            grid-column: 1 / -1;
        }

        .field > span {
            color: var(--text-2);
            font-size: .84rem;
            font-weight: 720;
        }

        .field input,
        .field select,
        .field textarea {
            width: 100%;
            min-width: 0;
            min-height: 46px;
            padding: .65rem .85rem;
            border: 1px solid var(--border);
            border-radius: 12px;
            outline: 0;
            background: var(--surface-elevated);
            color: var(--text);
            font: inherit;
            font-size: .95rem;
            transition: border-color .15s ease, box-shadow .15s ease, background-color .15s ease;
        }

        .field select {
            appearance: none;
            -webkit-appearance: none;
            padding-right: 2.4rem;
            background-image: linear-gradient(45deg, transparent 50%, var(--muted) 50%), linear-gradient(135deg, var(--muted) 50%, transparent 50%);
            background-position: calc(100% - 17px) calc(50% - 2px), calc(100% - 12px) calc(50% - 2px);
            background-size: 5px 5px, 5px 5px;
            background-repeat: no-repeat;
            cursor: pointer;
        }

        .field textarea {
            min-height: 92px;
            resize: vertical;
        }

        .field input:focus,
        .field select:focus,
        .field textarea:focus {
            border-color: var(--green);
            background: var(--surface);
            box-shadow: 0 0 0 3px var(--green-soft);
        }

        .dialog-facts {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: .65rem;
            margin-bottom: 1rem;
        }

        .dialog-fact {
            padding: .75rem .85rem;
            border: 1px solid var(--border);
            border-radius: 13px;
            background: var(--surface-soft);
        }

        .dialog-fact small,
        .dialog-fact strong {
            display: block;
        }

        .dialog-fact small {
            color: var(--muted);
            font-size: .78rem;
            font-weight: 700;
        }

        .dialog-fact strong {
            margin-top: .16rem;
            color: var(--text);
            font-size: .98rem;
            font-weight: 820;
        }

        .message {
            display: none;
            padding: .78rem .9rem;
            border-radius: 12px;
            font-size: .88rem;
            line-height: 1.45;
        }

        .message.show {
            display: block;
        }

        .message.error {
            border: 1px solid var(--red-border);
            background: var(--red-soft);
            color: var(--red);
        }

        .dialog-foot {
            display: flex;
            gap: .65rem;
            align-items: center;
            justify-content: flex-end;
            padding: .9rem 1.2rem calc(.9rem + env(safe-area-inset-bottom));
            border-top: 1px solid var(--border);
            background: var(--surface-soft);
        }

        .dialog-foot .btn {
            min-height: 46px;
            padding-inline: 1.15rem;
            border-radius: 13px;
            font-size: .92rem;
        }

        @keyframes finance-modal-in {
            from { opacity: 0; transform: translateY(14px) scale(.985); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }

        @keyframes finance-sheet-in {
            from { transform: translateY(100%); }
            to { transform: translateY(0); }
        }

        @keyframes finance-backdrop-in {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        /* =====================================================
           RESPONSIVO MOBILE (BOTTOM SHEETS)
           ===================================================== */

        @media (max-width: 640px) {
            .page {
                width: min(100% - 1rem, 880px);
                padding-top: max(.65rem, env(safe-area-inset-top));
            }

            .topbar {
                padding: .62rem .75rem;
                margin-bottom: .75rem;
                border-radius: 16px;
            }

            .reference-top {
                display: none;
            }

            .document {
                border-radius: 20px;
            }

            .hero {
                grid-template-columns: minmax(0, 1fr) auto;
                padding: 1.1rem;
                gap: .85rem;
            }

            .qr {
                width: 78px;
                height: 78px;
                padding: 5px;
            }

            .document-print-action {
                padding: .85rem 1rem;
            }

            .summary {
                grid-template-columns: 1fr;
                padding: .9rem 1rem;
                gap: .5rem;
            }

            .summary-item {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: .75rem;
                padding: .75rem .9rem;
            }

            .summary-item strong {
                margin-top: 0;
                font-size: 1rem;
            }

            .info-strip {
                grid-template-columns: 1fr;
            }

            .info-item {
                padding: .78rem 1rem;
            }

            .info-item:nth-child(even) {
                border-left: 0;
            }

            .info-item:nth-last-child(2) {
                border-bottom: 1px solid var(--border-soft);
            }

            .action-area {
                padding: 1rem;
            }

            .actions {
                grid-template-columns: 1fr;
            }

            .history-panel > summary {
                padding: .85rem 1rem;
            }

            .history {
                padding: .15rem 1rem 1rem;
            }

            .finance-dialog {
                width: 100%;
                max-width: 100%;
                max-height: 92dvh;
                margin: auto 0 0;
                border-left: 0;
                border-right: 0;
                border-bottom: 0;
                border-radius: 24px 24px 0 0;
            }

            .finance-dialog[open] {
                animation: finance-sheet-in .26s cubic-bezier(.16, 1, .3, 1);
            }

            .dialog-layout {
                max-height: 92dvh;
            }

            .sheet-grip {
                display: block;
                width: 42px;
                height: 4px;
                margin: .55rem auto -.2rem;
                border-radius: 999px;
                background: var(--border);
            }

            .dialog-head {
                padding: .9rem 1.05rem .95rem;
                border-top-left-radius: 24px;
                border-top-right-radius: 24px;
            }

            .dialog-body {
                padding: 1rem 1.05rem;
            }

            .grid {
                grid-template-columns: 1fr;
                gap: .8rem;
            }

            .field.full {
                grid-column: auto;
            }

            .field input,
            .field select,
            .field textarea {
                font-size: 16px;
            }

            .dialog-facts {
                grid-template-columns: 1fr;
            }

            .dialog-foot {
                display: grid;
                grid-template-columns: 1fr 1.35fr;
                padding: .85rem 1.05rem calc(.85rem + env(safe-area-inset-bottom));
            }

            .dialog-foot .btn {
                width: 100%;
            }
        }

        @media (max-width: 420px) {
            .hero {
                grid-template-columns: 1fr;
            }

            .qr-shell {
                justify-items: start;
                grid-template-columns: auto 1fr;
                align-items: center;
                gap: .75rem;
            }

            .qr {
                width: 68px;
                height: 68px;
            }

            .document-print-action {
                grid-template-columns: 1fr;
            }
        }
    </style>
    @include('partials.campo-lume')
</head>

<body>
    <main class="page">
        <header class="topbar">
            <div class="brand">
                <i class="ph-fill ph-receipt"></i>
                <span>Comprovante financeiro</span>
            </div>

            <div class="topbar-right">
                @if($documentView)
                    <span class="reference-top">
                        {{ $documentView['reference'] }}
                    </span>
                @endif
                <button class="receipt-theme" type="button" data-public-theme-toggle aria-label="Alternar tema" title="Alternar tema"><i class="ph-fill ph-moon" data-theme-icon aria-hidden="true"></i></button>
            </div>
        </header>

        @if(!$documentView)
            <section class="document restricted">
                <span
                    class="restricted-icon"
                    aria-hidden="true"
                >
                    <i class="ph-fill ph-file-x"></i>
                </span>

                <h1>Comprovante indisponível</h1>

                <p>
                    Não foi possível localizar este comprovante.
                    Confira a referência utilizada e tente novamente.
                </p>
            </section>
        @else
            <article class="document">
                <section class="hero">
                    <div class="hero-main">
                        <span class="eyebrow">
                            <i class="ph-fill ph-seal-check"></i>
                            Comprovante identificado
                        </span>

                        <div class="reference">
                            {{ $documentView['reference'] }}
                        </div>

                        <h1 class="number">
                            {{
                                $documentView['can_view_details']
                                    ? $documentView['number']
                                    : 'Comprovante financeiro'
                            }}
                        </h1>

                        <div class="hero-finance">
                            @if($documentView['can_view_details'])
                                <div class="amount-block">
                                    <small>Valor total</small>

                                    <div class="amount">
                                        R$ {{ number_format(
                                            $documentView['total'],
                                            2,
                                            ',',
                                            '.'
                                        ) }}
                                    </div>
                                </div>
                            @endif

                            <span
                                class="
                                    status
                                    {{ $documentView['tone'] }}
                                "
                            >
                                {{ $documentView['human_status'] }}
                            </span>
                        </div>
                    </div>

                    <div class="qr-shell">
                        <img
                            class="qr"
                            src="{{ route(
                                'financial-documents.qr',
                                $documentView['identity']->public_id
                            ) }}"
                            alt="QR Code do comprovante"
                        >

                        <small>Referência do documento</small>
                    </div>
                </section>

                @if($documentView['is_equivalent_to_current'])
                    <section class="version-banner is-equivalent">
                        <strong>
                            <i class="ph-fill ph-seal-check" aria-hidden="true"></i>
                            Via histórica equivalente à versão vigente
                        </strong>
                        <span>
                            Este QR Code pertence à versão {{ $documentView['revision'] }}, mas o conteúdo material é idêntico ao da versão {{ $documentView['current_identity']?->revision }} vigente.
                            A via impressa pode ser autenticada para conferência. Pagamentos e outras ações iniciadas por esta página são registrados com segurança na versão vigente.
                            <a href="{{ route('financial-documents.show', $documentView['current_identity']->public_id) }}">Abrir versão vigente</a>.
                        </span>
                    </section>
                @elseif(!$documentView['is_current'])
                    <section class="version-banner is-obsolete">
                        <strong>
                            <i class="ph-fill ph-warning-circle" aria-hidden="true"></i>
                            Este QR Code pertence à versão {{ $documentView['revision'] }} e não valida o documento atual.
                        </strong>
                        <span>
                            {{ $documentView['invalidation_reason'] }}
                            @if($documentView['invalidated_at'])
                                Invalidada em {{ $documentView['invalidated_at']->format('d/m/Y H:i') }}.
                            @endif
                            Solicite ou escaneie o comprovante reemitido, que possui outro código de validação.
                        </span>
                    </section>
                @endif

                @if($documentView['can_view_details'])
                    <div class="document-print-action">
                        <button
                            class="btn is-emerald"
                            type="button"
                            data-open-pdf-document
                            data-pdf-url="{{ route('financial-documents.pdf', $documentView['action_identity']->public_id) }}"
                            data-pdf-title="Comprovante {{ $documentView['reference'] }}"
                            data-pdf-filename="comprovante-{{ \Illuminate\Support\Str::slug($documentView['reference']) }}.pdf"
                        ><i class="ph-fill ph-file-pdf" aria-hidden="true"></i> Abrir em PDF</button>
                        <button
                            class="btn"
                            type="button"
                            data-print-document
                            data-pdf-url="{{ route('financial-documents.pdf', $documentView['action_identity']->public_id) }}"
                            data-pdf-title="Comprovante {{ $documentView['reference'] }}"
                            data-pdf-filename="comprovante-{{ \Illuminate\Support\Str::slug($documentView['reference']) }}.pdf"
                        ><i class="ph-fill ph-printer" aria-hidden="true"></i> Imprimir cobrança</button>
                    </div>
                    <section
                        class="summary"
                        aria-label="Resumo financeiro"
                    >
                        <div class="summary-item">
                            <small>Valor total</small>

                            <strong>
                                R$ {{ number_format(
                                    $documentView['total'],
                                    2,
                                    ',',
                                    '.'
                                ) }}
                            </strong>
                        </div>

                        <div class="summary-item paid">
                            <small>Liquidado</small>

                            <strong>
                                R$ {{ number_format(
                                    $documentView['paid'],
                                    2,
                                    ',',
                                    '.'
                                ) }}
                            </strong>
                        </div>

                        <div class="summary-item balance">
                            <small>Saldo</small>

                            <strong>
                                R$ {{ number_format(
                                    $documentView['balance'],
                                    2,
                                    ',',
                                    '.'
                                ) }}
                            </strong>
                        </div>
                    </section>

                    <section class="info-strip">
                        <div class="info-item">
                            <small>Tipo</small>
                            <strong>{{ $documentView['kind'] }}</strong>
                        </div>

                        <div class="info-item">
                            <small>Parte relacionada</small>
                            <strong>{{ $documentView['party'] }}</strong>
                        </div>

                        <div class="info-item">
                            <small>Origem</small>
                            <strong>
                                {{ $documentView['project'] ?: '—' }}
                            </strong>
                        </div>

                        <div class="info-item">
                            <small>Emissão</small>

                            <strong>
                                {{
                                    $documentView['issued_at']
                                        ?->format('d/m/Y H:i')
                                    ?? '—'
                                }}
                            </strong>
                        </div>
                    </section>

                    @if(
                        $documentView['can_pay']
                        && count($documentView['actions'])
                    )
                        <section class="action-area">
                            <div class="action-area-head">
                                <strong>Ações disponíveis</strong>

                                <span>
                                    Escolha apenas a operação desejada.
                                </span>
                            </div>

                            <div class="actions">
                                @foreach($documentView['actions'] as $action)
                                    <button
                                        class="
                                            btn
                                            {{ $action['primary'] ? 'primary' : '' }}
                                        "
                                        type="button"
                                        data-open-dialog="{{ $action['key'] }}"
                                    >
                                        <i
                                            class="
                                                ph-fill
                                                {{
                                                    $action['key'] === 'pay'
                                                        ? 'ph-currency-circle-dollar'
                                                        : (
                                                            $action['key'] === 'issue_check'
                                                                ? 'ph-file-text'
                                                                : 'ph-handshake'
                                                        )
                                                }}
                                            "
                                        ></i>

                                        {{ $action['label'] }}
                                    </button>
                                @endforeach
                            </div>
                        </section>
                    @endif

                    @if(
                        $documentView['payments']->isNotEmpty()
                        || $documentView['checks']->isNotEmpty()
                    )
                        @php($historyCount = $documentView['checks']->count() + $documentView['payments']->count())
                        <details class="history-panel">
                            <summary class="history-toggle">
                                <span class="history-icon-wrap" aria-hidden="true">
                                    <i class="ph-fill ph-clock-counter-clockwise"></i>
                                </span>

                                <span class="history-toggle-copy">
                                    <strong>Histórico de movimentações</strong>

                                    <small>
                                        Pagamentos e cheques vinculados a este comprovante.
                                    </small>
                                </span>

                                <span class="history-count">{{ $historyCount }}</span>

                                <i
                                    class="ph-fill ph-caret-down history-caret"
                                    aria-hidden="true"
                                ></i>
                            </summary>

                            <div class="history">
                                @foreach($documentView['checks'] as $check)
                                    <div class="event">
                                        <span class="event-icon {{ $check->status === 'cancelled' ? 'is-danger' : ($check->status === 'delivered' ? '' : 'is-warning') }}">
                                            <i class="ph-fill ph-file-text"></i>
                                        </span>

                                        <span class="event-copy">
                                            <p>
                                                Cheque {{ $check->check_number }}
                                                {{
                                                    $check->status === 'delivered'
                                                        ? 'entregue'
                                                        : (
                                                            $check->status === 'cancelled'
                                                                ? 'cancelado'
                                                                : 'emitido'
                                                        )
                                                }}
                                            </p>

                                            <small>
                                                R$ {{ number_format((float) $check->amount, 2, ',', '.') }}
                                                ·
                                                {{ ($check->delivered_at ?? $check->issued_at)?->format('d/m/Y H:i') ?? '—' }}
                                            </small>
                                        </span>
                                    </div>
                                @endforeach

                                @foreach($documentView['payments'] as $payment)
                                    @php
                                        $event = $payment->paymentEvent ?? null;
                                        $rawMethod = $payment->payment_method ?? $event?->payment_method ?? null;
                                        $methodLabel = $rawMethod instanceof \BackedEnum
                                            ? (method_exists($rawMethod, 'getLabel') ? $rawMethod->getLabel() : strtoupper($rawMethod->value))
                                            : (\App\Enums\PaymentMethod::tryFrom(strtolower((string) $rawMethod))?->getLabel() ?? ucfirst((string) ($rawMethod ?: 'Pagamento')));
                                    @endphp

                                    <div class="event">
                                        <span class="event-icon">
                                            <i class="ph-fill ph-currency-circle-dollar"></i>
                                        </span>

                                        <span class="event-copy">
                                            <p>{{ $methodLabel }} confirmado</p>

                                            <small>
                                                R$ {{ number_format((float) $payment->amount, 2, ',', '.') }}
                                                ·
                                                {{ ($payment->payment_date ?? $event?->payment_date)?->format('d/m/Y') ?? '—' }}
                                            </small>
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        </details>
                    @endif
                @else
                    <section class="restricted">
                        <span
                            class="restricted-icon"
                            aria-hidden="true"
                        >
                            <i class="ph-fill ph-lock-key"></i>
                        </span>

                        <h1>Detalhes protegidos</h1>

                        <p>
                            O conteúdo completo deste comprovante
                            está disponível somente para usuários
                            autorizados.
                        </p>

                        @guest
                            <a
                                class="btn primary"
                                href="{{ route('login') }}"
                            >
                                <i class="ph-fill ph-sign-in"></i>
                                Entrar
                            </a>
                        @endguest
                    </section>
                @endif
            </article>
        @endif
    </main>

    @if($documentView && $documentView['can_view_details'])
        @if(collect($documentView['actions'])->contains('key', 'pay'))
            <dialog
                class="finance-dialog"
                id="dialog-pay"
                data-back-close
                aria-label="Registrar pagamento"
            >
                <div class="dialog-layout">
                    <span class="sheet-grip" aria-hidden="true"></span>
                    <header class="dialog-head">
                        <div class="dialog-title">
                            <span class="dialog-icon">
                                <i class="ph-fill ph-currency-circle-dollar"></i>
                            </span>

                            <span class="dialog-title-copy">
                                <small>Financeiro</small>
                                <strong>Registrar pagamento</strong>
                            </span>
                        </div>

                        <button
                            class="dialog-close"
                            type="button"
                            data-close-dialog="pay"
                            aria-label="Fechar"
                        >
                            <i class="ph-fill ph-x"></i>
                        </button>
                    </header>

                    <div class="dialog-body">
                        <form
                            class="async-financial-form"
                            id="form-pay"
                            method="post"
                            action="{{ route(
                                'financial-documents.pay',
                                $documentView['action_identity']->public_id
                            ) }}"
                        >
                            @csrf

                            <input
                                type="hidden"
                                name="operation_key"
                                data-operation-key
                            >

                            <div class="grid">
                                <label class="field">
                                    <span>Valor</span>

                                    <input
                                        type="number"
                                        name="amount"
                                        min="0.01"
                                        max="{{ $documentView['balance'] }}"
                                        step="0.01"
                                        value="{{ number_format(
                                            $documentView['balance'],
                                            2,
                                            '.',
                                            ''
                                        ) }}"
                                        required
                                    >
                                </label>

                                <label class="field">
                                    <span>Data</span>

                                    <input
                                        type="date"
                                        name="payment_date"
                                        value="{{ now()->toDateString() }}"
                                        required
                                    >
                                </label>

                                <label class="field">
                                    <span>Forma de pagamento</span>

                                    <select
                                        name="payment_method"
                                        required
                                    >
                                        @foreach($paymentMethods as $method)
                                            <option value="{{ $method->value }}">
                                                {{ $method->getLabel() }}
                                            </option>
                                        @endforeach
                                    </select>
                                </label>

                                <label class="field">
                                    <span>Conta ou caixa</span>

                                    <select
                                        name="bank_account_id"
                                        required
                                    >
                                        <option value="">Selecione</option>

                                        @foreach($accounts as $account)
                                            <option value="{{ $account->id }}">
                                                {{ $account->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </label>

                                <label class="field full">
                                    <span>Referência do pagamento</span>

                                    <input
                                        name="document_number"
                                        maxlength="100"
                                    >
                                </label>

                                <label class="field full">
                                    <span>Observações</span>

                                    <textarea
                                        name="notes"
                                        maxlength="2000"
                                    ></textarea>
                                </label>
                            </div>

                            <div
                                class="message"
                                role="alert"
                            ></div>
                        </form>
                    </div>

                    <footer class="dialog-foot">
                        <button
                            class="btn"
                            type="button"
                            data-close-dialog="pay"
                        >
                            Cancelar
                        </button>

                        <button
                            class="btn primary"
                            type="submit"
                            form="form-pay"
                        >
                            <i class="ph-fill ph-check-circle"></i>
                            Confirmar pagamento
                        </button>
                    </footer>
                </div>
            </dialog>
        @endif

        @if(collect($documentView['actions'])->contains('key', 'issue_check'))
            <dialog
                class="finance-dialog"
                id="dialog-issue_check"
                data-back-close
                aria-label="Emitir cheque"
            >
                <div class="dialog-layout">
                    <span class="sheet-grip" aria-hidden="true"></span>
                    <header class="dialog-head">
                        <div class="dialog-title">
                            <span class="dialog-icon">
                                <i class="ph-fill ph-file-text"></i>
                            </span>

                            <span class="dialog-title-copy">
                                <small>Financeiro</small>
                                <strong>Emitir cheque</strong>
                            </span>
                        </div>

                        <button
                            class="dialog-close"
                            type="button"
                            data-close-dialog="issue_check"
                            aria-label="Fechar"
                        >
                            <i class="ph-fill ph-x"></i>
                        </button>
                    </header>

                    <div class="dialog-body">
                        <form
                            class="async-financial-form"
                            id="form-issue_check"
                            method="post"
                            action="{{ route(
                                'financial-documents.checks.issue',
                                $documentView['action_identity']->public_id
                            ) }}"
                        >
                            @csrf

                            <input
                                type="hidden"
                                name="operation_key"
                                data-operation-key
                            >

                            <div class="grid">
                                <label class="field">
                                    <span>Valor do cheque</span>

                                    <input
                                        type="number"
                                        name="amount"
                                        min="0.01"
                                        max="{{ $documentView['balance'] }}"
                                        step="0.01"
                                        value="{{ number_format(
                                            $documentView['balance'],
                                            2,
                                            '.',
                                            ''
                                        ) }}"
                                        required
                                    >
                                </label>

                                <label class="field">
                                    <span>Número do cheque</span>

                                    <input
                                        name="check_number"
                                        maxlength="80"
                                        required
                                    >
                                </label>

                                <label class="field">
                                    <span>Banco</span>

                                    <input
                                        name="bank_name"
                                        maxlength="120"
                                        required
                                    >
                                </label>

                                <label class="field">
                                    <span>Conta/agência</span>

                                    <input
                                        name="account_reference"
                                        maxlength="120"
                                    >
                                </label>

                                <label class="field">
                                    <span>Data de emissão</span>

                                    <input
                                        type="date"
                                        name="issue_date"
                                        value="{{ now()->toDateString() }}"
                                        required
                                    >
                                </label>

                                <label class="field">
                                    <span>Previsão de entrega</span>

                                    <input
                                        type="date"
                                        name="expected_delivery_date"
                                    >
                                </label>

                                <label class="field full">
                                    <span>Observações</span>

                                    <textarea
                                        name="notes"
                                        maxlength="2000"
                                    ></textarea>
                                </label>
                            </div>

                            <div
                                class="message"
                                role="alert"
                            ></div>
                        </form>
                    </div>

                    <footer class="dialog-foot">
                        <button
                            class="btn"
                            type="button"
                            data-close-dialog="issue_check"
                        >
                            Cancelar
                        </button>

                        <button
                            class="btn primary"
                            type="submit"
                            form="form-issue_check"
                        >
                            <i class="ph-fill ph-file-text"></i>
                            Emitir cheque
                        </button>
                    </footer>
                </div>
            </dialog>
        @endif

        @if($documentView['pending_check'])
            <dialog
                class="finance-dialog"
                id="dialog-deliver_check"
                data-back-close
                aria-label="Confirmar entrega do cheque"
            >
                <div class="dialog-layout">
                    <span class="sheet-grip" aria-hidden="true"></span>
                    <header class="dialog-head">
                        <div class="dialog-title">
                            <span class="dialog-icon">
                                <i class="ph-fill ph-handshake"></i>
                            </span>

                            <span class="dialog-title-copy">
                                <small>Cheque</small>
                                <strong>Confirmar entrega</strong>
                            </span>
                        </div>

                        <button
                            class="dialog-close"
                            type="button"
                            data-close-dialog="deliver_check"
                            aria-label="Fechar"
                        >
                            <i class="ph-fill ph-x"></i>
                        </button>
                    </header>

                    <div class="dialog-body">
                        <div class="dialog-facts">
                            <div class="dialog-fact">
                                <small>Número</small>

                                <strong>
                                    {{ $documentView['pending_check']->check_number }}
                                </strong>
                            </div>

                            <div class="dialog-fact">
                                <small>Valor</small>

                                <strong>
                                    R$ {{ number_format(
                                        (float) $documentView['pending_check']->amount,
                                        2,
                                        ',',
                                        '.'
                                    ) }}
                                </strong>
                            </div>
                        </div>

                        <form
                            class="async-financial-form"
                            id="form-deliver_check"
                            method="post"
                            action="{{ route(
                                'financial-documents.checks.deliver',
                                [
                                    $documentView['action_identity']->public_id,
                                    $documentView['pending_check'],
                                ]
                            ) }}"
                        >
                            @csrf

                            <input
                                type="hidden"
                                name="operation_key"
                                data-operation-key
                            >

                            <div class="grid">
                                <label class="field">
                                    <span>Data da entrega</span>

                                    <input
                                        type="date"
                                        name="payment_date"
                                        value="{{ now()->toDateString() }}"
                                        required
                                    >
                                </label>

                                <label class="field">
                                    <span>Conta ou caixa</span>

                                    <select
                                        name="bank_account_id"
                                        required
                                    >
                                        <option value="">Selecione</option>

                                        @foreach($accounts as $account)
                                            <option value="{{ $account->id }}">
                                                {{ $account->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </label>

                                <label class="field full">
                                    <span>Observações da entrega</span>

                                    <textarea
                                        name="notes"
                                        maxlength="2000"
                                    ></textarea>
                                </label>
                            </div>

                            <div
                                class="message"
                                role="alert"
                            ></div>
                        </form>
                    </div>

                    <footer class="dialog-foot">
                        <button
                            class="btn"
                            type="button"
                            data-close-dialog="deliver_check"
                        >
                            Cancelar
                        </button>

                        <button
                            class="btn primary"
                            type="submit"
                            form="form-deliver_check"
                        >
                            <i class="ph-fill ph-handshake"></i>
                            Confirmar entrega
                        </button>
                    </footer>
                </div>
            </dialog>

            <dialog
                class="finance-dialog"
                id="dialog-cancel_check"
                data-back-close
                aria-label="Cancelar cheque"
            >
                <div class="dialog-layout">
                    <span class="sheet-grip" aria-hidden="true"></span>
                    <header class="dialog-head">
                        <div class="dialog-title">
                            <span class="dialog-icon is-danger">
                                <i class="ph-fill ph-x-circle"></i>
                            </span>

                            <span class="dialog-title-copy">
                                <small>Cheque</small>
                                <strong>Cancelar cheque</strong>
                            </span>
                        </div>

                        <button
                            class="dialog-close"
                            type="button"
                            data-close-dialog="cancel_check"
                            aria-label="Fechar"
                        >
                            <i class="ph-fill ph-x"></i>
                        </button>
                    </header>

                    <div class="dialog-body">
                        <form
                            class="async-financial-form"
                            id="form-cancel_check"
                            method="post"
                            action="{{ route(
                                'financial-documents.checks.cancel',
                                [
                                    $documentView['action_identity']->public_id,
                                    $documentView['pending_check'],
                                ]
                            ) }}"
                        >
                            @csrf

                            <label class="field">
                                <span>Motivo do cancelamento</span>

                                <textarea
                                    name="reason"
                                    minlength="5"
                                    maxlength="1000"
                                    required
                                ></textarea>
                            </label>

                            <div
                                class="message"
                                role="alert"
                            ></div>
                        </form>
                    </div>

                    <footer class="dialog-foot">
                        <button
                            class="btn"
                            type="button"
                            data-close-dialog="cancel_check"
                        >
                            Voltar
                        </button>

                        <button
                            class="btn danger"
                            type="submit"
                            form="form-cancel_check"
                        >
                            <i class="ph-fill ph-x-circle"></i>
                            Confirmar cancelamento
                        </button>
                    </footer>
                </div>
            </dialog>
        @endif
    @endif

    <script>
        const uuid = () =>
            globalThis.crypto?.randomUUID?.()
            || 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'
                .replace(
                    /[xy]/g,
                    character => {
                        const random =
                            Math.random() * 16
                            | 0;

                        return (
                            character === 'x'
                                ? random
                                : (
                                    random & 3
                                    | 8
                                )
                        ).toString(16);
                    }
                );

        document
            .querySelectorAll(
                '[data-operation-key]'
            )
            .forEach(input => {
                input.value ||= uuid();
            });

        const openDocumentPdf = async (button, { fallbackToPrint = false } = {}) => {
            const pdfUrl = button.dataset.pdfUrl;
            const title = button.dataset.pdfTitle || 'Comprovante Sinorb';
            const fileName = button.dataset.pdfFilename || 'comprovante.pdf';
            const activeTheme = document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light';
            const nativeDoc = window.Capacitor?.isNativePlatform?.() ? window.Capacitor?.Plugins?.NativeDocument : null;
            const isMobile = /Android|iPhone|iPad|iPod/i.test(navigator.userAgent || '');

            if (!pdfUrl) {
                if (fallbackToPrint) window.print();
                return;
            }
            if (fallbackToPrint && !nativeDoc?.openPdf && !isMobile) {
                window.print();
                return;
            }

            const originalHtml = button.innerHTML;
            button.disabled = true;
            button.textContent = 'Abrindo PDF…';
            try {
                const response = await fetch(pdfUrl, { credentials: 'same-origin', cache: 'no-store' });
                if (!response.ok) throw new Error('Não foi possível gerar o PDF.');
                const blob = await response.blob();
                if (nativeDoc?.openPdf) {
                    const base64 = await new Promise((resolve, reject) => {
                        const reader = new FileReader();
                        reader.onload = () => resolve(String(reader.result || '').split(',')[1] || '');
                        reader.onerror = () => reject(reader.error || new Error('Falha ao ler PDF.'));
                        reader.readAsDataURL(blob);
                    });
                    await nativeDoc.openPdf({
                        base64,
                        fileName,
                        title,
                        relativePath: 'Comprovantes/Verificacao',
                        origin: 'financial-document',
                        theme: activeTheme,
                    });
                } else {
                    const blobUrl = URL.createObjectURL(blob);
                    window.open(blobUrl, '_blank', 'noopener');
                    window.setTimeout(() => URL.revokeObjectURL(blobUrl), 60000);
                }
            } catch (error) {
                if (fallbackToPrint && !nativeDoc?.openPdf) {
                    window.print();
                    return;
                }
                alert(error?.message || 'Não foi possível abrir o PDF do comprovante.');
            } finally {
                button.disabled = false;
                button.innerHTML = originalHtml;
            }
        };

        const openPdfButton = document.querySelector('[data-open-pdf-document]');
        openPdfButton?.addEventListener('click', () => openDocumentPdf(openPdfButton, { fallbackToPrint: false }));

        const printButton = document.querySelector('[data-print-document]');
        printButton?.addEventListener('click', () => openDocumentPdf(printButton, { fallbackToPrint: true }));

        const dialogs = [
            ...document.querySelectorAll(
                '.finance-dialog'
            ),
        ];

        const directCloseDialog = dialog => {
            if (!dialog) {
                return;
            }

            if (
                typeof dialog.close
                    === 'function'
                && dialog.open
            ) {
                dialog.close();
            } else {
                dialog.removeAttribute(
                    'open'
                );
            }
        };

        const openDialog = key => {
            const dialog =
                document.getElementById(
                    `dialog-${key}`
                );

            if (!dialog) {
                return;
            }

            dialogs.forEach(other => {
                if (other !== dialog) {
                    directCloseDialog(other);
                }
            });

            if (
                typeof dialog.showModal
                    === 'function'
            ) {
                dialog.showModal();
            } else {
                dialog.setAttribute(
                    'open',
                    ''
                );
            }

            if (
                history.state
                    ?.financialDialog
                !== key
            ) {
                history.pushState(
                    {
                        ...(history.state || {}),
                        financialDialog: key,
                    },
                    '',
                    window.location.href
                );
            }
        };

        const requestCloseDialog = key => {
            const dialog =
                document.getElementById(
                    `dialog-${key}`
                );

            if (!dialog) {
                return;
            }

            if (
                history.state
                    ?.financialDialog
                === key
            ) {
                history.back();
                return;
            }

            directCloseDialog(dialog);
        };

        document
            .querySelectorAll(
                '[data-open-dialog]'
            )
            .forEach(button => {
                button.addEventListener(
                    'click',
                    () => {
                        openDialog(
                            button.dataset
                                .openDialog
                        );
                    }
                );
            });

        document
            .querySelectorAll(
                '[data-close-dialog]'
            )
            .forEach(button => {
                button.addEventListener(
                    'click',
                    () => {
                        requestCloseDialog(
                            button.dataset
                                .closeDialog
                        );
                    }
                );
            });

        dialogs.forEach(dialog => {
            dialog.addEventListener(
                'click',
                event => {
                    if (event.target !== dialog) return;
                    const key = dialog.id.replace('dialog-', '');
                    requestCloseDialog(key);
                }
            );
            dialog.addEventListener(
                'cancel',
                event => {
                    event.preventDefault();

                    const key =
                        dialog.id.replace(
                            'dialog-',
                            ''
                        );

                    requestCloseDialog(key);
                }
            );
        });

        window.addEventListener(
            'popstate',
            () => {
                dialogs.forEach(dialog => {
                    if (
                        dialog.hasAttribute(
                            'open'
                        )
                        && history.state
                            ?.financialDialog
                            !== dialog.id.replace(
                                'dialog-',
                                ''
                            )
                    ) {
                        directCloseDialog(
                            dialog
                        );
                    }
                });
            }
        );

        document
            .querySelectorAll(
                '.async-financial-form'
            )
            .forEach(form => {
                form.addEventListener(
                    'submit',
                    async event => {
                        event.preventDefault();

                        const submitButton =
                            document.querySelector(
                                `[form="${form.id}"]`
                            )
                            || form.querySelector(
                                '[type="submit"]'
                            );

                        const message =
                            form.querySelector(
                                '.message'
                            );

                        if (submitButton) {
                            submitButton.disabled =
                                true;
                        }

                        if (message) {
                            message.className =
                                'message';

                            message.textContent =
                                '';
                        }

                        try {
                            const response =
                                await fetch(
                                    form.action,
                                    {
                                        method:
                                            'POST',

                                        body:
                                            new FormData(
                                                form
                                            ),

                                        headers: {
                                            Accept:
                                                'application/json',

                                            'X-Requested-With':
                                                'XMLHttpRequest',
                                        },
                                    }
                                );

                            const payload =
                                await response
                                    .json()
                                    .catch(
                                        () => ({})
                                    );

                            if (!response.ok) {
                                const errors =
                                    Object
                                        .values(
                                            payload.errors
                                            || {}
                                        )
                                        .flat();

                                throw new Error(
                                    errors.join(' ')
                                    || payload.message
                                    || 'Não foi possível concluir a operação.'
                                );
                            }

                            window.location.reload();
                        } catch (error) {
                            if (message) {
                                message.textContent =
                                    error.message;

                                message.className =
                                    'message error show';
                            }

                            const operationKey =
                                form.querySelector(
                                    '[data-operation-key]'
                                );

                            if (operationKey) {
                                operationKey.value =
                                    uuid();
                            }
                        } finally {
                            if (submitButton) {
                                submitButton.disabled =
                                    false;
                            }
                        }
                    }
                );
            });
    </script>
</body>
</html>
