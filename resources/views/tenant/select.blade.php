<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="light">
<head>
    @auth
        <script>
            try { localStorage.setItem('sgc-has-signed-in', '1'); } catch {}
        </script>
    @endauth
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#173c2e">

    <link rel="manifest" href="/manifest.json?v=campo">
    <link rel="icon" href="/assets/favicon.ico?v=campo-light" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="/assets/favicon-32.png?v=campo-light">
    <link rel="icon" type="image/png" sizes="16x16" href="/assets/favicon-16.png?v=campo-light">
    <link rel="apple-touch-icon" sizes="180x180" href="/assets/favicon-180.png?v=campo-mark">
    @include('components.campo-public-theme')

    <title>Escolher organização - {{ config('brand.name') }}</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800" rel="stylesheet">

    @php
        $nativePushConfig = [
            'nativePushStoreUrl' => route('notifications.push.devices.store'),
            'nativePushDestroyUrl' => route('notifications.push.devices.destroy'),
            'nativePushBindingScope' => hash_hmac('sha256', auth()->id().'|'.request()->session()->getId(), (string) config('app.key')),
        ];
    @endphp
    <script>
        window.SgcPwaConfig = @json($nativePushConfig);
    </script>

    @vite([
        'resources/css/app.css',
        'resources/js/app.js'
    ])

    <style>
        :root {
            --select-green: #165b42;
            --select-green-dark: #0f3f2e;
            --select-green-hover: #1b6c4f;
            --select-green-soft: #e7f3ec;
            --select-green-border: #b8d8c6;
            --select-accent: #cfe866;
            --select-on-accent: #173c2e;
            --select-ring: rgb(22 121 86 / .24);
            --select-sage: #2d6a56;
            --select-sage-soft: #eaf2ee;
            --select-moss: #3d6347;
            --select-moss-soft: #edf3ea;
            --select-olive: #566334;
            --select-olive-soft: #f2f4e8;
            --select-red: #a9362f;
            --select-red-soft: #fef2f1;
            --select-red-border: #f0c2be;
            --select-text: var(--ui-color-text, #14261e);
            --select-secondary: var(--ui-color-text-secondary, #53685e);
            --select-muted-text: var(--ui-color-text-muted, #78887f);
            --select-border: var(--ui-color-border, #dce5dd);
            --select-border-strong: var(--ui-color-border-strong, #b8c9bc);
            --select-surface: var(--ui-color-surface, #fffefb);
            --select-soft: var(--ui-color-surface-soft, #f3f7f2);
            --select-canvas: var(--ui-color-canvas, #f4f6f1);
            --safe-top: env(safe-area-inset-top, 0px);
            --safe-right: env(safe-area-inset-right, 0px);
            --safe-bottom: env(safe-area-inset-bottom, 0px);
            --safe-left: env(safe-area-inset-left, 0px);
            --select-shadow: 0 24px 60px rgb(15 41 31 / .085), 0 2px 8px rgb(15 41 31 / .03);
            --select-shadow-sm: 0 10px 24px rgb(15 41 31 / .08);
            --ease: cubic-bezier(.22, 1, .36, 1);
        }

        html[data-theme="dark"] {
            --select-green: #42b883;
            --select-green-dark: #1f7a57;
            --select-green-hover: #258d65;
            --select-green-soft: #1a2d27;
            --select-green-border: #2d5547;
            --select-ring: rgb(74 202 146 / .3);
            --select-sage: #73c7a2;
            --select-sage-soft: #1c2e29;
            --select-moss: #8fc99a;
            --select-moss-soft: #1d2d22;
            --select-olive: #cfe866;
            --select-olive-soft: #252e1e;
            --select-red: #f4b7b2;
            --select-red-soft: #2f1b19;
            --select-red-border: #6b3430;
            --select-shadow: 0 26px 64px rgb(0 0 0 / .42);
            --select-shadow-sm: 0 12px 26px rgb(0 0 0 / .28);
        }

        *, *::before, *::after { box-sizing: border-box; }

        html,
        body {
            width: 100dvw;
            min-width: 320px;
            height: 100dvh;
            min-height: 100dvh;
        }

        html {
            overflow: hidden;
            background: var(--select-canvas);
            -webkit-text-size-adjust: 100%;
        }

        body {
            margin: 0;
            overflow: hidden;
            background: var(--select-canvas);
            color: var(--select-text);
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            font-size: 16px;
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
            text-rendering: optimizeLegibility;
            overscroll-behavior: none;
        }

        button, input { min-width: 0; font: inherit; -webkit-tap-highlight-color: transparent; }
        img { display: block; max-width: 100%; }

        html body button:focus-visible,
        html body input:focus-visible {
            outline: none !important;
            box-shadow: 0 0 0 3px var(--select-ring);
        }

        [hidden] { display: none !important; }

        .select-ambient {
            position: fixed;
            inset: 0;
            z-index: 0;
            overflow: hidden;
            pointer-events: none;
        }
        .select-ambient-glow {
            position: absolute;
            border-radius: 999px;
            filter: blur(88px);
            opacity: .24;
        }
        .select-ambient-glow--one {
            top: -14rem;
            left: -12rem;
            width: 34rem;
            height: 34rem;
            background: radial-gradient(circle, #79b899 0%, #2a6e51 48%, transparent 72%);
        }
        .select-ambient-glow--two {
            right: -14rem;
            bottom: -14rem;
            width: 36rem;
            height: 36rem;
            background: radial-gradient(circle, #cfe866 0%, #2d6a56 50%, transparent 74%);
            opacity: .14;
        }
        html[data-theme="dark"] .select-ambient-glow--one { opacity: .16; }
        html[data-theme="dark"] .select-ambient-glow--two { opacity: .11; }

        .select-page {
            position: relative;
            z-index: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            height: 100vh;
            height: 100dvh;
            overflow-y: auto;
            padding: max(18px, var(--safe-top)) max(16px, var(--safe-right))
                max(18px, var(--safe-bottom)) max(16px, var(--safe-left));
        }

        .select-shell {
            position: relative;
            isolation: isolate;
            overflow: hidden;
            flex: none;
            width: min(100%, 560px);
            margin-block: auto;
            border: 1px solid var(--select-border);
            border-radius: 24px;
            background: var(--select-surface);
            box-shadow: var(--select-shadow);
            animation: select-rise-in 420ms var(--ease) both;
        }
        .select-shell::before {
            position: absolute;
            top: 0;
            right: 0;
            left: 0;
            z-index: 2;
            height: 3px;
            background: linear-gradient(90deg, #173c2e 0%, #165b42 62%, #cfe866 100%);
            content: "";
            pointer-events: none;
        }

        .select-content {
            display: grid;
            min-width: 0;
            gap: 1.15rem;
            padding: 1.5rem 1.55rem 1.4rem;
        }

        .select-brand {
            display: grid;
            min-width: 0;
            grid-template-columns: minmax(0, 1fr) auto auto;
            gap: .55rem;
            align-items: center;
        }

        .brand-copy {
            display: grid;
            justify-items: start;
            min-width: 0;
            gap: .28rem;
        }

        .brand-copy > span {
            display: block;
            max-width: 100%;
            overflow: hidden;
            color: var(--select-muted-text);
            font-size: .74rem;
            font-weight: 560;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .logout-form { display: contents; }

        .select-brand :is(.campo-public-theme-toggle, .logout-button),
        .search-toggle {
            display: grid;
            width: 38px;
            height: 38px;
            flex: 0 0 38px;
            place-items: center;
            padding: 0;
            border: 1px solid var(--select-border);
            border-radius: 12px;
            background: var(--select-surface);
            color: var(--select-secondary);
            cursor: pointer;
            transition:
                border-color 160ms ease,
                background-color 160ms ease,
                color 160ms ease,
                transform 160ms ease;
        }

        .select-brand .campo-public-theme-toggle:hover {
            border-color: var(--select-green-border);
            background: var(--select-green-soft);
            color: var(--select-green);
        }

        .logout-button:hover,
        .logout-button:focus-visible {
            border-color: var(--select-red-border);
            background: var(--select-red-soft);
            color: var(--select-red);
            outline: none;
            transform: translateX(1px);
        }

        .select-heading {
            position: relative;
            isolation: isolate;
            overflow: hidden;
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            align-items: end;
            justify-items: start;
            gap: .85rem;
            padding: clamp(1.15rem, 4vw, 1.55rem);
            border: 0;
            border-radius: 18px;
            background: linear-gradient(135deg, #165b42 0%, #0f3f2e 100%);
            color: #f3f7f2;
            box-shadow: 0 14px 32px rgb(15 63 46 / .2);
            text-align: left;
        }
        .select-heading::before {
            position: absolute;
            inset: 0;
            z-index: -1;
            pointer-events: none;
            background: radial-gradient(circle at 100% 145%, transparent 58px, #cfe866 59px, transparent 60px 86px, #cfe866 87px, transparent 88px 116px, #cfe866 117px, transparent 118px);
            opacity: .14;
            content: "";
        }

        .heading-copy { min-width: 0; }

        .select-eyebrow {
            display: inline-flex;
            align-items: center;
            gap: .4rem;
            margin-bottom: .55rem;
            padding: .24rem .64rem;
            border: 1px solid rgb(255 255 255 / .16);
            border-radius: 999px;
            background: rgb(255 255 255 / .1);
            color: #e6f2e8;
            font-size: .64rem;
            font-weight: 700;
            letter-spacing: .06em;
            text-transform: uppercase;
        }
        .select-eyebrow-dot {
            width: .38rem;
            height: .38rem;
            border-radius: 50%;
            background: var(--select-accent);
        }

        .select-heading h1 {
            margin: 0;
            color: #ffffff;
            font-size: clamp(1.38rem, 4.8vw, 1.82rem);
            font-weight: 780;
            letter-spacing: -.032em;
            line-height: 1.12;
        }

        .select-heading p {
            margin: .38rem 0 0;
            color: rgb(235 245 237 / .82);
            font-size: .82rem;
            font-weight: 500;
            line-height: 1.42;
        }

        .tenant-count {
            display: inline-flex;
            min-height: 28px;
            gap: .3rem;
            align-items: center;
            padding: .26rem .68rem;
            border-radius: 999px;
            background: var(--select-accent);
            color: var(--select-on-accent);
            font-size: .69rem;
            font-weight: 780;
            white-space: nowrap;
        }

        .feedback-icon,
        .organization-logo-wrap,
        .empty-icon,
        .transition-symbol {
            display: grid;
            flex: 0 0 auto;
            place-items: center;
        }

        .feedback {
            display: grid;
            min-width: 0;
            grid-template-columns: auto minmax(0, 1fr);
            gap: .65rem;
            align-items: start;
            padding: .78rem .85rem;
            border: 1px solid var(--select-red-border);
            border-radius: 14px;
            background: var(--select-red-soft);
            color: var(--select-red);
        }

        .feedback-icon {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            background: rgb(255 255 255 / .7);
            color: var(--select-red);
        }
        html[data-theme="dark"] .feedback-icon { background: rgb(0 0 0 / .24); }

        .feedback-copy,
        .feedback-copy strong,
        .feedback-copy span { display: block; min-width: 0; }

        .feedback-copy strong {
            font-size: .8rem;
            font-weight: 760;
            line-height: 1.35;
        }

        .feedback-copy span {
            margin-top: .1rem;
            font-size: .74rem;
            line-height: 1.45;
            opacity: .9;
        }

        .organization-section {
            display: grid;
            min-width: 0;
            gap: .68rem;
        }

        .organization-toolbar {
            display: grid;
            min-width: 0;
            grid-template-columns: minmax(0, 1fr) auto;
            gap: .6rem;
            align-items: center;
        }

        .organization-toolbar h2 {
            margin: 0;
            color: var(--select-text);
            font-size: .82rem;
            font-weight: 760;
            letter-spacing: -.01em;
            line-height: 1.35;
        }

        .search-toggle {
            width: 34px;
            height: 34px;
            flex: 0 0 34px;
            border-radius: 10px;
        }

        .search-toggle:hover,
        .search-toggle:focus-visible,
        .search-toggle[aria-expanded="true"] {
            border-color: var(--select-green-border);
            background: var(--select-green-soft);
            color: var(--select-green);
            outline: none;
        }

        .search-area { animation: search-in 160ms var(--ease) both; }

        @keyframes search-in {
            from { opacity: 0; transform: translateY(-4px); }
            to { opacity: 1; transform: none; }
        }

        .search-field { position: relative; }

        .search-field-icon {
            position: absolute;
            z-index: 1;
            top: 50%;
            left: .78rem;
            display: grid;
            place-items: center;
            color: var(--select-muted-text);
            transform: translateY(-50%);
            pointer-events: none;
        }

        .organization-search {
            width: 100%;
            min-height: 44px;
            padding: .58rem .8rem .58rem 2.35rem;
            border: 1px solid var(--select-border);
            border-radius: 13px;
            background: var(--select-soft);
            color: var(--select-text);
            font-size: .84rem;
            outline: none;
            transition:
                border-color 160ms ease,
                background-color 160ms ease,
                box-shadow 160ms ease;
        }

        .organization-search::placeholder { color: var(--select-muted-text); }

        .organization-search:focus {
            border-color: var(--select-green);
            background: var(--select-surface);
            box-shadow: 0 0 0 3px var(--select-ring);
        }

        .organization-list {
            display: grid;
            min-width: 0;
            gap: .62rem;
        }

        .organization-list.is-scrollable {
            max-height: min(40dvh, 340px);
            overflow-x: hidden;
            overflow-y: auto;
            padding-right: .3rem;
            scrollbar-color: var(--select-border-strong) transparent;
            scrollbar-width: thin;
        }

        .organization-form { min-width: 0; }

        .organization-option {
            --tenant-tone: var(--select-green);
            --tenant-soft: var(--select-green-soft);
            position: relative;
            display: grid;
            width: 100%;
            min-height: 66px;
            grid-template-columns: auto minmax(0, 1fr) auto;
            gap: .82rem;
            align-items: center;
            padding: .75rem .9rem;
            overflow: hidden;
            border: 1px solid var(--select-border);
            border-radius: 16px;
            background: var(--select-surface);
            color: var(--select-text);
            cursor: pointer;
            text-align: left;
            box-shadow: 0 2px 8px rgb(15 41 31 / .035);
            transition:
                border-color 180ms ease,
                background-color 180ms ease,
                box-shadow 180ms ease,
                transform 180ms var(--ease);
        }

        .organization-option.tone-blue {
            --tenant-tone: var(--select-sage);
            --tenant-soft: var(--select-sage-soft);
        }

        .organization-option.tone-violet {
            --tenant-tone: var(--select-moss);
            --tenant-soft: var(--select-moss-soft);
        }

        .organization-option.tone-amber {
            --tenant-tone: var(--select-olive);
            --tenant-soft: var(--select-olive-soft);
        }

        .organization-option:hover,
        .organization-option:focus-visible {
            border-color: var(--select-green-border);
            background: var(--select-soft);
            outline: none;
            box-shadow: var(--select-shadow-sm);
            transform: translateY(-1px);
        }

        .organization-option:active { transform: scale(.99); }

        .organization-option:disabled {
            cursor: wait;
            opacity: .58;
            box-shadow: none;
            transform: none;
        }

        .organization-logo-wrap,
        .organization-logo,
        .organization-logo-fallback {
            width: 46px;
            height: 46px;
            border-radius: 13px;
        }

        .organization-logo-wrap {
            overflow: hidden;
            border: 1px solid var(--select-border);
            background: var(--tenant-soft);
        }

        .organization-logo { object-fit: contain; padding: 3px; }

        .organization-logo-fallback {
            display: grid;
            place-items: center;
            background: var(--tenant-soft);
            color: var(--tenant-tone);
            font-size: .82rem;
            font-weight: 820;
            letter-spacing: -.02em;
        }

        .organization-logo-fallback.is-hidden { display: none; }

        .organization-info,
        .organization-name,
        .organization-slug { display: block; min-width: 0; }

        .organization-name {
            overflow: hidden;
            color: var(--select-text);
            font-size: .9rem;
            font-weight: 740;
            line-height: 1.3;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .organization-slug {
            margin-top: .12rem;
            overflow: hidden;
            color: var(--select-muted-text);
            font-size: .74rem;
            font-weight: 500;
            line-height: 1.35;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .organization-end {
            display: grid;
            width: 30px;
            height: 30px;
            place-items: center;
            border-radius: 10px;
            color: var(--select-muted-text);
            transition: background-color 160ms ease, color 160ms ease, transform 160ms var(--ease);
        }

        .organization-option:hover .organization-end,
        .organization-option:focus-visible .organization-end {
            background: var(--tenant-soft);
            color: var(--tenant-tone);
            transform: translateX(2px);
        }

        .organization-option[aria-busy="true"]::after {
            position: absolute;
            top: 0;
            bottom: 0;
            left: -34%;
            width: 30%;
            background: linear-gradient(90deg, transparent, rgb(22 121 86 / .12), transparent);
            content: "";
            animation: option-scan 1.1s ease-in-out infinite;
            pointer-events: none;
        }

        @keyframes option-scan {
            from { left: -34%; }
            to { left: 112%; }
        }

        .empty-state {
            display: grid;
            justify-items: center;
            padding: 1.45rem 1rem;
            border: 1px dashed var(--select-border-strong);
            border-radius: 16px;
            background: var(--select-soft);
            text-align: center;
        }

        .empty-icon {
            width: 44px;
            height: 44px;
            margin-bottom: .55rem;
            border-radius: 13px;
            background: var(--select-green-soft);
            color: var(--select-green);
        }

        .empty-state strong {
            color: var(--select-text);
            font-size: .86rem;
            font-weight: 760;
        }

        .empty-state p {
            max-width: 32ch;
            margin: .2rem 0 0;
            color: var(--select-secondary);
            font-size: .76rem;
            line-height: 1.45;
        }

        .organization-transition {
            position: fixed;
            z-index: 40;
            inset: 0;
            display: grid;
            place-items: center;
            padding: 1rem;
            visibility: hidden;
            background: rgb(14 32 25 / .48);
            opacity: 0;
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            transition: opacity 200ms var(--ease), visibility 200ms var(--ease);
        }

        .organization-transition.active { visibility: visible; opacity: 1; }

        .transition-panel {
            display: grid;
            width: min(calc(100dvw - 32px), 360px);
            justify-items: center;
            padding: 2rem 1.65rem 1.65rem;
            border: 1px solid var(--select-border);
            border-radius: 24px;
            background: var(--select-surface);
            box-shadow: 0 24px 64px rgb(10 30 22 / .24);
            text-align: center;
            transform: translateY(12px) scale(.97);
            transition: transform 240ms var(--ease);
        }

        .organization-transition.active .transition-panel { transform: none; }

        .transition-symbol {
            position: relative;
            width: 78px;
            height: 78px;
            margin-bottom: 1.15rem;
            overflow: visible;
            border-radius: 50%;
            background: var(--select-green-soft);
        }

        .transition-symbol::after {
            position: absolute;
            inset: -6px;
            border: 3px solid transparent;
            border-top-color: var(--select-green);
            border-right-color: var(--select-green-border);
            border-radius: 50%;
            content: "";
            animation: transition-spin 1.1s linear infinite;
        }

        .transition-symbol > img {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            object-fit: contain;
        }

        .transition-panel strong {
            max-width: 100%;
            overflow: hidden;
            color: var(--select-text);
            font-size: 1rem;
            font-weight: 760;
            line-height: 1.35;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .transition-panel p {
            margin: .22rem 0 1.05rem;
            color: var(--select-secondary);
            font-size: .8rem;
        }

        .transition-track {
            width: min(100%, 13rem);
            height: 4px;
            overflow: hidden;
            border-radius: 999px;
            background: var(--select-green-soft);
        }

        .transition-progress {
            width: 42%;
            height: 100%;
            border-radius: inherit;
            background: linear-gradient(90deg, var(--select-green-dark), var(--select-green));
            animation: transition-progress 1.2s ease-in-out infinite;
        }

        @keyframes select-rise-in {
            from { opacity: 0; transform: translateY(12px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes transition-spin {
            to { transform: rotate(360deg); }
        }

        @keyframes transition-progress {
            from { transform: translateX(-115%); }
            to { transform: translateX(255%); }
        }

        .select-icon-sprite { position: absolute; width: 0; height: 0; overflow: hidden; }
        .select-icon { display: block; flex: none; width: 19px; height: 19px; fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linejoin: round; stroke-linecap: round; }
        .tenant-count .select-icon { width: 14px; height: 14px; }
        .empty-icon .select-icon { width: 22px; height: 22px; }

        @media (max-width: 520px) {
            .select-content { padding: 1.15rem 1.05rem 1.15rem; gap: .95rem; }
            .select-shell { border-radius: 22px; }
        }

        @media (max-width: 460px) {
            .select-heading { grid-template-columns: minmax(0, 1fr); align-items: start; }
            .select-heading .tenant-count { justify-self: start; }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: .01ms !important;
                animation-iteration-count: 1 !important;
                scroll-behavior: auto !important;
                transition-duration: .01ms !important;
            }
        }
    </style>
    @include('components.campo-public-style')
    @include('partials.campo-lume')
</head>

@php
    $tenantCount = collect($tenants)->count();
    $authenticatedUser = auth()->user();
    $userName = $authenticatedUser?->name ?: 'Usuário';
@endphp

<body>
    <svg class="select-icon-sprite" aria-hidden="true" xmlns="http://www.w3.org/2000/svg">
        <symbol id="i-arrow" viewBox="0 0 24 24"><path d="M5 12h14m-6-6 6 6-6 6"/></symbol>
        <symbol id="i-moon" viewBox="0 0 24 24"><path d="M20.4 15.3A9 9 0 0 1 8.7 3.6 9 9 0 1 0 20.4 15.3Z"/></symbol>
        <symbol id="i-sun" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M4.9 4.9l1.4 1.4m11.4 11.4 1.4 1.4M19.1 4.9l-1.4 1.4M6.3 17.7l-1.4 1.4"/></symbol>
        <symbol id="i-alert" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v6m0 4h.01"/></symbol>
        <symbol id="i-building" viewBox="0 0 24 24"><path d="M4 21V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v16m0-11h3a1 1 0 0 1 1 1v10M2 21h20M8 7h4m-4 4h4m-4 4h4"/></symbol>
        <symbol id="i-stack" viewBox="0 0 24 24"><path d="m12 3 9 5-9 5-9-5 9-5Zm-9 9 9 5 9-5M3 16l9 5 9-5"/></symbol>
        <symbol id="i-search" viewBox="0 0 24 24"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 4 4"/></symbol>
        <symbol id="i-close" viewBox="0 0 24 24"><path d="m6 6 12 12M18 6 6 18"/></symbol>
        <symbol id="i-logout" viewBox="0 0 24 24"><path d="M10 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h4m-1-8h11m-4-4 4 4-4 4"/></symbol>
    </svg>

    <div class="select-ambient" aria-hidden="true">
        <span class="select-ambient-glow select-ambient-glow--one"></span>
        <span class="select-ambient-glow select-ambient-glow--two"></span>
    </div>

    <main class="select-page">
        <section class="select-shell" aria-labelledby="select-title">
            <div class="select-content">
                <header class="select-brand">
                    <span class="brand-copy">
                        <x-sinorb-wordmark width="108" />
                        <span>Conectado como {{ $userName }}</span>
                    </span>

                    <button type="button" class="campo-public-theme-toggle" data-public-theme-toggle aria-label="Tema escuro" aria-pressed="false" title="Alternar tema">
                        <svg class="select-icon campo-theme-moon" aria-hidden="true"><use href="#i-moon"/></svg>
                        <svg class="select-icon campo-theme-sun" aria-hidden="true"><use href="#i-sun"/></svg>
                    </button>

                    <form action="{{ route('logout') }}" method="POST" class="logout-form">
                        @csrf
                        <button
                            class="logout-button"
                            type="submit"
                            aria-label="Sair da conta"
                            title="Sair da conta"
                        >
                            <svg class="select-icon" aria-hidden="true"><use href="#i-logout"/></svg>
                        </button>
                    </form>
                </header>

                <section class="select-heading">
                    <div class="heading-copy">
                        <span class="select-eyebrow">
                            <span class="select-eyebrow-dot" aria-hidden="true"></span>
                            Ambientes disponíveis
                        </span>
                        <h1 id="select-title">Escolha sua organização</h1>
                        <p>Selecione o ambiente em que deseja continuar.</p>
                    </div>

                    <span class="tenant-count">
                        <svg class="select-icon" aria-hidden="true"><use href="#i-stack"/></svg>
                        {{ $tenantCount }}
                        {{ $tenantCount === 1 ? 'organização' : 'organizações' }}
                    </span>
                </section>

                @if(session('error'))
                    <div class="feedback" role="alert">
                        <span class="feedback-icon" aria-hidden="true">
                            <svg class="select-icon" aria-hidden="true"><use href="#i-alert"/></svg>
                        </span>

                        <span class="feedback-copy">
                            <strong>Não foi possível continuar</strong>
                            <span>{{ session('error') }}</span>
                        </span>
                    </div>
                @endif

                <div class="feedback" id="organization-error" role="alert" hidden>
                    <span class="feedback-icon" aria-hidden="true">
                        <svg class="select-icon" aria-hidden="true"><use href="#i-alert"/></svg>
                    </span>
                    <span class="feedback-copy">
                        <strong>Não foi possível entrar</strong>
                        <span id="organization-error-message">Verifique sua conexão e tente novamente.</span>
                    </span>
                </div>

                <section class="organization-section" aria-labelledby="organization-list-title">
                    <header class="organization-toolbar">
                        <h2 id="organization-list-title">Suas organizações</h2>

                        @if($tenantCount > 5)
                            <button
                                class="search-toggle"
                                id="search-toggle"
                                type="button"
                                aria-label="Buscar organização"
                                aria-controls="search-area"
                                aria-expanded="false"
                                title="Buscar organização"
                            >
                                <svg class="select-icon" aria-hidden="true"><use href="#i-search"/></svg>
                            </button>
                        @endif
                    </header>

                    @if($tenantCount > 5)
                        <div class="search-area" id="search-area" hidden>
                            <div class="search-field">
                                <span class="search-field-icon" aria-hidden="true">
                                    <svg class="select-icon" aria-hidden="true"><use href="#i-search"/></svg>
                                </span>
                                <input
                                    class="organization-search"
                                    id="organization-search"
                                    type="search"
                                    placeholder="Buscar organização"
                                    autocomplete="off"
                                    enterkeyhint="search"
                                    aria-label="Buscar organização"
                                >
                            </div>
                        </div>
                    @endif

                    <div
                        class="organization-list {{ $tenantCount > 5 ? 'is-scrollable' : '' }}"
                        id="organization-list"
                    >
                        @forelse($tenants as $tenant)
                            @php
                                $tones = ['green', 'blue', 'violet', 'amber'];
                                $tone = $tones[$loop->index % count($tones)];
                                $tenantSearchText = \Illuminate\Support\Str::lower(
                                    trim(
                                        ($tenant->name ?? '') . ' '
                                        . ($tenant->slug ?? '') . ' '
                                        . ($tenant->description ?? '')
                                    )
                                );
                                $tenantLogo = $tenant->logo
                                    ? asset('storage/' . $tenant->logo)
                                    : asset('assets/sgc-mark-light.png');
                            @endphp

                            <form
                                action="{{ route('tenant.switch') }}"
                                method="POST"
                                class="organization-form"
                                data-tenant-name="{{ $tenant->name }}"
                                data-search="{{ $tenantSearchText }}"
                                data-tenant-logo="{{ $tenantLogo }}"
                            >
                                @csrf
                                <input type="hidden" name="tenant_id" value="{{ $tenant->id }}">

                                <button
                                    type="submit"
                                    class="organization-option tone-{{ $tone }}"
                                    aria-label="Entrar em {{ $tenant->name }}"
                                >
                                    <span class="organization-logo-wrap">
                                        @if($tenant->logo)
                                            <img
                                                class="organization-logo"
                                                src="{{ asset('storage/' . $tenant->logo) }}"
                                                alt=""
                                                loading="lazy"
                                                onerror="
                                                    this.hidden = true;
                                                    this.nextElementSibling.classList.remove('is-hidden');
                                                "
                                            >
                                            <span class="organization-logo-fallback is-hidden" aria-hidden="true">
                                                {{ \Illuminate\Support\Str::upper(
                                                    \Illuminate\Support\Str::substr($tenant->name, 0, 2)
                                                ) }}
                                            </span>
                                        @else
                                            <span class="organization-logo-fallback" aria-hidden="true">
                                                {{ \Illuminate\Support\Str::upper(
                                                    \Illuminate\Support\Str::substr($tenant->name, 0, 2)
                                                ) }}
                                            </span>
                                        @endif
                                    </span>

                                    <span class="organization-info">
                                        <strong class="organization-name">{{ $tenant->name }}</strong>
                                        @if(filled($tenant->description))
                                            <span class="organization-slug">{{ $tenant->description }}</span>
                                        @endif
                                    </span>

                                    <span class="organization-end" aria-hidden="true">
                                        <svg class="select-icon" aria-hidden="true"><use href="#i-arrow"/></svg>
                                    </span>
                                </button>
                            </form>
                        @empty
                            <div class="empty-state">
                                <span class="empty-icon" aria-hidden="true">
                                    <svg class="select-icon" aria-hidden="true"><use href="#i-building"/></svg>
                                </span>
                                <strong>Nenhuma organização disponível</strong>
                                <p>Sua conta ainda não está vinculada a uma organização.</p>
                            </div>
                        @endforelse

                        <div class="empty-state" id="search-empty" hidden>
                            <span class="empty-icon" aria-hidden="true">
                                <svg class="select-icon" aria-hidden="true"><use href="#i-search"/></svg>
                            </span>
                            <strong>Nenhuma organização encontrada</strong>
                            <p>Tente buscar usando outra parte do nome.</p>
                        </div>
                    </div>
                </section>
            </div>
        </section>
    </main>

    <div class="organization-transition" id="organization-transition" aria-hidden="true">
        <div class="transition-panel" role="status" aria-live="polite">
            <span class="transition-symbol" aria-hidden="true">
                <img id="transition-logo" src="{{ asset('assets/sgc-mark-light.png') }}" alt="">
            </span>
            <strong id="transition-title">Entrando...</strong>
            <p>Preparando sua organização.</p>
            <div class="transition-track" aria-hidden="true">
                <div class="transition-progress"></div>
            </div>
        </div>
    </div>

    <script>
        (() => {
            const transition = document.getElementById('organization-transition');
            const transitionTitle = document.getElementById('transition-title');
            const transitionLogo = document.getElementById('transition-logo');
            const organizationForms = [
                ...document.querySelectorAll('.organization-form')
            ];
            const errorBox = document.getElementById('organization-error');
            const errorMessage = document.getElementById('organization-error-message');
            let selectionPending = false;

            function resetTransition() {
                selectionPending = false;
                organizationForms.forEach(form => {
                    const button = form.querySelector('button[type="submit"]');
                    if (!button) return;
                    button.disabled = false;
                    button.removeAttribute('aria-busy');
                });

                if (transition) {
                    transition.classList.remove('active');
                    transition.setAttribute('aria-hidden', 'true');
                }
            }

            function showSelectionError(message) {
                resetTransition();
                if (errorMessage) {
                    errorMessage.textContent = message;
                }
                if (errorBox) {
                    errorBox.hidden = false;
                    errorBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }
            }

            function startOrganizationTransition(form) {
                const organizationName = form.dataset.tenantName || 'organização';

                organizationForms.forEach(currentForm => {
                    const button = currentForm.querySelector('button[type="submit"]');
                    if (button) button.disabled = true;
                });

                const selectedButton = form.querySelector('button[type="submit"]');
                if (selectedButton) selectedButton.setAttribute('aria-busy', 'true');

                if (transitionTitle) {
                    transitionTitle.textContent = `Entrando em ${organizationName}...`;
                }

                if (transitionLogo && form.dataset.tenantLogo) {
                    transitionLogo.src = form.dataset.tenantLogo;
                    transitionLogo.onerror = () => {
                        transitionLogo.onerror = null;
                        transitionLogo.src = "{{ asset('assets/sgc-mark-light.png') }}";
                    };
                }

                if (transition) {
                    transition.classList.add('active');
                    transition.setAttribute('aria-hidden', 'false');
                }
            }

            organizationForms.forEach(form => {
                form.addEventListener('submit', async event => {
                    event.preventDefault();
                    if (selectionPending) return;

                    if (!navigator.onLine) {
                        showSelectionError('Você está offline. Conecte-se à internet e tente novamente.');
                        return;
                    }

                    selectionPending = true;
                    if (errorBox) errorBox.hidden = true;
                    startOrganizationTransition(form);

                    const controller = new AbortController();
                    const timeout = window.setTimeout(() => controller.abort(), 20000);

                    try {
                        const response = await fetch(form.action, {
                            method: 'POST',
                            credentials: 'same-origin',
                            globalLoader: false,
                            signal: controller.signal,
                            headers: {
                                Accept: 'application/json',
                                'X-Requested-With': 'XMLHttpRequest'
                            },
                            body: new FormData(form)
                        });
                        const result = await response.json().catch(() => ({}));

                        if (!response.ok) {
                            throw new Error(result.message || 'O servidor não conseguiu selecionar esta organização.');
                        }

                        window.location.assign(result.redirect || '/');
                    } catch (error) {
                        const message = error?.name === 'AbortError'
                            ? 'A solicitação demorou demais. Verifique sua conexão e tente novamente.'
                            : (error?.message || 'Verifique sua conexão e tente novamente.');

                        window.SgcDiagnostics?.report({
                            category: 'network',
                            code: error?.name === 'AbortError' ? 'TENANT_SWITCH_TIMEOUT' : 'TENANT_SWITCH_FAILED',
                            stage: 'tenant.switch',
                            message
                        });
                        showSelectionError(message);
                    } finally {
                        window.clearTimeout(timeout);
                    }
                });
            });

            window.addEventListener('pageshow', resetTransition);
            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'visible' && !selectionPending) {
                    resetTransition();
                }
            });

            const searchToggle = document.getElementById('search-toggle');
            const searchArea = document.getElementById('search-area');
            const searchInput = document.getElementById('organization-search');
            const searchEmpty = document.getElementById('search-empty');

            function normalize(value) {
                return String(value || '')
                    .normalize('NFD')
                    .replace(/[\u0300-\u036f]/g, '')
                    .toLowerCase()
                    .trim();
            }

            function applySearch() {
                if (!searchInput) return;

                const query = normalize(searchInput.value);
                let visibleCount = 0;

                organizationForms.forEach(form => {
                    const visible = !query || normalize(form.dataset.search).includes(query);
                    form.hidden = !visible;
                    if (visible) visibleCount += 1;
                });

                if (searchEmpty) searchEmpty.hidden = visibleCount !== 0;
            }

            function closeSearch() {
                if (!searchToggle || !searchArea || !searchInput) return;
                searchInput.value = '';
                applySearch();
                searchArea.hidden = true;
                searchToggle.setAttribute('aria-expanded', 'false');
                searchToggle.innerHTML =
                    '<svg class="select-icon" aria-hidden="true"><use href="#i-search"/></svg>';
            }

            if (searchToggle && searchArea && searchInput) {
                searchToggle.addEventListener('click', () => {
                    const willOpen = searchArea.hidden;

                    if (!willOpen) {
                        closeSearch();
                        searchToggle.focus();
                        return;
                    }

                    searchArea.hidden = false;
                    searchToggle.setAttribute('aria-expanded', 'true');
                    searchToggle.innerHTML =
                        '<svg class="select-icon" aria-hidden="true"><use href="#i-close"/></svg>';
                    requestAnimationFrame(() => searchInput.focus());
                });

                searchInput.addEventListener('input', applySearch);
                searchInput.addEventListener('keydown', event => {
                    if (event.key !== 'Escape') return;
                    closeSearch();
                    searchToggle.focus();
                });
            }
        })();
    </script>
</body>
</html>
