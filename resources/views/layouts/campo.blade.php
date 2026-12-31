<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="light">
<head>
    <script src="{{ asset('assets/overlay-back.js') }}"></script>
    <script src="{{ asset('assets/sgc-route-navigation.js') }}?v=4" defer></script>
    <style>.app-route-back[hidden] { display: none !important; }</style>
    @auth
        <script>
            try { localStorage.setItem('sgc-has-signed-in', '1'); } catch {}
        </script>
    @endauth
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="app-version" content="{{ config('app.version') }}">
    <meta name="app-build" content="{{ \App\Support\AppBuildVersion::current() }}">
    <meta name="theme-color" content="#173c2e">
    <link rel="manifest" href="/manifest.json?v=campo">
    <script>
        /* Aplicar tema antes da renderização para impedir clarão entre páginas. */
        (function () {
            try {
                document.documentElement.dataset.sidebarCompact = localStorage.getItem('sgc-sidebar-compact') === '1' ? 'true' : 'false';
                var choice = localStorage.getItem('sgc-campo-theme') || localStorage.getItem('sgc-theme');
                var dark = choice === 'dark';
                document.documentElement.dataset.theme = dark ? 'dark' : 'light';
                document.querySelector('meta[name="theme-color"]').content = dark ? '#151a20' : '#173c2e';
                if (dark) document.querySelector('link[rel="manifest"]').href = '/manifest-dark.json?v=campo';
            } catch (error) { document.documentElement.dataset.theme = 'light'; }
        }());
    </script>
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">

    <title>{{ config('brand.name') }} - @yield('title')</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800" rel="stylesheet">
    <link rel="icon" href="/assets/favicon.ico?v=campo-light" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="/assets/favicon-32.png?v=campo-light">
    <link rel="icon" type="image/png" sizes="16x16" href="/assets/favicon-16.png?v=campo-light">
    <link rel="apple-touch-icon" sizes="180x180" href="/assets/favicon-180.png?v=campo-mark">

    <style>
        html:not([data-theme="dark"]) .sgc-brand-dark, [data-theme="dark"] .sgc-brand-light { display: none !important; }
    </style>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.2/src/regular/style.css"
    >
    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.2/src/duotone/style.css"
    >
    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.2/src/fill/style.css"
    >

    <style>

        *, *::before, *::after {
            box-sizing: border-box;
        }

        :root {
            /* Pontes para o CSS antigo. A fonte oficial é resources/css/theme.css. */
            --app-primary: var(--ui-color-primary, #173c2e);
            --app-primary-600: var(--ui-color-primary-strong, #214d3a);
            --app-primary-700: var(--ui-color-primary-deep, #102d23);
            --app-primary-800: var(--ui-color-primary-deep, #102d23);
            --app-primary-soft: var(--ui-color-primary-soft, #e7f0e7);
            --app-primary-muted: var(--ui-color-primary-muted, #dce9dd);

            --app-blue: var(--ui-color-info, #386a8b);
            --app-blue-soft: var(--ui-color-info-soft, #e9f2f6);
            --app-sky: var(--ui-color-cyan, #168eae);
            --app-sky-soft: var(--ui-color-cyan-soft, #edf8fb);
            --app-violet: var(--ui-color-violet, #8a4bd2);
            --app-violet-soft: var(--ui-color-violet-soft, #f5effc);
            --app-amber: var(--ui-color-warning, #926122);
            --app-amber-soft: var(--ui-color-warning-soft, #fbf1db);
            --app-danger: var(--ui-color-danger, #a94a3b);
            --app-danger-soft: var(--ui-color-danger-soft, #f9e9e5);
            --app-success: var(--ui-color-success, #207346);
            --app-success-soft: var(--ui-color-success-soft, #e8f4e9);

            --app-bg: var(--ui-color-canvas, #f4f4ef);
            --app-bg-deep: var(--ui-color-canvas-deep, #efefe8);
            --app-surface: var(--ui-color-surface, #fffefb);
            --app-surface-soft: var(--ui-color-surface-soft, #f0f0e9);
            --app-surface-muted: var(--ui-color-surface-muted, #e7eae2);
            --app-border: var(--ui-color-border, #d9e0d7);
            --app-border-strong: var(--ui-color-border-strong, #b9c7bc);
            --app-text: var(--ui-color-text, #1d2922);
            --app-text-secondary: var(--ui-color-text-secondary, #647167);
            --app-text-muted: var(--ui-color-text-muted, #879087);

            --app-shadow-xs: var(--ui-shadow-xs, 0 1px 5px rgb(0 0 0 / .035));
            --app-shadow-sm: var(--ui-shadow-sm, 0 6px 18px rgb(0 0 0 / .045));
            --app-shadow-md: var(--ui-shadow-md, 0 12px 30px rgb(0 0 0 / .06));
            --app-shadow-lg: var(--ui-shadow-lg, 0 28px 64px rgb(0 0 0 / .24));

            --app-radius-sm: 8px;
            --app-radius-md: 9px;
            --app-radius-lg: 13px;
            --app-radius-xl: 16px;
            --app-content-max: 100%;
            --app-workspace-max: 1760px;
            --app-header-height: 72px;
            --app-header-rendered-height: var(--app-header-height);
            --app-sticky-gap: .75rem;
            --app-sticky-top: calc(var(--app-header-rendered-height) + var(--app-sticky-gap));
            --app-sidebar-width: 244px;
            --app-sidebar-compact-width: 66px;
            --app-mobile-nav-height: 65px;
            --app-mobile-nav-clearance: 18px;
            --app-mobile-nav-max-width: 760px;
            --app-shell-gutter: 1rem;
            --app-shell-gap: 1rem;
            --safe-top: env(safe-area-inset-top, 0px);
            --safe-right: env(safe-area-inset-right, 0px);
            --safe-bottom: env(safe-area-inset-bottom, 0px);
            --safe-left: env(safe-area-inset-left, 0px);
            --app-layer-navigation: 600;
            --app-layer-header: 700;
            --app-layer-drawer: 1000;
            --app-layer-modal: 1200;
            --app-layer-loading: 999999;

            /* Compatibilidade com views existentes. */
            --color-primary: var(--app-primary);
            --color-primary-dark: var(--app-primary-600);
            --color-primary-deep: var(--app-primary-700);
            --color-primary-light: var(--app-primary-muted);
            --color-primary-50: var(--app-primary-soft);
            --color-secondary: var(--app-sky);
            --color-danger: var(--app-danger);
            --color-warning: var(--app-amber);
            --color-success: var(--app-success);
            --color-info: var(--app-blue);
            --color-bg: var(--app-bg);
            --color-surface: var(--app-surface);
            --color-surface-soft: var(--app-surface-soft);
            --color-surface-muted: var(--app-surface-muted);
            --color-border: var(--app-border);
            --color-border-strong: var(--app-border-strong);
            --color-text: var(--app-text);
            --color-text-secondary: var(--app-text-secondary);
            --color-text-muted: var(--app-text-muted);
            --shadow-sm: var(--app-shadow-xs);
            --shadow-md: var(--app-shadow-sm);
            --shadow-lg: var(--app-shadow-md);
            --radius-sm: var(--app-radius-sm);
            --radius-md: var(--app-radius-md);
            --radius-lg: var(--app-radius-lg);
            --radius-xl: var(--app-radius-xl);

            /* Compatibilidade com o novo workspace. */
            --ws-primary: var(--app-primary);
            --ws-primary-dark: var(--app-primary-600);
            --ws-primary-deep: var(--app-primary-700);
            --ws-surface: var(--app-surface);
            --ws-soft: var(--app-surface-soft);
            --ws-muted: var(--app-surface-muted);
            --ws-border: var(--app-border);
            --ws-border-strong: var(--app-border-strong);
            --ws-text: var(--app-text);
            --ws-secondary: var(--app-text-secondary);
            --ws-faded: var(--app-text-muted);
            --ws-danger: var(--app-danger);
            --ws-danger-soft: var(--app-danger-soft);
            --ws-warning: var(--app-amber);
            --ws-warning-soft: var(--app-amber-soft);
            --ws-info: var(--app-sky);
            --ws-info-soft: var(--app-sky-soft);
            --ws-violet: var(--app-violet);
            --ws-violet-soft: var(--app-violet-soft);
            --ws-blue: var(--app-blue);
            --ws-blue-soft: var(--app-blue-soft);
            --ws-shadow-sm: var(--app-shadow-sm);
            --ws-shadow: var(--app-shadow-md);
            --ws-shadow-lg: var(--app-shadow-lg);
        }

        html {
            width: 100%;
            max-width: 100%;
            min-width: 320px;
            min-height: 100%;
            overflow-x: clip;
            background: var(--app-bg);
            color: var(--app-text);
            scroll-behavior: smooth;
            -webkit-text-size-adjust: 100%;
        }

        body {
            position: relative;
            width: 100%;
            max-width: 100%;
            min-width: 320px;
            min-height: 100vh;
            min-height: 100dvh;
            margin: 0;
            overflow-x: clip;
            overscroll-behavior-y: none;
            background: var(--app-bg);
            color: var(--app-text);
            font-family:
                Inter,
                ui-sans-serif,
                system-ui,
                -apple-system,
                BlinkMacSystemFont,
                "Segoe UI",
                sans-serif;
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
            text-rendering: optimizeLegibility;
        }

        html.menu-open {
            overflow: hidden;
            overscroll-behavior: none;
        }

        main,
        header,
        nav,
        section,
        article,
        aside,
        footer,
        form,
        fieldset,
        div {
            min-width: 0;
        }

        button,
        input,
        select,
        textarea {
            min-width: 0;
            font: inherit;
        }

        button,
        a {
            -webkit-tap-highlight-color: transparent;
        }

        button:focus-visible,
        a:focus-visible,
        input:focus-visible,
        select:focus-visible,
        textarea:focus-visible,
        summary:focus-visible {
            outline: 3px solid rgba(34, 197, 94, .20);
            outline-offset: 2px;
        }

        img,
        svg,
        video,
        canvas,
        iframe {
            max-width: 100%;
        }

        img,
        video,
        canvas {
            height: auto;
        }

        pre,
        code,
        kbd,
        samp {
            max-width: 100%;
            overflow-wrap: anywhere;
        }

        [hidden] {
            display: none !important;
        }

        html {
            /*
             * Âncoras e scrollIntoView também respeitam o header.
             * O valor real do header é sincronizado pelo JS do layout.
             */
            scroll-padding-top: calc(var(--app-sticky-top) + .25rem);
        }

        /*
         * ========================================================
         * STICKY SAFE AREA
         * ========================================================
         * Regra oficial para qualquer conteúdo sticky das views.
         *
         * Preferencial:
         *   class="app-sticky"
         *   data-app-sticky
         *
         * Compatibilidade:
         *   class="sticky top-0"
         *   class="md:sticky md:top-0"
         *   class="lg:sticky lg:top-0"
         *
         * Assim o top: 0 da página passa a significar "logo abaixo do
         * header" dentro do workspace, sem cada view precisar conhecer
         * a altura do cabeçalho.
         */
        .app-sticky,
        [data-app-sticky] {
            position: sticky;
            top: var(--app-sticky-top) !important;
        }

        /* Útil quando a própria view já controla position: sticky. */
        .app-sticky-top,
        [data-app-sticky-top] {
            top: var(--app-sticky-top) !important;
        }

        /* Tailwind / CSS legado: sticky top-0. */
        .bento-container
        :where(
            .sticky.top-0,
            [class~="sticky"][class~="top-[0px]"],
            [class~="sticky"][class~="top-[0]"]
        ) {
            top: var(--app-sticky-top) !important;
        }

        /* Inline styles legados com top exatamente em zero. */
        .bento-container
        :where(
            [style*="position: sticky" i][style*="top: 0;" i],
            [style*="position:sticky" i][style*="top:0;" i],
            [style*="position: sticky" i][style$="top: 0" i],
            [style*="position:sticky" i][style$="top:0" i],
            [style*="position: sticky" i][style*="top: 0px;" i],
            [style*="position:sticky" i][style*="top:0px;" i],
            [style*="position: sticky" i][style$="top: 0px" i],
            [style*="position:sticky" i][style$="top:0px" i]
        ) {
            top: var(--app-sticky-top) !important;
        }

        @media (min-width: 640px) {
            .bento-container [class~="sm:sticky"][class~="sm:top-0"] {
                top: var(--app-sticky-top) !important;
            }
        }

        @media (min-width: 768px) {
            .bento-container [class~="md:sticky"][class~="md:top-0"] {
                top: var(--app-sticky-top) !important;
            }
        }

        @media (min-width: 1024px) {
            .bento-container [class~="lg:sticky"][class~="lg:top-0"] {
                top: var(--app-sticky-top) !important;
            }
        }

        @media (min-width: 1280px) {
            .bento-container [class~="xl:sticky"][class~="xl:top-0"] {
                top: var(--app-sticky-top) !important;
            }
        }

        @media (min-width: 1536px) {
            .bento-container [class~="2xl:sticky"][class~="2xl:top-0"] {
                top: var(--app-sticky-top) !important;
            }
        }

        /* ========================================================
           HEADER
           ======================================================== */
        .app-header {
            position: sticky;
            z-index: var(--app-layer-header);
            top: 0;
            width: 100%;
            max-width: 100%;
            overflow: visible;
            color: #fff;
            background:
                radial-gradient(
                    circle at 14% -40%,
                    rgba(255, 255, 255, .16),
                    transparent 18rem
                ),
                linear-gradient(
                    55deg,
                    var(--app-primary-600),
                    var(--app-primary)
                );
            box-shadow:
                0 6px 22px rgba(21, 128, 61, .14);
        }

        .app-header__content {
            position: relative;
            z-index: 2;
            display: flex;
            width: 100%;
            max-width: var(--app-content-max);
            min-height: var(--app-header-height);
            align-items: center;
            justify-content: space-between;
            gap: .9rem;
            margin: 0 auto;
            padding:
                calc(.4rem + var(--safe-top))
                max(1rem, var(--safe-right))
                .68rem
                max(1rem, var(--safe-left));
        }

        .app-header__left,
        .app-header__actions {
            display: flex;
            min-width: 0;
            align-items: center;
        }

        .app-header__left {
            flex: 1 1 auto;
            gap: .7rem;
        }

        .app-header__actions {
            flex: 0 0 auto;
            gap: .5rem;
        }

        .app-home-button,
        .app-header-action {
            position: relative;
            display: inline-grid;
            width: 43px;
            height: 43px;
            flex: 0 0 auto;
            place-items: center;
            overflow: visible;
            border: 1px solid rgba(255, 255, 255, .25);
            border-radius: 14px;
            background: rgba(255, 255, 255, .13);
            color: #fff;
            text-decoration: none;
            box-shadow:
                inset 0 1px 0 rgba(255, 255, 255, .14),
                0 5px 15px rgba(10, 80, 39, .08);
            backdrop-filter: blur(11px);
            transition:
                transform 150ms ease,
                background 150ms ease,
                border-color 150ms ease,
                box-shadow 150ms ease;
        }

        .app-home-button{
            background: rgba(255, 255, 255);

        }

        .app-home-button:hover,
        .app-home-button:focus-visible,
        .app-header-action:hover,
        .app-header-action:focus-visible {
            border-color: rgba(255, 255, 255, .38);
            background: rgba(255, 255, 255, .21);
            color: #fff;
            outline: none;
            box-shadow:
                inset 0 1px 0 rgba(255, 255, 255, .18),
                0 8px 18px rgba(10, 80, 39, .13);
            transform: translateY(-1px);
        }

        .app-home-button svg,
        .app-header-action svg,
        .app-home-button > i,
        .app-header-action > i {
            width: 20px;
            height: 20px;
            font-size: 1.25rem;
        }

        .notification-header-link {
            position: relative;
            isolation: isolate;
        }

        .notification-header-link > i {
            filter:
                drop-shadow(
                    0 1px 0 rgba(0, 0, 0, .08)
                );
        }

        .notification-header-link:has(
            .notification-count:not([hidden])
        ) {
            border-color: rgba(255, 255, 255, .42);
            background: rgba(255, 255, 255, .20);
        }

        .notification-header-link:has(
            .notification-count:not([hidden])
        )::before {
            position: absolute;
            z-index: -1;
            inset: 6px;
            border-radius: 10px;
            background: rgba(255, 255, 255, .10);
            content: "";
        }

        .notification-header-link .notification-count {
            position: absolute;
            top: -5px;
            right: -5px;
            display: grid;
            min-width: 19px;
            height: 19px;
            place-items: center;
            padding: 0 4px;
            border: 2px solid var(--app-primary-700);
            border-radius: 999px;
            background: var(--app-surface);
            color: var(--app-primary-800);
            font-size: .59rem;
            font-weight: 900;
            line-height: 1;
            box-shadow:
                0 4px 10px rgba(8, 75, 36, .20);
        }

        .notification-header-link .notification-count[hidden] {
            display: none !important;
        }

        .app-header__titles {
            min-width: 0;
            flex: 1 1 auto;
        }

        .app-header__eyebrow {
            display: flex;
            min-width: 0;
            align-items: center;
            gap: .4rem;
            margin: 0 0 .08rem;
            overflow: hidden;
            color: rgba(255, 255, 255, .76);
            font-size: .69rem;
            font-weight: 760;
            letter-spacing: .075em;
            text-overflow: ellipsis;
            text-transform: uppercase;
            white-space: nowrap;
        }

        .app-header__eyebrow > span:last-child {
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .app-header__eyebrow-dot {
            width: 7px;
            height: 7px;
            flex: 0 0 auto;
            border: 1px solid rgba(255, 255, 255, .45);
            border-radius: 50%;
            background: #bbf7d0;
            box-shadow:
                0 0 0 4px rgba(187, 247, 208, .13);
        }

        .app-header__title {
            margin: 0;
            overflow: hidden;
            color: #fff;
            font-size: clamp(1.03rem, 1.8vw, 1.24rem);
            font-weight: 850;
            letter-spacing: -.03em;
            line-height: 1.16;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .app-profile-button {
            display: flex;
            max-width: min(250px, 34vw);
            min-width: 0;
            align-items: center;
            gap: .62rem;
            padding: .28rem .32rem .28rem .7rem;
            border: 1px solid rgba(255, 255, 255, .25);
            border-radius: 17px;
            background: rgba(255, 255, 255, .13);
            color: #fff;
            cursor: pointer;
            box-shadow:
                inset 0 1px 0 rgba(255, 255, 255, .12),
                0 5px 15px rgba(10, 80, 39, .08);
            backdrop-filter: blur(11px);
            transition:
                transform 150ms ease,
                background 150ms ease,
                border-color 150ms ease,
                box-shadow 150ms ease;
        }

        .app-profile-button:hover,
        .app-profile-button:focus-visible {
            border-color: rgba(255, 255, 255, .38);
            background: rgba(255, 255, 255, .20);
            outline: none;
            box-shadow:
                inset 0 1px 0 rgba(255, 255, 255, .17),
                0 8px 18px rgba(10, 80, 39, .13);
            transform: translateY(-1px);
        }

        .app-profile-copy {
            min-width: 0;
            flex: 1;
            text-align: right;
        }

        .app-profile-name,
        .app-profile-role {
            display: block;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .app-profile-name {
            font-size: .79rem;
            font-weight: 780;
        }

        .app-profile-role {
            margin-top: .04rem;
            color: rgba(255, 255, 255, .69);
            font-size: .63rem;
            font-weight: 580;
        }

        .app-avatar {
            display: grid;
            width: 40px;
            height: 40px;
            flex: 0 0 auto;
            place-items: center;
            overflow: hidden;
            border: 2px solid rgba(255, 255, 255, .45);
            border-radius: 14px;
            background: rgba(255, 255, 255, .18);
            color: #fff;
            font-size: .84rem;
            font-weight: 850;
            object-fit: cover;
            box-shadow:
                inset 0 0 0 1px rgba(255, 255, 255, .09);
        }

        .app-avatar img,
        img.app-avatar {
            width: 40px;
            height: 40px;
            object-fit: cover;
        }

        .app-header__wave {
            position: absolute;
            z-index: 1;
            right: 0;
            bottom: -12px;
            left: 0;
            width: 100%;
            height: 14px;
            pointer-events: none;
        }

        /* ========================================================
           NAVIGATION / WORKSPACE
           ======================================================== */
        .app-nav-layer {
            position: relative;
            z-index: var(--app-layer-navigation);
            width: 100%;
            max-width: 100%;
        }

        .nav-tabs {
            --nav-tone: var(--app-primary-700);
            --nav-soft: var(--app-primary-soft);

            display: grid;
            width: 100%;
            max-width: 100%;
            min-width: 0;
            margin: 0;
            padding: 0;
            list-style: none;
        }

        .nav-tabs form {
            min-width: 0;
            margin: 0;
        }

        .nav-tabs form[action*="logout"],
        .nav-tabs .nav-tab[data-nav-action="logout"] {
            display: none !important;
        }

        .nav-tab {
            --nav-tone: var(--app-primary-700);
            --nav-soft: var(--app-primary-soft);

            position: relative;
            display: grid;
            min-width: 0;
            align-items: center;
            border: 1px solid transparent;
            background: transparent;
            color: var(--app-text-secondary);
            font-size: .79rem;
            font-weight: 720;
            text-decoration: none;
            cursor: pointer;
            transition:
                color 150ms ease,
                background 150ms ease,
                border-color 150ms ease,
                transform 150ms ease,
                box-shadow 150ms ease;
        }

        /* Cores por função para criar reconhecimento visual. */
        .nav-tab[data-nav-key="dashboard"] {
            --nav-tone: var(--app-primary-700);
            --nav-soft: var(--app-primary-soft);
        }

        .nav-tab[data-nav-key="projects"] {
            --nav-tone: var(--app-blue);
            --nav-soft: var(--app-blue-soft);
        }

        .nav-tab[data-nav-key="deliveries"] {
            --nav-tone: var(--app-success);
            --nav-soft: var(--app-success-soft);
        }

        .nav-tab[data-nav-key="ledger"],
        .nav-tab[data-nav-key="financial"] {
            --nav-tone: var(--app-amber);
            --nav-soft: var(--app-amber-soft);
        }

        .nav-tab[data-nav-key="sheets"] {
            --nav-tone: var(--app-sky);
            --nav-soft: var(--app-sky-soft);
        }

        .nav-tab[data-nav-key="orders"] {
            --nav-tone: var(--app-violet);
            --nav-soft: var(--app-violet-soft);
        }

        .nav-tab[data-nav-key="history"] {
            --nav-tone: #64748b;
            --nav-soft: #f1f5f9;
        }

        .nav-tab[data-nav-key="register"],
        .nav-tab[data-nav-key="create"] {
            --nav-tone: var(--app-primary-700);
            --nav-soft: var(--app-primary-soft);
        }

        .nav-tab:hover,
        .nav-tab:focus-visible {
            color: var(--nav-tone);
            outline: none;
        }

        .app-nav-icon {
            display: grid;
            width: 36px;
            height: 36px;
            place-items: center;
            border-radius: 10px;
            background: var(--nav-soft);
            color: var(--nav-tone);
            transition:
                background 150ms ease,
                color 150ms ease,
                transform 150ms ease,
                box-shadow 150ms ease;
        }

        .nav-tab .app-nav-icon > svg,
        .nav-tab .app-nav-icon > i {
            display: block;
            width: 19px;
            height: 19px;
            font-size: 1.15rem;
            line-height: 1;
        }

        .app-nav-label {
            min-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .app-nav-label--short {
            display: none;
        }

        @media (min-width: 1024px) {
            .nav-tabs {
                position: fixed;
                z-index: calc(var(--app-layer-navigation) + 10);
                top: var(--app-sticky-top);
                bottom: var(--app-shell-gutter);
                left: var(--app-shell-gutter);
                width: var(--app-sidebar-width);
                max-width: calc(100vw - 1.5rem);
                grid-auto-rows: max-content;
                align-content: start;
                gap: .24rem;
                padding: .58rem;
                overflow-x: hidden;
                overflow-y: auto;
                border: 1px solid rgba(220, 230, 223, .98);
                border-radius: 16px;
                background: rgba(255, 255, 255, .97);
                box-shadow: var(--app-shadow-sm);
                backdrop-filter: blur(6px);
                scrollbar-width: none;
                overscroll-behavior: contain;
            }

            .nav-tabs::before {
                display: block;
                padding: .28rem .42rem .42rem;
                color: var(--app-text-muted);
                content: "Navegação";
                font-size: .63rem;
                font-weight: 800;
                letter-spacing: .07em;
                text-transform: uppercase;
            }

            .nav-tabs::-webkit-scrollbar {
                display: none;
            }

            .nav-tabs form {
                display: block;
                width: 100%;
            }

            .nav-tab {
                width: 100%;
                min-height: 48px;
                grid-template-columns: auto minmax(0, 1fr) auto;
                gap: .58rem;
                padding: .48rem .54rem;
                border-radius: 11px;
            }

            .nav-tab::after {
                display: block;
                width: 7px;
                height: 7px;
                border-radius: 50%;
                background: transparent;
                content: "";
            }

            .nav-tab:hover,
            .nav-tab:focus-visible {
                border-color:
                    color-mix(
                        in srgb,
                        var(--nav-tone) 14%,
                        var(--app-border)
                    );
                background: var(--nav-soft);
            }

            .nav-tab:hover .app-nav-icon,
            .nav-tab:focus-visible .app-nav-icon {
                transform: translateX(1px);
            }

            .nav-tab.active {
                border-color:
                    color-mix(
                        in srgb,
                        var(--nav-tone) 19%,
                        var(--app-border)
                    );
                background:
                    linear-gradient(
                        115deg,
                        var(--nav-soft),
                        #fff 78%
                    );
                color: var(--nav-tone);
                box-shadow: var(--app-shadow-xs);
            }

            .nav-tab.active .app-nav-icon {
                background: var(--nav-tone);
                color: #fff;
                box-shadow:
                    0 5px 12px
                    color-mix(
                        in srgb,
                        var(--nav-tone) 16%,
                        transparent
                    );
            }

            .nav-tab.active::after {
                background: var(--nav-tone);
                box-shadow:
                    0 0 0 4px
                    color-mix(
                        in srgb,
                        var(--nav-tone) 10%,
                        transparent
                    );
            }

            .nav-tab[data-nav-key="register"],
            .nav-tab[data-nav-key="create"] {
                margin: .15rem 0;
                border-color: rgba(34, 197, 94, .16);
                background: var(--app-primary-soft);
                color: var(--app-primary-700);
            }

            .nav-tab[data-nav-key="register"] .app-nav-icon,
            .nav-tab[data-nav-key="create"] .app-nav-icon {
                background:
                    linear-gradient(
                        145deg,
                        var(--app-primary),
                        var(--app-primary-600)
                    );
                color: #fff;
                box-shadow:
                    0 6px 14px rgba(22, 163, 74, .18);
            }
        }

        @media (max-width: 1023px) {
            .nav-tabs .nav-tab-mobile-hidden { display: none !important; }
            /*
             * Bottom nav no mesmo idioma visual do Hub:
             * superfície branca flutuante, item ativo discreto e o
             * ícone carregando a cor funcional da área.
             */
            .nav-tabs {
                position: fixed;
                z-index: calc(var(--app-layer-navigation) + 50);
                right: max(8px, var(--safe-right));
                bottom: max(8px, var(--safe-bottom));
                left: max(8px, var(--safe-left));
                width: auto;
                max-width: var(--app-mobile-nav-max-width);
                min-height: var(--app-mobile-nav-height);
                grid-template-columns: none;
                grid-auto-flow: column;
                grid-auto-columns: minmax(64px, 1fr);
                align-items: center;
                gap: 3px;
                margin-inline: auto;
                padding: 5px;
                overflow-x: auto;
                overflow-y: hidden;
                border: 1px solid rgba(23, 53, 42, .12);
                border-radius: 17px;
                background: var(--app-surface);
                box-shadow:
                    0 14px 34px rgba(17, 49, 34, .18),
                    0 3px 9px rgba(17, 49, 34, .08);
                scrollbar-width: none;
                scroll-snap-type: x proximity;
                scroll-padding-inline: 5px;
                overscroll-behavior-inline: contain;
            }

            .nav-tabs::-webkit-scrollbar {
                display: none;
            }

            .nav-tabs form {
                display: contents;
            }

            .nav-tab {
                display: flex;
                min-width: 64px;
                min-height: 46px;
                align-items: center;
                justify-content: center;
                gap: 3px;
                padding: 4px 3px;
                border: 0;
                border-radius: 12px;
                background: transparent;
                color: #849087;
                cursor: pointer;
                flex-direction: column;
                font-size: .6875rem;
                line-height: 1.15;
                text-align: center;
                scroll-snap-align: center;
                -webkit-tap-highlight-color: transparent;
                transition:
                    background-color .18s ease,
                    color .18s ease,
                    transform .18s ease;
            }

            .nav-tab:not(:last-child) {
                box-shadow: none;
            }

            .nav-tab:hover,
            .nav-tab:focus-visible {
                background: #f2f6f3;
                color: #17352a;
                box-shadow: none;
            }

            .nav-tab:focus-visible {
                outline: 2px solid
                    color-mix(
                        in srgb,
                        var(--nav-tone) 46%,
                        transparent
                    );
                outline-offset: -2px;
            }

            .nav-tab .app-nav-icon {
                display: grid;
                width: 28px;
                height: 24px;
                place-items: center;
                border-radius: 7px;
                background: transparent;
                color: #97a19b;
                box-shadow: none;
                transition:
                    color .18s ease,
                    transform .18s ease;
            }

            .nav-tab .app-nav-icon > svg,
            .nav-tab .app-nav-icon > i {
                width: 19px;
                height: 19px;
                color: currentColor;
                font-size: 19px;
                line-height: 1;
            }

            .app-nav-label {
                width: 100%;
                max-width: 100%;
                overflow: hidden;
                color: inherit;
                font-size: .6875rem;
                font-weight: 760;
                letter-spacing: -.01em;
                line-height: 1.15;
                text-overflow: ellipsis;
                white-space: nowrap;
            }

            .nav-tab.active {
                border-color: transparent;
                background: #f2f6f3;
                color: #17352a;
                box-shadow: none;
            }

            .nav-tab.active .app-nav-icon {
                background: transparent;
                color: var(--nav-tone);
                box-shadow: none;
                transform: translateY(-1px);
            }

            .nav-tab.active .app-nav-label {
                color: #17352a;
                font-weight: 780;
            }

            .nav-tab:active {
                transform: scale(.97);
            }

            /*
             * Ações de criar/registrar deixam de parecer um botão
             * separado no mobile. Elas passam a seguir o mesmo padrão
             * da bottom nav, mantendo apenas sua cor funcional quando ativas.
             */
            .nav-tab[data-nav-key="register"],
            .nav-tab[data-nav-key="create"] {
                margin: 0;
                border-color: transparent;
                background: transparent;
                color: #849087;
            }

            .nav-tab[data-nav-key="register"] .app-nav-icon,
            .nav-tab[data-nav-key="create"] .app-nav-icon {
                margin: 0;
                background: transparent;
                color: #97a19b;
                box-shadow: none;
            }

            .nav-tab[data-nav-key="register"].active,
            .nav-tab[data-nav-key="create"].active {
                background: #f2f6f3;
                color: #17352a;
            }

            .nav-tab[data-nav-key="register"].active .app-nav-icon,
            .nav-tab[data-nav-key="create"].active .app-nav-icon {
                color: var(--nav-tone);
            }
        }

        @media (max-width: 420px) {
            .nav-tabs {
                right: max(6px, var(--safe-right));
                bottom: max(6px, var(--safe-bottom));
                left: max(6px, var(--safe-left));
                border-radius: 15px;
            }

            .nav-tab {
                min-width: 60px;
                border-radius: 10px;
            }
        }

        /* ========================================================
           CONTENT / WORKSPACE
           ======================================================== */
        .bento-container {
            position: relative;
            width: 100%;
            max-width: var(--app-content-max);
            min-width: 0;
            margin: 0 auto;
            padding:
                .85rem
                max(.8rem, var(--safe-right))
                1.9rem
                max(.8rem, var(--safe-left));
        }

        body.has-active-app-nav .bento-container {
            padding-bottom:
                calc(
                    var(--app-mobile-nav-height)
                    + var(--app-mobile-nav-clearance)
                    + var(--safe-bottom)
                );
        }

        .bento-container > *,
        .bento-grid > * {
            min-width: 0;
            max-width: 100%;
        }

        .bento-container > :is(main, article, section, .bento-grid, .service-grid,
            .campo-home, .campo-home--dashboard, .buyer-page, .associate-dashboard, .member-home,
            .delivery-campo, .delivery-simulator, .delivery-dashboard,
            .services-campo, .svc-create, .svc-dashboard, .orders-page,
            .sg-orders, .cm-page, .dossier-page, .acc-shell, .pd-shell, .sgc-page,
            .service-finance, .expenses-page, .expense-detail, .service-order,
            .price-portal, .drive-portal, .member-page, .fin-shell, .qv-shell,
            .ca-page, .profile-shell, .campo-security, .notifications-shell, .wallet-page,
            .campo-invitations, .notify-settings, .col-span-full, .fc-show,
            [class$="-page"], [class*="-page "], [class$="-shell"], [class*="-shell "],
            [class$="-workspace"], [class*="-workspace "]) {
            width: 100%;
            max-width: var(--app-workspace-max, 1760px);
            margin-inline: auto;
        }

        @media (max-width: 767px) {
            .bento-grid > :is([class*="col-span-"], [class*="md:col-span-"], [class*="lg:col-span-"]) {
                grid-column: 1 / -1;
            }
        }

        .bento-grid {
            display: grid;
            width: 100%;
            max-width: 100%;
            min-width: 0;
            grid-template-columns: minmax(0, 1fr);
            gap: .76rem;
        }

        /*
         * As classes antigas continuam existindo para não quebrar views.
         * Visualmente são superfícies de aplicação, não "cards bento".
         */
        .bento-card,
        .pd-card,
        .card,
        .reports-bar,
        .pd-header,
        .pd-stat,
        .mobile-card {
            min-width: 0;
            max-width: 100%;
            overflow: hidden;
            border: 1px solid rgba(220, 230, 223, .98) !important;
            border-radius: 14px !important;
            background: var(--app-surface) !important;
            box-shadow: var(--app-shadow-xs) !important;
            backdrop-filter: none;
            transition:
                border-color 150ms ease,
                box-shadow 160ms ease;
        }

        .bento-card {
            padding: .95rem;
        }

        a.bento-card:hover,
        a.pd-card:hover,
        a.card:hover,
        button.bento-card:hover {
            border-color: rgba(37, 99, 235, .18) !important;
            box-shadow: var(--app-shadow-sm) !important;
        }

        .bento-card > *,
        .pd-card > *,
        .card > *,
        .reports-bar > *,
        .pd-header > *,
        .mobile-card > * {
            min-width: 0;
            max-width: 100%;
        }

        .col-span-full {
            grid-column: 1 / -1;
        }

        body.portal-associate .bento-grid > .bento-card {
            overflow: visible;
            padding: .12rem 0;
            border: 0 !important;
            background: transparent !important;
            box-shadow: none !important;
            backdrop-filter: none;
        }

        body.portal-associate .proj-card,
        body.portal-associate .stat-card,
        body.portal-associate .dl-row,
        body.portal-associate .table-container {
            border: 1px solid var(--app-border) !important;
            border-radius: 14px !important;
            background: var(--app-surface) !important;
            box-shadow: var(--app-shadow-xs);
        }

        body.portal-associate .proj-card,
        body.portal-associate .stat-card {
            padding: .95rem !important;
        }

        body.portal-associate .dl-row {
            padding: .78rem !important;
        }

        body.portal-associate .table-container {
            overflow: auto;
        }

        @media (min-width: 640px) {
            .bento-grid {
                grid-template-columns:
                    repeat(2, minmax(0, 1fr));
            }
        }

        @media (min-width: 768px) {
            .md\:col-span-3 {
                grid-column: span 3;
            }

            .md\:col-span-4 {
                grid-column: span 4;
            }

            .md\:col-span-6 {
                grid-column: span 6;
            }

            .md\:col-span-8 {
                grid-column: span 8;
            }
        }

        @media (min-width: 1024px) {
            .bento-container {
                width: auto;
                max-width: none;
                margin-right: var(--app-shell-gutter);
                margin-left:
                    calc(
                        var(--app-sidebar-width)
                        + 1rem
                    );
                padding:
                    .82rem
                    var(--app-shell-gutter)
                    2.25rem;
            }

            body.has-app-nav .bento-container {
                padding-bottom: 2.25rem;
            }

            body:not(.has-app-nav) .bento-container {
                width: 100%;
                max-width: var(--app-content-max);
                margin-right: auto;
                margin-left: auto;
                padding-right: .8rem;
                padding-left: .8rem;
            }

            .bento-grid {
                grid-template-columns:
                    repeat(12, minmax(0, 1fr));
                gap: .82rem;
            }

            .lg\:col-span-3,
            .col-span-3 {
                grid-column: span 3;
            }

            .lg\:col-span-4,
            .col-span-4 {
                grid-column: span 4;
            }

            .lg\:col-span-6,
            .col-span-6 {
                grid-column: span 6;
            }

            .lg\:col-span-8,
            .col-span-8 {
                grid-column: span 8;
            }

            .lg\:col-span-9,
            .col-span-9 {
                grid-column: span 9;
            }

            .col-span-12 {
                grid-column: span 12;
            }
        }

        /* ========================================================
           COMMON COMPONENTS / COMPATIBILITY
           ======================================================== */
        .btn,
        .btn-primary,
        .btn-secondary,
        .btn-outline,
        .btn-success,
        .btn-danger,
        .report-btn,
        .project-bar-btn,
        .btn-approve,
        .btn-reject,
        .btn-edit,
        .btn-distribute,
        .btn-delete-approved {
            display: inline-flex;
            min-width: 0;
            min-height: 42px;
            align-items: center;
            justify-content: center;
            gap: .42rem;
            padding: .55rem .82rem;
            border-radius: var(--app-radius-md) !important;
            font-size: .78rem;
            font-weight: 760;
            letter-spacing: 0;
            line-height: 1.2;
            text-align: center;
            text-decoration: none;
            cursor: pointer;
            transition:
                transform 130ms ease,
                box-shadow 160ms ease,
                background 160ms ease,
                border-color 160ms ease,
                color 160ms ease;
        }

        .btn:hover,
        .report-btn:hover,
        .project-bar-btn:hover,
        .btn-approve:hover,
        .btn-reject:hover,
        .btn-edit:hover,
        .btn-distribute:hover,
        .btn-delete-approved:hover {
            transform: translateY(-1px);
        }

        .btn-primary,
        .btn-success {
            border: 1px solid var(--app-primary-600) !important;
            background:
                linear-gradient(
                    135deg,
                    var(--app-primary),
                    var(--app-primary-600)
                ) !important;
            color: #fff !important;
            box-shadow:
                0 7px 16px rgba(22, 163, 74, .14);
        }

        .btn-primary:hover,
        .btn-success:hover {
            background:
                linear-gradient(
                    135deg,
                    var(--app-primary-600),
                    var(--app-primary-700)
                ) !important;
            box-shadow:
                0 10px 21px rgba(22, 163, 74, .19);
        }

        .btn-secondary {
            border: 1px solid var(--app-sky) !important;
            background:
                linear-gradient(
                    135deg,
                    #38bdf8,
                    var(--app-sky)
                ) !important;
            color: #fff !important;
            box-shadow:
                0 7px 16px rgba(2, 132, 199, .13);
        }

        .btn-danger,
        .btn-reject,
        .btn-delete-approved {
            border: 1px solid var(--app-danger) !important;
            background: var(--app-danger) !important;
            color: #fff !important;
        }

        .btn-outline,
        .btn-edit {
            border: 1px solid var(--app-border-strong) !important;
            background: var(--app-surface) !important;
            color: var(--action-tone) !important;
            box-shadow: none !important;
        }

        .btn-outline:hover,
        .btn-edit:hover {
            border-color: rgba(34, 197, 94, .34) !important;
            background: var(--app-primary-soft) !important;
            color: var(--app-primary-700) !important;
        }

        .btn:disabled,
        .btn-primary:disabled,
        .btn-secondary:disabled,
        .btn-outline:disabled,
        .btn-success:disabled,
        .btn-danger:disabled {
            cursor: not-allowed;
            opacity: .52;
            transform: none;
            box-shadow: none !important;
        }

        input,
        select,
        textarea,
        .form-input,
        .form-select,
        .form-textarea,
        .form-control,
        .field-input,
        .filter-input,
        .filter-select,
        .modal-search {
            width: auto;
            max-width: 100%;
            border: 1px solid var(--app-border-strong) !important;
            border-radius: var(--app-radius-md) !important;
            outline: none;
            background: var(--app-surface) !important;
            color: var(--app-text) !important;
            box-shadow: none;
        }

        input:focus,
        select:focus,
        textarea:focus,
        .form-input:focus,
        .form-select:focus,
        .form-textarea:focus,
        .form-control:focus,
        .field-input:focus,
        .filter-input:focus,
        .filter-select:focus,
        .modal-search:focus {
            border-color: var(--app-primary) !important;
            background: var(--app-surface) !important;
            outline: none !important;
            box-shadow:
                0 0 0 3px rgba(34, 197, 94, .12)
                !important;
        }

        input[readonly],
        textarea[readonly],
        input:disabled,
        select:disabled,
        textarea:disabled {
            background: var(--app-surface-muted) !important;
            color: var(--app-text-secondary) !important;
            cursor: not-allowed;
        }

        .form-group {
            min-width: 0;
            margin-bottom: 1rem;
        }

        .form-label {
            display: block;
            margin-bottom: .38rem;
            color: var(--app-text-secondary);
            font-size: .77rem;
            font-weight: 730;
        }

        .form-input,
        .form-select,
        .form-textarea {
            width: 100%;
            padding: .68rem .76rem;
            font-size: .82rem;
        }

        .form-textarea {
            min-height: 105px;
            resize: vertical;
        }

        .table-container,
        .table-scroll {
            width: 100%;
            max-width: 100%;
            min-width: 0;
            overflow-x: auto;
            overflow-y: hidden;
            border: 1px solid rgba(220, 230, 223, .96);
            border-radius: var(--app-radius-lg);
            background: var(--app-surface);
            box-shadow: var(--app-shadow-xs);
            -webkit-overflow-scrolling: touch;
            overscroll-behavior-inline: contain;
            scrollbar-width: thin;
            scrollbar-color:
                var(--app-border-strong)
                transparent;
        }

        .table-container::-webkit-scrollbar,
        .table-scroll::-webkit-scrollbar {
            height: 8px;
        }

        .table-container::-webkit-scrollbar-thumb,
        .table-scroll::-webkit-scrollbar-thumb {
            border: 2px solid transparent;
            border-radius: 999px;
            background: var(--app-border-strong);
            background-clip: padding-box;
        }

        .table,
        .data-table {
            width: 100%;
            min-width: 620px;
            border-collapse: separate;
            border-spacing: 0;
        }

        .table th,
        .table td,
        .data-table th,
        .data-table td {
            padding: .72rem .82rem;
            text-align: left;
        }

        .table th,
        .data-table th {
            border-bottom: 1px solid var(--app-border);
            background: var(--app-surface-soft) !important;
            color: var(--app-text-secondary) !important;
            font-size: .69rem;
            font-weight: 780;
            letter-spacing: .04em;
            text-transform: uppercase;
            white-space: nowrap;
        }

        .table td,
        .data-table td {
            border-bottom:
                1px solid rgba(220, 230, 223, .78)
                !important;
            color: var(--app-text-secondary);
            font-size: .8rem;
        }

        .table tbody tr:last-child td,
        .data-table tbody tr:last-child td {
            border-bottom: 0 !important;
        }

        .table tbody tr:hover,
        .data-table tbody tr:hover {
            background: var(--app-primary-soft);
        }

        .badge,
        .badge-status,
        .mi-badge {
            display: inline-flex;
            min-height: 24px;
            align-items: center;
            gap: .24rem;
            padding: .24rem .52rem;
            border-radius: 999px !important;
            font-size: .68rem;
            font-weight: 770;
            line-height: 1;
            white-space: nowrap;
        }

        .badge-primary,
        .badge-success {
            background: var(--app-primary-soft);
            color: var(--app-primary-700);
        }

        .badge-secondary {
            background: #f1f5f9;
            color: #64748b;
        }

        .badge-warning {
            background: var(--app-amber-soft);
            color: #b45309;
        }

        .badge-danger {
            background: var(--app-danger-soft);
            color: var(--app-danger);
        }

        .badge-info {
            background: var(--app-blue-soft);
            color: var(--app-blue);
        }

        .stat-card {
            display: flex;
            min-width: 0;
            flex-direction: column;
            gap: .35rem;
        }

        .stat-label {
            color: var(--app-text-secondary);
            font-size: .75rem;
            font-weight: 680;
        }

        .stat-value {
            overflow-wrap: anywhere;
            color: var(--app-text);
            font-size: clamp(1.4rem, 3vw, 2rem);
            font-weight: 850;
            letter-spacing: -.04em;
        }

        .stat-icon {
            display: grid;
            width: 44px;
            height: 44px;
            place-items: center;
            margin-bottom: .62rem;
            border-radius: 13px;
        }

        .stat-icon.primary {
            background: var(--app-primary-soft);
            color: var(--app-primary-700);
        }

        .stat-icon.secondary {
            background: var(--app-blue-soft);
            color: var(--app-blue);
        }

        .stat-icon.warning {
            background: var(--app-amber-soft);
            color: #b45309;
        }

        .stat-icon.danger {
            background: var(--app-danger-soft);
            color: var(--app-danger);
        }

        .text-muted {
            color: var(--app-text-secondary);
        }

        .text-primary {
            color: var(--app-primary-700);
        }

        .text-danger {
            color: var(--app-danger);
        }

        .text-success {
            color: var(--app-primary-600);
        }

        .text-sm {
            font-size: .875rem;
        }

        .text-xs {
            font-size: .75rem;
        }

        .font-semibold {
            font-weight: 600;
        }

        .font-bold {
            font-weight: 700;
        }

        .mb-4 {
            margin-bottom: 1rem;
        }

        .mb-6 {
            margin-bottom: 1.5rem;
        }

        .mt-4 {
            margin-top: 1rem;
        }

        .flex {
            display: flex;
            min-width: 0;
        }

        .flex-col {
            flex-direction: column;
        }

        .items-center {
            align-items: center;
        }

        .justify-between {
            justify-content: space-between;
        }

        .gap-2 {
            gap: .5rem;
        }

        .gap-4 {
            gap: 1rem;
        }

        dialog,
        .modal,
        .dialog,
        .modal-content,
        .sheet,
        .drawer {
            max-width: calc(100vw - 1rem);
        }

        /* ========================================================
           ALERTS
           ======================================================== */
        .app-alert {
            display: flex;
            min-width: 0;
            align-items: center;
            gap: .62rem;
            margin-bottom: .82rem;
            padding: .72rem .8rem;
            border-radius: 12px !important;
        }

        .app-alert-icon {
            display: grid;
            width: 31px;
            height: 31px;
            flex: 0 0 auto;
            place-items: center;
            border-radius: 9px;
            color: #fff;
        }

        .app-alert-icon i,
        .app-alert-icon svg {
            width: 16px;
            height: 16px;
            font-size: 1rem;
        }

        .app-alert p {
            min-width: 0;
            margin: 0;
            overflow-wrap: anywhere;
            font-size: .79rem;
            font-weight: 720;
        }

        .app-alert-success {
            border-color: rgba(34, 197, 94, .22) !important;
            background: rgba(236, 253, 245, .97) !important;
        }

        .app-alert-success .app-alert-icon {
            background: var(--app-primary-600);
        }

        .app-alert-success p {
            color: var(--app-primary-800);
        }

        .app-alert-error {
            border-color: rgba(220, 38, 38, .18) !important;
            background: rgba(254, 242, 242, .97) !important;
        }

        .app-alert-error .app-alert-icon {
            background: var(--app-danger);
        }

        .app-alert-error p {
            color: #991b1b;
        }

        /* ========================================================
           USER MENU
           ======================================================== */
        .user-menu-overlay {
            position: fixed;
            z-index: var(--app-layer-drawer);
            inset: 0;
            visibility: hidden;
            background: rgba(8, 24, 15, .52);
            opacity: 0;
            will-change: opacity;
            transition:
                opacity 180ms ease,
                visibility 0s linear 180ms;
        }

        .user-menu-overlay.active {
            visibility: visible;
            opacity: 1;
            transition:
                opacity 180ms ease,
                visibility 0s;
        }

        .user-menu-sheet {
            --menu-green: var(--app-primary-600);
            --menu-green-dark: var(--app-primary-700);
            --menu-surface: var(--app-surface);
            --menu-soft: var(--app-surface-soft);
            --menu-muted: var(--app-primary-muted);
            --menu-border: var(--app-border);
            --menu-border-strong: var(--app-border-strong);
            --menu-text: var(--app-text);
            --menu-secondary: var(--app-text-secondary);
            --menu-faded: var(--app-text-muted);
            --menu-danger: var(--app-danger);

            position: fixed;
            z-index: calc(var(--app-layer-drawer) + 10);
            display: flex;
            min-width: 0;
            max-width: 100vw;
            flex-direction: column;
            overflow: hidden;
            border: 1px solid rgba(220, 230, 223, .97);
            background: var(--app-surface);
            color: var(--menu-text);
            box-shadow: var(--app-shadow-lg);
            contain: layout style;
            backface-visibility: hidden;
            will-change: transform;
            opacity: 1;
            visibility: hidden;
            transition:
                transform 230ms cubic-bezier(.22, 1, .36, 1),
                visibility 0s linear 230ms;
            overscroll-behavior: contain;
        }

        .user-menu-sheet.active {
            opacity: 1;
            visibility: visible;
            transition:
                transform 240ms cubic-bezier(.22, 1, .36, 1),
                visibility 0s;
        }

        .user-menu-sheet *,
        .user-menu-sheet *::before,
        .user-menu-sheet *::after {
            box-sizing: border-box;
        }

        .user-menu-drag {
            display: none;
        }

        .user-menu-header {
            position: relative;
            flex: 0 0 auto;
            padding: .82rem;
            border-bottom: 1px solid var(--menu-border);
            background:
                linear-gradient(
                    90deg,
                    rgba(236, 253, 245, .84),
                    rgba(255, 255, 255, .985) 52%
                ),
                var(--menu-surface);
        }

        .user-menu-header::before {
            position: absolute;
            top: 0;
            bottom: 0;
            left: 0;
            width: 4px;
            background:
                linear-gradient(
                    180deg,
                    var(--menu-green),
                    var(--menu-green-dark)
                );
            content: "";
        }

        .user-menu-close {
            position: absolute;
            z-index: 3;
            top: .7rem;
            right: .7rem;
            display: grid;
            width: 36px;
            height: 36px;
            place-items: center;
            border: 1px solid var(--menu-border);
            border-radius: 10px;
            background: var(--menu-surface);
            color: var(--menu-secondary);
            cursor: pointer;
            transition:
                border-color 150ms ease,
                color 150ms ease,
                background 150ms ease,
                transform 150ms ease;
        }

        .user-menu-close:hover,
        .user-menu-close:focus-visible {
            border-color: rgba(34, 197, 94, .42);
            background: var(--app-primary-soft);
            color: var(--menu-green-dark);
            outline: none;
            transform: rotate(2deg);
        }

        .user-menu-close svg,
        .user-menu-close i {
            width: 17px;
            height: 17px;
            font-size: 1rem;
        }

        .user-menu-profile {
            position: relative;
            z-index: 1;
            display: grid;
            min-width: 0;
            grid-template-columns: auto minmax(0, 1fr);
            gap: .7rem;
            align-items: center;
            padding-right: 2.9rem;
        }

        .user-menu-avatar {
            display: grid;
            width: 52px;
            height: 52px;
            flex: 0 0 auto;
            place-items: center;
            overflow: hidden;
            border: 2px solid rgba(34, 197, 94, .18);
            border-radius: 14px;
            background: var(--menu-muted);
            color: var(--menu-green-dark);
            font-size: 1rem;
            font-weight: 850;
            object-fit: cover;
            box-shadow:
                inset 0 0 0 1px rgba(255, 255, 255, .66);
        }

        .user-menu-info {
            min-width: 0;
        }

        .user-menu-kicker {
            display: flex;
            align-items: center;
            gap: .32rem;
            margin-bottom: .13rem;
            color: var(--menu-green-dark);
            font-size: .61rem;
            font-weight: 820;
            letter-spacing: .06em;
            text-transform: uppercase;
        }

        .user-menu-kicker svg,
        .user-menu-kicker i {
            width: 13px;
            height: 13px;
            font-size: .82rem;
        }

        .user-menu-info h3,
        .user-menu-info p {
            overflow: hidden;
            margin: 0;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .user-menu-info h3 {
            color: var(--menu-text);
            font-size: .94rem;
            font-weight: 840;
            letter-spacing: -.02em;
        }

        .user-menu-card-session .user-menu-info :is(h3, p) {
            white-space: normal;
            overflow-wrap: anywhere;
        }

        .user-menu-info p {
            margin-top: .13rem;
            color: var(--menu-faded);
            font-size: .66rem;
        }

        .user-menu-content {
            flex: 1 1 auto;
            min-height: 0;
            overflow-x: hidden;
            overflow-y: auto;
            padding: .7rem;
            overscroll-behavior: contain;
            scrollbar-width: thin;
            scrollbar-color:
                var(--menu-border-strong)
                transparent;
        }

        .user-menu-content::-webkit-scrollbar {
            width: 7px;
        }

        .user-menu-content::-webkit-scrollbar-track {
            background: transparent;
        }

        .user-menu-content::-webkit-scrollbar-thumb {
            border: 2px solid transparent;
            border-radius: 999px;
            background: var(--menu-border-strong);
            background-clip: padding-box;
        }

        .user-menu-section {
            min-width: 0;
            overflow: hidden;
            margin-bottom: .68rem;
            border: 1px solid var(--menu-border);
            border-radius: 14px;
            background: var(--menu-surface);
            box-shadow: var(--app-shadow-xs);
        }

        .user-menu-section:last-child {
            margin-bottom: 0;
        }

        .user-menu-section-head {
            display: flex;
            min-height: 48px;
            align-items: center;
            justify-content: space-between;
            gap: .62rem;
            padding: .56rem .62rem;
            border-bottom: 1px solid var(--menu-border);
            background:
                linear-gradient(
                    180deg,
                    var(--menu-soft),
                    var(--menu-surface)
                );
        }

        .user-menu-section-title {
            display: flex;
            min-width: 0;
            align-items: center;
            gap: .4rem;
            margin: 0;
            color: var(--menu-text);
            font-size: .7rem;
            font-weight: 820;
            letter-spacing: .01em;
        }

        .user-menu-section-title svg,
        .user-menu-section-title i {
            width: 16px;
            height: 16px;
            flex: 0 0 auto;
            color: var(--menu-green-dark);
            font-size: 1rem;
        }

        .user-menu-section-count {
            display: inline-grid;
            min-width: 23px;
            height: 23px;
            place-items: center;
            padding: 0 .32rem;
            border-radius: 999px;
            background: var(--menu-muted);
            color: var(--menu-green-dark);
            font-size: .59rem;
            font-weight: 850;
        }

        .tenant-list,
        .user-menu-list {
            display: grid;
            min-width: 0;
            gap: .34rem;
            padding: .5rem;
        }

        .tenant-switch-form,
        .user-menu-logout-form {
            min-width: 0;
            margin: 0;
        }

        .tenant-switch-button,
        .user-menu-item {
            position: relative;
            display: grid;
            width: 100%;
            min-width: 0;
            grid-template-columns: auto minmax(0, 1fr) auto;
            gap: .6rem;
            align-items: center;
            padding: .6rem;
            overflow: hidden;
            border: 1px solid transparent;
            border-radius: 11px;
            background: transparent;
            color: var(--menu-text);
            text-align: left;
            text-decoration: none;
            cursor: pointer;
            transition:
                border-color 150ms ease,
                background 150ms ease,
                box-shadow 150ms ease,
                transform 150ms ease;
        }

        .tenant-switch-button:hover,
        .tenant-switch-button:focus-visible,
        .user-menu-item:hover,
        .user-menu-item:focus-visible {
            border-color: var(--menu-border);
            background: var(--menu-soft);
            box-shadow: var(--app-shadow-xs);
            outline: none;
            transform: translateY(-1px);
        }

        .tenant-switch-button.active {
            border-color: rgba(34, 197, 94, .23);
            background: var(--app-primary-soft);
            box-shadow:
                inset 0 0 0 1px rgba(34, 197, 94, .045);
        }

        .tenant-switch-button.active::before {
            position: absolute;
            top: .52rem;
            bottom: .52rem;
            left: 0;
            width: 3px;
            border-radius: 0 999px 999px 0;
            background: var(--menu-green);
            content: "";
        }

        .user-menu-icon,
        .tenant-icon {
            display: grid;
            width: 37px;
            height: 37px;
            flex: 0 0 auto;
            place-items: center;
            border-radius: 10px;
            background: var(--menu-soft);
            color: var(--menu-secondary);
            transition:
                background 150ms ease,
                color 150ms ease,
                transform 150ms ease;
        }

        .user-menu-icon svg,
        .tenant-icon svg,
        .user-menu-icon i,
        .tenant-icon i {
            width: 18px;
            height: 18px;
            font-size: 1.08rem;
        }

        .tenant-switch-button.active .tenant-icon,
        .user-menu-icon.primary,
        .user-menu-icon.tone-primary {
            background: var(--menu-muted);
            color: var(--menu-green-dark);
        }

        .user-menu-icon.tone-info {
            background: var(--app-sky-soft);
            color: var(--app-sky);
        }

        .user-menu-icon.tone-violet {
            background: var(--app-violet-soft);
            color: var(--app-violet);
        }

        .user-menu-icon.tone-warning {
            background: var(--app-amber-soft);
            color: var(--app-amber);
        }

        .user-menu-icon.tone-blue {
            background: var(--app-blue-soft);
            color: var(--app-blue);
        }

        .user-menu-icon.danger {
            background: var(--app-danger-soft);
            color: var(--menu-danger);
        }

        .tenant-switch-button:hover .tenant-icon,
        .tenant-switch-button:focus-visible .tenant-icon,
        .user-menu-item:hover .user-menu-icon,
        .user-menu-item:focus-visible .user-menu-icon {
            background: var(--menu-green);
            color: #fff;
            transform: translateY(-1px);
        }

        .user-menu-item:hover .user-menu-icon.danger,
        .user-menu-item:focus-visible .user-menu-icon.danger {
            background: var(--menu-danger);
            color: #fff;
        }

        .tenant-copy,
        .user-menu-text {
            min-width: 0;
        }

        .tenant-copy strong,
        .tenant-copy span,
        .user-menu-text h4,
        .user-menu-text p {
            display: block;
            overflow: hidden;
            margin: 0;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .tenant-copy strong,
        .user-menu-text h4 {
            color: var(--menu-text);
            font-size: .75rem;
            font-weight: 790;
        }

        .tenant-copy span,
        .user-menu-text p {
            margin-top: .09rem;
            color: var(--menu-faded);
            font-size: .63rem;
            line-height: 1.35;
        }

        .tenant-check,
        .user-menu-arrow {
            width: 18px;
            height: 18px;
            flex: 0 0 auto;
            color: var(--menu-green);
            font-size: 1rem;
        }

        .user-menu-arrow {
            color: var(--menu-faded);
            transition:
                color 150ms ease,
                transform 150ms ease;
        }

        .user-menu-item:hover .user-menu-arrow,
        .user-menu-item:focus-visible .user-menu-arrow {
            color: var(--menu-green-dark);
            transform: translateX(2px);
        }

        .user-menu-item .notification-count {
            position: static;
            display: inline-grid;
            min-width: 24px;
            height: 24px;
            place-items: center;
            padding: 0 .32rem;
            border: 0;
            border-radius: 999px;
            background: var(--menu-green);
            color: #fff;
            font-size: .59rem;
            font-weight: 850;
            box-shadow: none;
        }

        .user-menu-item .notification-count[hidden] {
            display: none !important;
        }

        .user-menu-footer {
            flex: 0 0 auto;
            padding:
                .6rem
                .7rem
                calc(.6rem + var(--safe-bottom));
            border-top: 1px solid var(--menu-border);
            background: rgba(248, 250, 249, .97);
        }

        .user-menu-footer .user-menu-item {
            border-color: rgba(220, 38, 38, .08);
            background: var(--app-surface);
        }

        @media (max-width: 767px) {
            .user-menu-sheet {
                right: 0;
                bottom: 0;
                left: 0;
                width: 100%;
                max-height: min(88dvh, 720px);
                border-right: 0;
                border-bottom: 0;
                border-left: 0;
                border-radius: 19px 19px 0 0;
                transform: translate3d(0, 100%, 0);
            }

            .user-menu-sheet.active {
                transform: translate3d(0, 0, 0);
            }

            .user-menu-drag {
                display: block;
                width: 42px;
                height: 5px;
                flex: 0 0 auto;
                margin: .42rem auto .08rem;
                border-radius: 999px;
                background: #cbd5d0;
            }

            .user-menu-header {
                padding-top: .62rem;
            }

            .user-menu-content {
                padding: .6rem;
            }

            .user-menu-section {
                border-radius: 13px;
            }

            .tenant-switch-button,
            .user-menu-item {
                min-height: 55px;
            }
        }

        @media (min-width: 768px) {
            .user-menu-sheet {
                top: .7rem;
                right: .7rem;
                bottom: .7rem;
                width: min(420px, calc(100vw - 1.4rem));
                border-radius: 19px;
                transform: translate3d(calc(100% + 1rem), 0, 0);
            }

            .user-menu-sheet.active {
                transform: translate3d(0, 0, 0);
            }
        }

        /* ========================================================
           GLOBAL REQUEST LOADER
           ======================================================== */
        .global-request-loader {
            position: fixed;
            z-index: var(--app-layer-loading);
            inset: 0;
            display: none;
            place-items: end center;
            padding: 0 .75rem calc(1.375rem + env(safe-area-inset-bottom));
            background: rgb(6 25 19 / .26);
        }

        .global-request-loader.active {
            display: grid;
        }

        .global-request-loader-card {
            display: grid;
            width: min(100%, 235px);
            gap: .375rem;
            padding: .625rem 1rem;
            border: 1px solid #345548;
            border-radius: 12px;
            background: #14251e;
            color: #eff5ed;
            box-shadow: 0 5px 18px #06251926;
        }

        .global-request-loader-copy {
            min-width: 0;
        }

        .global-request-loader-copy strong,
        .global-request-loader-copy span {
            display: block;
        }

        .global-request-loader-copy strong {
            color: inherit;
            font-size: .78rem;
            font-weight: 800;
            line-height: 1.3;
        }

        .global-request-loader-copy span {
            margin-top: .07rem;
            color: var(--app-text-muted);
            font-size: .68rem;
            line-height: 1.35;
        }

        .request-loader-progress {
            grid-column: 1 / -1;
            width: 100%;
            height: 2px;
            overflow: hidden;
            border-radius: 999px;
            background: #49613b;
        }

        .request-loader-progress::after {
            display: block;
            width: 46%;
            height: 100%;
            border-radius: inherit;
            background: #cfe866;
            content: "";
            animation: request-progress 1s ease-in-out infinite;
        }

        @media (prefers-reduced-motion: reduce) {
            .request-loader-progress::after { animation: none; transform: translateX(60%); }
        }

        @keyframes request-progress {
            from { transform: translateX(-115%); }
            to { transform: translateX(245%); }
        }

        @keyframes request-dot-bounce {
            from {
                transform: translateY(3px);
            }

            to {
                transform: translateY(-4px);
            }
        }

        /* ========================================================
           MOBILE / SMALL SCREENS
           ======================================================== */
        @media (max-width: 767px) {
            :root {
                --app-header-height: 70px;
            }

            .app-header__content {
                min-height: var(--app-header-height);
                gap: .5rem;
                padding:
                    calc(.34rem + var(--safe-top))
                    max(.68rem, var(--safe-right))
                    .65rem
                    max(.68rem, var(--safe-left));
            }

            .app-home-button,
            .app-header-action {
                width: 40px;
                height: 40px;
                border-radius: 13px;
            }

            .app-header__left {
                gap: .55rem;
            }

            .app-header__eyebrow {
                font-size: .6rem;
                letter-spacing: .055em;
            }

            .app-header__title {
                font-size: 1rem;
            }

            .app-profile-button {
                width: 42px;
                height: 42px;
                max-width: 42px;
                justify-content: center;
                padding: 0;
                border-radius: 14px;
            }

            .app-profile-copy {
                display: none;
            }

            .app-avatar,
            img.app-avatar {
                width: 37px;
                height: 37px;
                border-radius: 12px;
            }

            .bento-container {
                width: 100%;
                max-width: 100%;
                padding:
                    .72rem
                    max(.68rem, var(--safe-right))
                    calc(
                        .9rem
                        + var(--safe-bottom)
                    )
                    max(.68rem, var(--safe-left));
            }

            .bento-grid {
                gap: .7rem;
            }

            .bento-card {
                padding: .88rem;
                border-radius: 15px !important;
            }

            .table-container,
            .table-scroll {
                margin-right: 0;
                margin-left: 0;
                border-radius: 13px;
            }

            .app-alert {
                padding: .68rem .72rem;
            }

            .app-alert p {
                font-size: .75rem;
            }
        }

        @media (max-width: 420px) {
            .app-header__content {
                padding-right:
                    max(.55rem, var(--safe-right));
                padding-left:
                    max(.55rem, var(--safe-left));
            }

            .app-home-button,
            .app-header-action {
                width: 38px;
                height: 38px;
            }

            .app-header__left {
                gap: .48rem;
            }

            .app-header__eyebrow {
                font-size: .56rem;
            }

            .app-header__title {
                font-size: .95rem;
            }

            .app-header__actions {
                gap: .38rem;
            }

            .app-profile-button {
                width: 40px;
                height: 40px;
                max-width: 40px;
            }

            .app-avatar,
            img.app-avatar {
                width: 35px;
                height: 35px;
            }

            .notification-header-link .notification-count {
                top: -4px;
                right: -4px;
            }

            .bento-container {
                padding-right:
                    max(.56rem, var(--safe-right));
                padding-left:
                    max(.56rem, var(--safe-left));
            }

            .user-menu-profile {
                gap: .56rem;
            }

            .user-menu-avatar {
                width: 47px;
                height: 47px;
                border-radius: 12px;
            }

            .user-menu-info h3 {
                font-size: .86rem;
            }

            .tenant-switch-button,
            .user-menu-item {
                gap: .5rem;
                padding: .54rem;
            }

            .user-menu-icon,
            .tenant-icon {
                width: 35px;
                height: 35px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            *,
            *::before,
            *::after {
                scroll-behavior: auto !important;
                transition-duration: .01ms !important;
                animation-duration: .01ms !important;
                animation-iteration-count: 1 !important;
            }
        }

        @media (max-width: 1023px) {
            .app-nav-layer.has-no-active-item {
                display: none;
            }
        }

        .push-permission-dialog {
            width: min(92vw, 420px);
            margin: auto;
            padding: 0;
            border: 1px solid var(--app-border);
            border-radius: var(--ui-radius-card, 20px);
            color: var(--app-text);
            background: var(--app-surface);
            box-shadow: var(--app-shadow-lg);
        }

        .push-permission-dialog::backdrop {
            background: var(--ui-color-backdrop, rgba(8, 24, 15, .48));
            backdrop-filter: blur(6px);
            -webkit-backdrop-filter: blur(6px);
        }

        .push-permission-content {
            display: grid;
            gap: 1rem;
            padding: 1.25rem;
        }

        .push-permission-heading {
            display: flex;
            align-items: center;
            gap: .8rem;
        }

        .push-permission-icon {
            display: grid;
            flex: 0 0 42px;
            width: 42px;
            height: 42px;
            place-items: center;
            border-radius: 10px;
            color: var(--app-primary-700);
            background: var(--app-primary-soft);
            font-size: 1.35rem;
        }

        .push-permission-heading h2 {
            margin: 0;
            font-size: 1rem;
            line-height: 1.25;
        }

        .push-permission-content > p {
            margin: 0;
            color: var(--app-text-secondary);
            font-size: .86rem;
            line-height: 1.55;
        }

        .push-permission-actions {
            display: flex;
            justify-content: flex-end;
            gap: .65rem;
        }

        .push-permission-sound {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: .75rem;
            padding-block: .75rem;
            border-block: 1px solid var(--app-border);
            font-size: .86rem;
        }

        .push-permission-sound input {
            width: 1.1rem;
            height: 1.1rem;
            accent-color: var(--app-primary-700);
        }

        .push-permission-content [hidden] { display: none; }

        .push-permission-button {
            min-height: 42px;
            padding: .65rem .9rem;
            border: 1px solid var(--app-border-strong);
            border-radius: 9px;
            color: var(--app-text);
            background: var(--app-surface);
            font: inherit;
            font-size: .84rem;
            font-weight: 700;
            cursor: pointer;
        }

        .push-permission-button.primary {
            border-color: transparent;
            color: var(--theme-on-emerald, #fff);
            background: var(--theme-gradient-brand, var(--app-primary-700));
            box-shadow: var(--ui-shadow-primary, none);
        }

        .push-permission-button:disabled {
            opacity: .58;
            cursor: wait;
        }

        .push-permission-feedback {
            color: var(--app-danger) !important;
            font-size: .78rem !important;
        }

        @media (max-width: 520px) {
            .push-permission-dialog {
                position: fixed;
                inset: auto 0 0;
                width: 100%;
                max-width: none;
                margin: 0;
                border-right: 0;
                border-bottom: 0;
                border-left: 0;
                border-radius: 18px 18px 0 0;
            }

            .push-permission-content {
                padding-bottom: calc(1.25rem + env(safe-area-inset-bottom));
            }

            .push-permission-actions {
                display: grid;
                grid-template-columns: 1fr 1fr;
            }
        }


        /* ------------------------------------------------------------------
           Sinorb CAMPO v3 · shell. Overrides only presentation, no route or DOM flow.
           Desktop sidebar / tablet rail / mobile bottom dock.
           ------------------------------------------------------------------ */
        html { background: var(--app-bg); color: var(--app-text); }
        body { background: var(--app-bg); color: var(--app-text); }
        body::before, body::after { display: none; }
        :is(button, a, input, textarea, select):focus-visible { outline-color: var(--ui-color-focus); }

        .app-header {
            background: var(--app-surface);
            color: var(--app-text);
            border-bottom: 1px solid var(--app-border);
            box-shadow: none;
        }
        .app-header__content { max-width: none; padding-inline: clamp(15px, 2.1vw, 34px); }
        @media (min-width: 768px) {
            .app-header__content { min-height: 68px; padding-block: .65rem; }
            .app-header__titles { display: grid; gap: 2px; align-content: center; }
        }
        .app-header__wave { display: none; }
        .app-header__eyebrow { color: var(--app-text-secondary); font-size: .7rem; letter-spacing: .08em; }
        .app-header__eyebrow-dot { background: var(--app-success); border-color: var(--app-surface); box-shadow: none; }
        .app-header__title { color: var(--app-text); font-size: clamp(.98rem, 1.5vw, 1.23rem); }
        .app-home-button,
        .app-header-action,
        .app-profile-button {
            background: var(--app-surface-soft);
            color: var(--app-text);
            border: 1px solid var(--app-border);
            border-radius: 10px;
            box-shadow: none;
            backdrop-filter: none;
            transform: none;
        }
        .app-home-button { overflow: hidden; padding: 0; background: var(--app-surface-soft); color: var(--app-text); }
        .app-home-button > img {
            display: block;
            width: 100%;
            height: 100%;
            min-width: 0;
            object-fit: cover;
            transform: scale(1.26);
            transition: transform 180ms ease, opacity 180ms ease;
        }
        .app-home-button .app-home-cue {
            position: absolute;
            inset: 0;
            display: grid;
            place-items: center;
            background: var(--app-surface-muted);
            color: var(--app-text);
            opacity: 0;
            pointer-events: none;
            transform: translateX(6px);
            transition: transform 180ms ease, opacity 180ms ease;
        }
        .app-home-button:is(:focus-visible, :active, .is-leaving) .app-home-cue { opacity: 1; transform: translateX(0); }
        .app-home-button:is(:active, .is-leaving) > img { transform: scale(1.08); opacity: 0; }
        .app-home-button.is-leaving :is(img, .app-home-cue) { transition-duration: 75ms; }
        .app-home-button .app-home-cue > i {
            display: grid;
            place-items: center;
            width: 1em;
            height: 1em;
            font-size: clamp(1.375rem, 3vw, 1.625rem);
            line-height: 1;
        }
        .app-home-button.is-leaving .app-home-cue i { animation: home-arrow-return 120ms ease-out both; }
        @keyframes home-arrow-return {
            0%, 100% { transform: translateX(0); }
            55% { transform: translateX(-3px); }
        }
        @media (hover: hover) {
            .app-home-button:hover .app-home-cue { opacity: 1; transform: translateX(0); }
            .app-home-button:hover > img { transform: scale(1.1); opacity: 0; }
        }
        .app-home-button:focus-visible { outline: 2px solid var(--ui-color-focus); outline-offset: 2px; }
        .app-home-button:hover, .app-header-action:hover, .app-profile-button:hover,
        .app-home-button:focus-visible, .app-header-action:focus-visible, .app-profile-button:focus-visible {
            border-color: var(--app-border-strong);
            background: var(--app-surface-muted);
            color: var(--app-text);
            transform: none;
            box-shadow: none;
        }
        .app-profile-role { color: var(--app-text-muted); }
        .app-avatar { background: var(--app-surface-muted); color: var(--app-text); border-color: var(--app-border); border-radius: 10px; box-shadow: none; }
        .notification-header-link:has(.notification-count:not([hidden])) { background: var(--app-surface-muted); border-color: var(--app-border); }
        .notification-header-link:has(.notification-count:not([hidden]))::before { background: transparent; }
        .notification-header-link .notification-count { background: var(--app-danger); color: var(--app-surface); border-color: var(--app-surface); box-shadow: none; }
        .sgc-theme-toggle { flex: 0 0 41px; }

        .nav-tabs { background: var(--sgc-rail); color: var(--sgc-rail-text); }
        .nav-tabs::before { display: none; color: var(--sgc-rail-muted) !important; content: "ÁREAS DE TRABALHO" !important; }
        .nav-tabs .nav-tab { color: var(--sgc-rail-muted); border-color: transparent; font-size: .79rem; font-weight: 680; }
        .nav-tabs .app-nav-icon { color: inherit; background: transparent; box-shadow: none; }
        .nav-tabs .nav-tab:hover, .nav-tabs .nav-tab:focus-visible {
            background: var(--sgc-rail-hover); color: var(--sgc-rail-text); border-color: transparent;
        }
        .nav-tabs .nav-tab:hover .app-nav-icon { background: transparent; color: inherit; transform: none; }
        .nav-tabs .nav-tab.active,
        .nav-tabs .nav-tab[data-nav-key="register"].active,
        .nav-tabs .nav-tab[data-nav-key="create"].active {
            color: var(--theme-accent);
            border-color: color-mix(in srgb, var(--theme-accent) 26%, transparent);
            background: color-mix(in srgb, var(--theme-accent) 16%, transparent);
            box-shadow: none;
        }
        .nav-tabs .nav-tab.active .app-nav-icon { color: var(--theme-accent); background: transparent; box-shadow: none; transform: none; }
        .nav-tabs .nav-tab.active .app-nav-label,
        .nav-tabs .nav-tab[data-nav-key="register"].active .app-nav-label,
        .nav-tabs .nav-tab[data-nav-key="create"].active .app-nav-label {
            color: inherit;
            font-weight: 740;
        }
        .nav-tabs .nav-tab.active::after { background: transparent; box-shadow: none; }
        .nav-tabs .nav-tab[data-nav-key="register"], .nav-tabs .nav-tab[data-nav-key="create"] {
            background: transparent; color: var(--sgc-rail-muted); border-color: transparent; margin: 0;
        }
        .nav-tabs .nav-tab[data-nav-key="register"] .app-nav-icon,
        .nav-tabs .nav-tab[data-nav-key="create"] .app-nav-icon { background: transparent; color: inherit; box-shadow: none; }

        .bento-container { padding-top: 1.45rem; }
        .bento-card, .pd-card, .card, .reports-bar, .pd-header, .pd-stat, .mobile-card {
            background: var(--app-surface) !important;
            color: var(--app-text);
            border-color: var(--app-border) !important;
            border-radius: 12px !important;
            box-shadow: var(--app-shadow-xs) !important;
        }
        body.portal-associate .bento-grid > .bento-card {
            background: transparent !important;
            border: 0 !important;
            box-shadow: none !important;
        }
        .data-table th { background: var(--app-surface-soft); color: var(--app-text-secondary); }
        .data-table td { background: var(--app-surface); color: var(--app-text); border-color: var(--app-border); }
        .data-table tbody tr:hover td { background: var(--app-surface-soft); }
        .stat-card { background: var(--app-surface); border-color: var(--app-border); }
        .user-menu-overlay { background: var(--ui-color-overlay); }
        .user-menu-sheet { background: var(--app-surface); border-color: var(--app-border); backdrop-filter: none; }
        .user-menu-header { background: var(--sgc-rail); color: var(--sgc-rail-text); }
        .user-menu-header::before { background: var(--sgc-accent); }
        .user-menu-header .user-menu-close { color: var(--sgc-rail-text); background: var(--sgc-rail-hover); border-color: var(--sgc-rail-divider); }
        .user-menu-header .user-menu-info h3 { color: var(--sgc-rail-text); }
        .user-menu-header .user-menu-info p { color: var(--sgc-rail-muted); }
        .user-menu-content, .user-menu-footer { background: var(--app-surface); color: var(--app-text); }
        .user-menu-profile { background: transparent; color: inherit; }
        .user-menu-avatar { object-fit: cover; border-color: var(--sgc-rail-divider); box-shadow: none; }
        .user-menu-header .user-menu-kicker { color: var(--sgc-accent); }
        .campo-avatar {
            position: relative;
            display: grid;
            place-items: center;
            overflow: hidden;
            line-height: 1;
            background: var(--avatar-background, var(--ui-color-primary-soft));
            color: var(--avatar-foreground, var(--ui-color-primary));
        }
        .campo-avatar[data-avatar-tone="success"] { --avatar-background: var(--ui-color-success-soft); --avatar-foreground: var(--ui-color-success-strong); }
        .campo-avatar[data-avatar-tone="info"] { --avatar-background: var(--ui-color-info-soft); --avatar-foreground: var(--ui-color-info-strong); }
        .campo-avatar[data-avatar-tone="violet"] { --avatar-background: var(--ui-color-violet-soft); --avatar-foreground: var(--ui-color-violet-strong); }
        .campo-avatar[data-avatar-tone="cyan"] { --avatar-background: var(--ui-color-cyan-soft); --avatar-foreground: var(--ui-color-cyan-strong); }
        .campo-avatar[data-avatar-tone="warning"] { --avatar-background: var(--ui-color-warning-soft); --avatar-foreground: var(--ui-color-warning-strong); }
        .campo-avatar > img {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
            opacity: 0;
        }
        .campo-avatar > img.is-loaded { opacity: 1; }
        .user-menu-item { color: var(--app-text); }
        .user-menu-item:hover { background: var(--app-surface-soft); }
        .tenant-switch-button.active { border-color: var(--ui-color-primary-border); background: var(--app-primary-soft); box-shadow: none; }
        .user-menu-section, .user-menu-section-head { border-color: var(--app-border); }
        .user-menu-section-head { background: var(--app-surface-soft); }
        .user-menu-section-count { background: var(--app-primary-soft); color: var(--app-primary-600); }
        .app-alert-success p, .app-alert-error p { color: inherit; }

        .app-nav-top { display: none; }
        .app-nav-footer { display: none; }
        .app-sidebar-backdrop {
            display: none;
            position: fixed;
            inset: var(--app-header-rendered-height) 0 0;
            z-index: calc(var(--app-layer-drawer) - 30);
            background: rgba(8, 22, 16, .42);
            opacity: 0;
            pointer-events: none;
            transition: opacity 180ms ease;
        }
        .app-sidebar-tooltip {
            position: fixed;
            z-index: 980;
            pointer-events: none;
            padding: 7px 12px;
            border-radius: 10px;
            border: 1px solid var(--sgc-rail-divider, rgba(255, 255, 255, .14));
            background: var(--sgc-rail, #14251e);
            color: var(--sgc-rail-text, #f5f9f6);
            font-size: .8rem;
            font-weight: 680;
            line-height: 1.2;
            letter-spacing: -.01em;
            white-space: nowrap;
            box-shadow: 0 10px 26px rgba(0, 0, 0, .24);
            transform: translateY(-50%);
            opacity: 0;
            transition: opacity 120ms ease;
        }
        .app-sidebar-tooltip.is-visible { opacity: 1; }
        .app-sidebar-tooltip::before {
            content: "";
            position: absolute;
            top: 50%;
            left: -5px;
            width: 8px;
            height: 8px;
            background: inherit;
            border-left: 1px solid var(--sgc-rail-divider, rgba(255, 255, 255, .14));
            border-bottom: 1px solid var(--sgc-rail-divider, rgba(255, 255, 255, .14));
            transform: translateY(-50%) rotate(45deg);
        }
        @media (min-width: 768px) {
            .nav-tabs {
                position: fixed;
                z-index: calc(var(--app-layer-navigation) + 10);
                top: var(--app-header-rendered-height);
                bottom: 0;
                left: 0;
                right: auto;
                height: auto;
                display: flex;
                flex-direction: column;
                border: 0;
                border-right: 1px solid var(--sgc-rail-divider);
                border-radius: 0;
                box-shadow: none;
                backdrop-filter: none;
                overflow-y: auto;
                overflow-x: hidden;
                scrollbar-width: none;
                overscroll-behavior: contain;
                transition:
                    width 200ms cubic-bezier(.22, 1, .36, 1),
                    padding 200ms cubic-bezier(.22, 1, .36, 1),
                    box-shadow 200ms ease;
            }
            .nav-tabs::-webkit-scrollbar { display: none; }
            .nav-tabs form { display: block; width: 100%; }
            .nav-tabs .nav-tab {
                position: relative;
                display: flex;
                flex-direction: row;
                align-items: center;
                justify-content: flex-start;
                width: 100%;
                min-width: 0;
                text-align: left;
                font-size: .85rem;
                font-weight: 640;
                line-height: 1.25;
                border: 1px solid transparent;
                border-radius: 12px;
                transition:
                    background-color 140ms ease,
                    color 140ms ease,
                    border-color 140ms ease,
                    width 180ms ease;
            }
            .nav-tabs .nav-tab .app-nav-label {
                flex: 1 1 auto;
                width: auto;
                min-width: 0;
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
                text-align: left;
                font-size: inherit;
                line-height: 1.25;
            }
            .nav-tabs .nav-tab::after { display: none; }
            .nav-tabs .nav-tab.active,
            .nav-tabs .nav-tab[data-nav-key="register"].active,
            .nav-tabs .nav-tab[data-nav-key="create"].active {
                background: rgba(199, 244, 100, .14);
                border-color: rgba(199, 244, 100, .26);
                color: #f6fbf7;
                font-weight: 700;
            }
            .nav-tabs .nav-tab.active .app-nav-label,
            .nav-tabs .nav-tab[data-nav-key="register"].active .app-nav-label,
            .nav-tabs .nav-tab[data-nav-key="create"].active .app-nav-label {
                color: #f6fbf7;
                font-weight: 700;
            }
            .nav-tabs .nav-tab.active .app-nav-icon {
                color: var(--theme-accent);
                background: transparent;
                box-shadow: none;
                transform: none;
            }
            .nav-tabs .nav-tab.active::before {
                content: "";
                position: absolute;
                left: 4px;
                top: 50%;
                width: 3px;
                height: 20px;
                border-radius: 999px;
                background: var(--theme-accent);
                transform: translateY(-50%);
                pointer-events: none;
            }
            /* Itens marcados mobile=false continuam disponíveis em tablet/desktop. */
            .nav-tabs .nav-tab-mobile-hidden { display: flex !important; }
            .app-nav-top {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 8px;
                width: 100%;
                min-height: 44px;
                padding: 0 4px 10px 10px;
                margin-bottom: 6px;
                border-bottom: 1px solid var(--sgc-rail-divider);
                flex: 0 0 auto;
            }
            .app-nav-section-label {
                min-width: 0;
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
                color: var(--sgc-rail-muted);
                font-size: .64rem;
                font-weight: 780;
                letter-spacing: .09em;
                text-transform: uppercase;
                opacity: .8;
            }
            .app-nav-collapse-btn {
                display: inline-grid;
                place-items: center;
                width: 34px;
                height: 34px;
                min-width: 34px;
                min-height: 34px;
                padding: 0;
                border: 1px solid rgba(255, 255, 255, .10);
                border-radius: 10px;
                background: rgba(255, 255, 255, .06);
                color: var(--sgc-rail-muted);
                font-size: .82rem;
                font-weight: 640;
                cursor: pointer;
                flex: 0 0 auto;
                transition: background-color 140ms ease, color 140ms ease, border-color 140ms ease;
            }
            .app-nav-collapse-btn:hover,
            .app-nav-collapse-btn:focus-visible {
                background: rgba(255, 255, 255, .14);
                border-color: rgba(255, 255, 255, .20);
                color: var(--sgc-rail-text);
                outline: none;
            }
            .app-nav-collapse-btn .app-nav-icon {
                display: grid;
                place-items: center;
                width: 18px;
                height: 18px;
                flex: 0 0 18px;
                background: transparent;
                color: inherit;
                transition: transform 180ms cubic-bezier(.22, 1, .36, 1);
            }
            .app-nav-collapse-btn .app-nav-icon > i {
                font-size: 16px;
                line-height: 1;
            }
            .app-nav-collapse-label {
                display: none !important;
            }
        }
        @media (min-width: 1200px) {
            html[data-sidebar-compact="true"] { --app-sidebar-width: var(--app-sidebar-compact-width); }
            .nav-tabs {
                width: var(--app-sidebar-width);
                max-width: none;
                padding: 12px 10px 14px;
                gap: 4px;
            }
            .nav-tabs::before { display: none !important; content: none !important; }
            .nav-tabs .nav-tab {
                width: 100%;
                min-height: 44px;
                height: 44px;
                padding: 0 12px 0 14px;
                gap: 11px;
                font-size: .85rem;
                font-weight: 640;
                flex-direction: row;
                justify-content: flex-start;
                text-align: left;
            }
            .nav-tabs .nav-tab.active::before { left: 4px; height: 20px; }
            .nav-tabs .app-nav-icon { width: 22px; height: 22px; flex: 0 0 22px; }
            .nav-tabs .app-nav-icon > i,
            .nav-tabs .app-nav-icon > svg { width: 20px; height: 20px; font-size: 20px; }
            body.has-app-nav .bento-container {
                margin-left: var(--app-sidebar-width);
                margin-right: 0;
                padding: 1.15rem clamp(1rem, 1.8vw, 1.85rem) 2.5rem;
                transition: margin-left 200ms cubic-bezier(.22, 1, .36, 1);
            }
            html[data-sidebar-compact="true"] .nav-tabs {
                width: var(--app-sidebar-compact-width);
                padding: 10px 0 14px;
                gap: 6px;
                align-items: center;
            }
            html[data-sidebar-compact="true"] .app-nav-top {
                justify-content: center;
                padding: 0 0 10px;
                margin-bottom: 4px;
            }
            html[data-sidebar-compact="true"] .app-nav-section-label { display: none; }
            html[data-sidebar-compact="true"] .nav-tabs::before { display: none !important; }
            html[data-sidebar-compact="true"] .nav-tabs form { width: 100%; display: flex; justify-content: center; }
            html[data-sidebar-compact="true"] .nav-tabs .nav-tab {
                display: flex;
                align-items: center;
                justify-content: center;
                width: 42px;
                height: 42px;
                min-height: 42px;
                margin: 0 auto;
                padding: 0 !important;
                gap: 0;
                border-radius: 12px;
            }
            html[data-sidebar-compact="true"] .nav-tabs .nav-tab.active,
            html[data-sidebar-compact="true"] .nav-tabs .nav-tab[data-nav-key="register"].active,
            html[data-sidebar-compact="true"] .nav-tabs .nav-tab[data-nav-key="create"].active {
                background: rgba(199, 244, 100, .16);
                border-color: rgba(199, 244, 100, .3);
            }
            html[data-sidebar-compact="true"] .nav-tabs .nav-tab.active::before { display: none; }
            html[data-sidebar-compact="true"] .nav-tabs .app-nav-icon { display: inline-flex; align-items: center; justify-content: center; width: 22px; height: 22px; margin: 0; flex: 0 0 22px; }
            html[data-sidebar-compact="true"] .nav-tabs .app-nav-icon > i,
            html[data-sidebar-compact="true"] .nav-tabs .app-nav-icon > svg { width: 21px; height: 21px; font-size: 21px; line-height: 1; }
            html[data-sidebar-compact="true"] .nav-tabs .app-nav-label { display: none !important; }
            html[data-sidebar-compact="true"] .app-nav-collapse-btn {
                width: 40px;
                height: 40px;
                min-width: 40px;
                min-height: 40px;
                margin: 0 auto;
                border-radius: 12px;
            }
            html[data-sidebar-compact="true"] .app-nav-collapse-btn .app-nav-icon { transform: rotate(180deg); }
        }
        @media (min-width: 768px) and (max-width: 1199px) {
            .app-sidebar-backdrop,
            html[data-sidebar-tablet-open="true"] .app-sidebar-backdrop {
                display: none !important;
                opacity: 0 !important;
                pointer-events: none !important;
            }
            .nav-tabs {
                width: var(--app-sidebar-compact-width);
                max-width: var(--app-sidebar-compact-width);
                padding: 10px 0 14px;
                gap: 6px;
                align-items: center;
            }
            .app-nav-top {
                justify-content: center;
                padding: 0 0 10px;
                margin-bottom: 4px;
            }
            .app-nav-section-label { display: none; }
            .nav-tabs::before { display: none !important; content: none !important; }
            .nav-tabs form { width: 100%; display: flex; justify-content: center; }
            .nav-tabs .nav-tab {
                display: flex;
                align-items: center;
                justify-content: center;
                width: 42px;
                height: 42px;
                min-height: 42px;
                margin: 0 auto;
                padding: 0 !important;
                gap: 0;
                border-radius: 12px;
            }
            .nav-tabs .nav-tab.active,
            .nav-tabs .nav-tab[data-nav-key="register"].active,
            .nav-tabs .nav-tab[data-nav-key="create"].active {
                background: rgba(199, 244, 100, .16);
                border-color: rgba(199, 244, 100, .3);
            }
            .nav-tabs .nav-tab.active::before { display: none; }
            .nav-tabs .app-nav-icon { display: inline-flex; align-items: center; justify-content: center; width: 22px; height: 22px; margin: 0; flex: 0 0 22px; }
            .nav-tabs .app-nav-icon > i,
            .nav-tabs .app-nav-icon > svg { width: 21px; height: 21px; font-size: 21px; line-height: 1; }
            .nav-tabs .app-nav-label { display: none !important; }
            .app-nav-collapse-btn {
                width: 40px;
                height: 40px;
                min-width: 40px;
                min-height: 40px;
                margin: 0 auto;
                border-radius: 12px;
            }
            .app-nav-collapse-btn .app-nav-icon { transform: rotate(180deg); }
            html[data-sidebar-tablet-open="true"] .nav-tabs {
                width: var(--app-sidebar-width);
                max-width: var(--app-sidebar-width);
                padding: 12px 10px 14px;
                gap: 4px;
                align-items: stretch;
                box-shadow: 16px 0 40px rgba(0, 0, 0, .28);
                z-index: calc(var(--app-layer-drawer) - 20);
            }
            html[data-sidebar-tablet-open="true"] .app-nav-top {
                justify-content: space-between;
                padding: 0 4px 10px 10px;
                margin-bottom: 6px;
            }
            html[data-sidebar-tablet-open="true"] .app-nav-section-label { display: block; }
            html[data-sidebar-tablet-open="true"] .nav-tabs::before { display: none !important; content: none !important; }
            html[data-sidebar-tablet-open="true"] .nav-tabs form { display: block; width: 100%; }
            html[data-sidebar-tablet-open="true"] .nav-tabs .nav-tab {
                display: flex;
                flex-direction: row;
                align-items: center;
                width: 100%;
                height: 44px;
                min-height: 44px;
                margin: 0;
                padding: 0 12px 0 14px;
                gap: 11px;
                justify-content: flex-start;
                text-align: left;
                font-size: .85rem;
                font-weight: 640;
                border-radius: 12px;
            }
            html[data-sidebar-tablet-open="true"] .nav-tabs .nav-tab.active,
            html[data-sidebar-tablet-open="true"] .nav-tabs .nav-tab[data-nav-key="register"].active,
            html[data-sidebar-tablet-open="true"] .nav-tabs .nav-tab[data-nav-key="create"].active {
                background: rgba(199, 244, 100, .14);
                border-color: rgba(199, 244, 100, .26);
            }
            html[data-sidebar-tablet-open="true"] .nav-tabs .nav-tab.active::before {
                display: block;
                left: 4px;
                height: 20px;
            }
            html[data-sidebar-tablet-open="true"] .nav-tabs .app-nav-label {
                display: block !important;
                flex: 1 1 auto;
                width: auto;
                min-width: 0;
                text-align: left;
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
            }
            html[data-sidebar-tablet-open="true"] .nav-tabs .nav-tab.has-short-label .app-nav-label--short { display: none !important; }
            html[data-sidebar-tablet-open="true"] .nav-tabs .nav-tab.has-short-label .app-nav-label--full { display: block !important; }
            html[data-sidebar-tablet-open="true"] .app-nav-collapse-btn {
                width: 34px;
                height: 34px;
                min-width: 34px;
                min-height: 34px;
                margin: 0;
                border-radius: 10px;
            }
            html[data-sidebar-tablet-open="true"] .app-nav-collapse-btn .app-nav-icon { transform: none; }
            body.has-app-nav .bento-container {
                margin-left: var(--app-sidebar-compact-width);
                margin-right: 0;
                width: auto;
                max-width: none;
                padding: 1rem clamp(.9rem, 1.6vw, 1.4rem) 2.25rem;
            }
        }
        @media (min-width: 768px) and (max-height: 540px) {
            .nav-tabs,
            html[data-sidebar-tablet-open="true"] .nav-tabs {
                padding: 8px 0 10px;
                gap: 3px;
            }
            html[data-sidebar-tablet-open="true"] .nav-tabs {
                padding: 8px 10px 10px;
            }
            .app-nav-top {
                min-height: 38px;
                padding-bottom: 6px;
                margin-bottom: 4px;
            }
            .nav-tabs .nav-tab,
            html[data-sidebar-tablet-open="true"] .nav-tabs .nav-tab {
                height: 38px;
                min-height: 38px;
            }
            .app-nav-collapse-btn,
            html[data-sidebar-tablet-open="true"] .app-nav-collapse-btn {
                min-height: 32px;
                height: 32px;
                width: 32px;
                min-width: 32px;
            }
        }
        @media (max-width: 767px) {
            :root {
                --app-mobile-nav-height: 76px;
                --app-mobile-nav-clearance: 26px;
            }
            .app-header__content { min-height: 62px; }
            .app-header__actions { gap: 5px; }
            .app-header-action, .sgc-theme-toggle { width: 37px; height: 37px; }
            .sgc-theme-toggle { flex-basis: 37px; }
            .app-profile-button { width: 37px; height: 37px; max-width: 37px; flex: 0 0 37px; padding: 0; }
            .app-profile-button .app-avatar { width: 100%; height: 100%; border: 0; border-radius: inherit; }
            .app-header .app-home-button {
                border-color: var(--ui-color-primary-border);
            }
            .nav-tabs {
                position: fixed; z-index: calc(var(--app-layer-navigation) + 50);
                top: auto;
                left: max(12px, var(--safe-left));
                right: max(12px, var(--safe-right));
                bottom: max(10px, calc(var(--safe-bottom) + 6px));
                width: auto; max-width: 520px;
                min-height: 68px;
                display: flex; gap: 4px; align-items: stretch; justify-content: space-between;
                padding: 7px 8px;
                margin-inline: auto;
                border: 1px solid var(--theme-dock-border);
                border-radius: 26px;
                box-shadow: var(--theme-dock-shadow);
                background: var(--theme-dock-bg);
                backdrop-filter: none;
                -webkit-backdrop-filter: none;
                overflow-x: auto; overflow-y: hidden; overscroll-behavior-x: contain;
                scrollbar-width: none; scroll-snap-type: x proximity;
            }
            html[data-theme='dark'] .nav-tabs {
                box-shadow: var(--theme-dock-shadow);
            }
            .nav-tabs form { display: contents; }
            .nav-tabs .nav-tab,
            .nav-tabs .nav-tab[data-nav-key="create"],
            .nav-tabs .nav-tab[data-nav-key="register"] {
                flex: 1 1 0; min-width: 0; min-height: 54px;
                border: 0; border-radius: 18px; background: transparent;
                color: var(--theme-dock-text);
                padding: 7px 4px; gap: 4px; font-size: 11px;
                font-weight: 620; scroll-snap-align: center;
                transition: color 160ms ease, background-color 160ms ease, transform 140ms ease, box-shadow 160ms ease;
            }
            .nav-tabs .nav-tab.has-short-label .app-nav-label--full { display: none; }
            .nav-tabs .nav-tab.has-short-label .app-nav-label--short { display: block; }
            .nav-tabs .app-nav-label {
                width: 100%;
                max-width: 100%;
                overflow: hidden;
                color: inherit;
                font-size: 11px;
                font-weight: 620;
                letter-spacing: -.01em;
                line-height: 1.15;
                text-overflow: ellipsis;
                white-space: nowrap;
                text-align: center;
            }
            .nav-tabs .app-nav-icon,
            .nav-tabs .nav-tab[data-nav-key="create"] .app-nav-icon,
            .nav-tabs .nav-tab[data-nav-key="register"] .app-nav-icon {
                display: grid;
                place-items: center;
                width: 24px;
                height: 24px;
                border-radius: 0;
                color: inherit;
                background: transparent;
                transition: transform 160ms ease;
            }
            .nav-tabs .app-nav-icon > i,
            .nav-tabs .app-nav-icon > svg {
                width: 21px;
                height: 21px;
                font-size: 21px;
                line-height: 1;
            }
            .nav-tabs .nav-tab.active,
            .nav-tabs .nav-tab[data-nav-key="create"].active,
            .nav-tabs .nav-tab[data-nav-key="register"].active,
            html[data-theme='dark'] .nav-tabs .nav-tab.active,
            html[data-theme='dark'] .nav-tabs .nav-tab[data-nav-key="create"].active,
            html[data-theme='dark'] .nav-tabs .nav-tab[data-nav-key="register"].active {
                background: var(--theme-dock-active-bg);
                color: var(--theme-dock-active-text);
                border-color: transparent;
                box-shadow: 0 4px 12px rgb(0 0 0 / .14);
            }
            .nav-tabs .nav-tab.active .app-nav-icon,
            .nav-tabs .nav-tab[data-nav-key="create"].active .app-nav-icon,
            .nav-tabs .nav-tab[data-nav-key="register"].active .app-nav-icon,
            html[data-theme='dark'] .nav-tabs .nav-tab.active .app-nav-icon,
            html[data-theme='dark'] .nav-tabs .nav-tab[data-nav-key="create"].active .app-nav-icon,
            html[data-theme='dark'] .nav-tabs .nav-tab[data-nav-key="register"].active .app-nav-icon {
                width: 24px;
                height: 24px;
                border-radius: 0;
                background: transparent;
                color: inherit;
                transform: none;
            }
            .nav-tabs .nav-tab.active .app-nav-label,
            html[data-theme='dark'] .nav-tabs .nav-tab.active .app-nav-label {
                color: inherit;
                font-weight: 740;
            }
            .nav-tabs .nav-tab:not(.active):is(:hover, :focus-visible) {
                background: var(--theme-dock-hover);
                color: #fff;
            }
            .nav-tabs .nav-tab:focus-visible { outline: 2px solid currentColor; outline-offset: -3px; }
            body.has-app-nav .bento-container { margin: 0 auto; }
            body.has-active-app-nav .bento-container,
            body.has-app-nav .bento-container {
                padding-bottom: calc(var(--app-mobile-nav-height) + var(--app-mobile-nav-clearance) + var(--safe-bottom) + 12px);
            }
        }
        @media (prefers-reduced-motion: reduce) {
            .app-header *, .nav-tabs *, .user-menu-sheet * { transition-duration: .01ms !important; animation-duration: .01ms !important; }
        }
        html[data-theme='dark'] .app-header,
        html[data-theme='dark'] .nav-tabs { color-scheme: dark; }
        /* O CSS legado usa !important nestes botões: mantém contraste ao trocar para ouro. */
        .btn-secondary {
            border: 1px solid var(--app-border-strong) !important;
            background: var(--app-surface) !important;
            color: var(--app-text) !important;
            box-shadow: none !important;
        }
        .btn-secondary:hover { background: var(--app-surface-soft) !important; }
        html[data-theme='dark'] :is(.btn-primary, .btn-success) { color: var(--sgc-on-primary) !important; box-shadow: none; }
        html[data-theme='dark'] :is(.btn-danger, .btn-reject, .btn-delete-approved) { color: #291b1a !important; }
        html[data-theme='dark'] :is(.btn-outline, .btn-edit) {
            background: var(--app-surface-soft) !important;
            border-color: var(--app-border-strong) !important;
            color: var(--app-text) !important;
            box-shadow: none !important;
        }
        html[data-theme='dark'] .app-header__eyebrow-dot { background: var(--sgc-accent); }
        html[data-theme='dark'] .notification-header-link .notification-count { color: #291b1a; }

    </style>

    @stack('styles')
    <link rel="stylesheet" href="{{ asset('assets/dot/campo.css?v=orb2') }}">
    <link rel="stylesheet" href="{{ asset('assets/dot/lume-avatar.css?v=orb1') }}">
    @stack('head')
    @include('partials.campo-lume')
    <script defer src="{{ asset('assets/quick-flow.js') }}"></script>
    <script defer src="{{ asset('assets/campo-controls.js') }}"></script>
</head>

@php
    $bentoNavigation = isset($bentoNavigation) && is_array($bentoNavigation)
        ? $bentoNavigation
        : [];
    $memberCard = request()->attributes->get('member_identity')?->credential;
    $memberNotices = $memberCard && app(\App\Services\MemberCardIdentity::class)
        ->notificationAccount(request()->attributes->get('member_identity'));
    $currentTenant = $memberCard?->tenant;
    if (! $currentTenant && session('tenant_id')) {
        $currentTenant = \App\Models\Tenant::find(session('tenant_id'));
    }

    if (! $currentTenant) {
        $routeTenant = request()->route('tenant');
        $routeSlug = is_string($routeTenant)
            ? $routeTenant
            : (is_object($routeTenant) ? ($routeTenant->slug ?? null) : null);

        if ($routeSlug) {
            $currentTenant = \App\Models\Tenant::where('slug', $routeSlug)->first();
        }
    }

    $currentTenantSlug = $currentTenant?->slug;
    $authenticatedUser = Auth::user();
    $authenticatedMemberName = $memberCard?->associate?->display_name
        ?? $authenticatedUser?->getTenantName($currentTenant?->id ?? session('tenant_id'))
        ?? 'Membro não identificado';

    $tenants = $authenticatedUser
        ? $authenticatedUser->tenants()
            ->wherePivot('status', true)
            ->orderBy('tenants.name')
            ->get()
        : collect();

    $accountActive = match (request()->route()?->getName()) {
        'profile.show' => 'profile',
        'security.index' => 'security',
        'security.associates.access.index', 'security.members.access.index' => 'access',
        'notifications.index', 'notifications.settings' => 'notices',
        default => null,
    };
    if (! $bentoNavigation && $authenticatedUser && $accountActive) {
        $accountTenant = $currentTenant?->active
            && ($authenticatedUser->isSuperAdmin() || $tenants->contains('id', $currentTenant->id))
            ? $currentTenant : null;
        $bentoNavigation = \App\Support\PortalNavigation::make('account', $accountActive, $accountTenant);
        if ($accountActive === 'access') {
            $bentoNavigation['items'][] = [
                'key' => 'access', 'label' => 'Convites', 'icon' => 'link', 'url' => url()->current(),
            ];
        }
    }
    $hasBentoNavigation = ! empty($bentoNavigation['items']);
    $activeBentoNavigationKey = $bentoNavigation['active'] ?? null;
    $hasActiveBentoNavigation = collect($bentoNavigation['items'] ?? [])->contains(
        fn (array $item): bool => (bool) (($item['active'] ?? null)
            ?? ($activeBentoNavigationKey !== null && ($item['key'] ?? null) === $activeBentoNavigationKey))
    );
    $bentoPortal = preg_replace('/[^a-z0-9_-]/i', '', (string) ($bentoNavigation['portal'] ?? ''));

    $avatarUrl = null;
    if ($authenticatedUser?->avatar) {
        $avatarUrl = \Illuminate\Support\Str::startsWith($authenticatedUser->avatar, ['http://', 'https://'])
            ? $authenticatedUser->avatar
            : Storage::url($authenticatedUser->avatar);
    }
    $offerPushOnEntry = $__env->hasSection('notification-permission-entry');
    $hasPushPermissionControls = auth()->check() && ($offerPushOnEntry || request()->routeIs('notifications.index'));
@endphp

<body @if($memberCard) data-sgc-card-session @endif class="{{ $hasBentoNavigation ? 'has-app-nav' : '' }}{{ $hasActiveBentoNavigation ? ' has-active-app-nav' : '' }}{{ $bentoPortal !== '' ? ' portal-'.$bentoPortal : '' }}">
    
    <div
        id="global-request-loader"
        class="global-request-loader"
        role="status"
        aria-live="polite"
        aria-hidden="true"
    >
        <div class="global-request-loader-card">
            <span class="global-request-loader-copy">
                <strong id="global-request-loader-label">
                    Processando...
                </strong>

            </span>

            <span class="request-loader-progress" aria-hidden="true"></span>
        </div>
    </div>
    @hasSection('app-header')
        @yield('app-header')
    @elseif(! $__env->hasSection('hide-app-header'))
    <header class="app-header">
        <div class="app-header__content">
            <div class="app-header__left">
                <a href="{{ $memberCard ? route('associate.dashboard', ['tenant' => $currentTenantSlug]) : route('home') }}" class="app-home-button" aria-label="Ir para o início" title="Início">
                    <svg class="campo-home-icon" viewBox="0 0 24 24" width="23" height="23" fill="none" stroke="currentColor" stroke-linejoin="round" stroke-width="1.8" aria-hidden="true"><path d="M3 10 12 3 21 10V20H15V14H9V20H3Z"/></svg>
                    <span class="app-home-cue" aria-hidden="true"><i class="ph ph-arrow-left"></i></span>
                </a>
                <div class="app-header__titles">
                    <p class="app-header__eyebrow">
                        <span class="app-header__eyebrow-dot" aria-hidden="true"></span>
                        <span>{{ $currentTenant?->name ?? config('brand.name') }}</span>
                    </p>
                    <h1 class="app-header__title">@yield('page-title', 'Dashboard')</h1>
                </div>
            </div>

            <div class="app-header__actions">
                @if($authenticatedUser || $memberCard)
                    <button type="button" hidden class="app-header-action" id="lumeDock"
                        aria-label="Restaurar Lume flutuante" title="Restaurar Lume flutuante">
                        <img src="{{ asset('assets/dot/orb.svg') }}" width="36" height="36" alt="">
                    </button>
                @endif
                @if($currentTenantSlug && (! $memberCard || $memberNotices))
                    <a href="{{ route('notifications.index', ['tenant' => $currentTenantSlug]) }}" class="app-header-action notification-header-link" aria-label="Notificacoes" title="Notificacoes">
                        <i class="ph-duotone ph-bell-ringing" aria-hidden="true"></i>
                        <span class="notification-count" data-notification-count hidden>0</span>
                    </a>
                @endif
                <button type="button" hidden class="app-header-action" data-sgc-native-files aria-label="Meus arquivos baixados" title="Meus arquivos baixados">
                    <i class="ph-duotone ph-folder-open" aria-hidden="true"></i>
                </button>
                <button type="button" class="app-profile-button" id="userMenuToggle" aria-label="Abrir menu da conta" aria-controls="userMenuSheet" aria-expanded="false">
                    <span class="app-profile-copy">
                        <span class="app-profile-name">{{ $authenticatedMemberName }}</span>
                        <span class="app-profile-role">@if($memberCard) Associado @else @yield('user-role', 'Minha conta') @endif</span>
                    </span>

                    <x-campo-avatar class="app-avatar" :photo="$avatarUrl" :name="$authenticatedMemberName" :seed="$authenticatedUser?->id ?? $authenticatedMemberName" />
                </button>
            </div>
        </div>
        @yield('campo-tools')
    </header>
    @endif
    @unless($__env->hasSection('hide-app-header'))
        @include('dot.panel')
    @endunless

    <script>
        (() => {
            const home = document.querySelector('.app-home-button');
            const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

            home?.addEventListener('click', event => {
                if (event.defaultPrevented || event.pointerType !== 'touch' || reducedMotion.matches
                    || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;

                event.preventDefault();
                if (home.classList.contains('is-leaving')) return;

                home.classList.add('is-leaving');
                window.setTimeout(() => {
                    if (!window.sgcRouteNavigation?.navigate(home.href)) window.location.assign(home.href);
                }, 120);
            });

            window.addEventListener('pageshow', () => home?.classList.remove('is-leaving'));
        })();

        document.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('[data-avatar-photo]').forEach(photo => {
                const showPhoto = () => {
                    if (photo.naturalWidth > 0) photo.classList.add('is-loaded');
                };

                photo.addEventListener('load', showPhoto);
                photo.addEventListener('error', () => photo.classList.remove('is-loaded'));
                if (photo.complete) showPhoto();
            });
        });
    </script>
    <div class="user-menu-overlay" id="userMenuOverlay" aria-hidden="true"></div>

    <aside
        @class(['user-menu-sheet', 'user-menu-card-session' => $memberCard])
        id="userMenuSheet"
        role="dialog"
        aria-modal="true"
        aria-label="Menu da conta"
        aria-hidden="true"
    >
    <span class="user-menu-drag" aria-hidden="true"></span>

    <header class="user-menu-header">
        <button
            type="button"
            class="user-menu-close"
            id="userMenuClose"
            data-back-close
            aria-label="Fechar menu"
        >
            <i class="ph ph-x" aria-hidden="true"></i>
        </button>

        <div class="user-menu-profile">
            <x-campo-avatar class="user-menu-avatar" :photo="$avatarUrl" :name="$authenticatedMemberName" :seed="$authenticatedUser?->id ?? $authenticatedMemberName" />

            <div class="user-menu-info">
                <div class="user-menu-kicker">
                    <i class="ph-duotone ph-user-circle" aria-hidden="true"></i>
                    {{ $memberCard ? 'Acesso por carteirinha' : 'Minha conta' }}
                </div>

                <h3>{{ $authenticatedMemberName }}</h3>
                @if($memberCard || $authenticatedUser?->email)
                    <p>{{ $memberCard ? $currentTenant?->name : $authenticatedUser->email }}</p>
                @endif
            </div>
        </div>
    </header>

    @unless($memberCard)
    <div class="user-menu-content">
        @if($tenants->isNotEmpty())
            <section class="user-menu-section">
                <header class="user-menu-section-head">
                    <h2 class="user-menu-section-title">
                        <i class="ph-duotone ph-buildings" aria-hidden="true"></i>
                        Minhas organizações
                    </h2>

                    <span
                        class="user-menu-section-count"
                        aria-label="{{ $tenants->count() }} organizações"
                    >
                        {{ $tenants->count() }}
                    </span>
                </header>

                <div class="tenant-list">
                    @foreach($tenants as $tenantItem)
                        @php($isActiveTenant = $currentTenantSlug === $tenantItem->slug)

                        <form
                            action="{{ url('/tenant/switch') }}"
                            method="POST"
                            class="tenant-switch-form"
                            data-tenant-slug="{{ $tenantItem->slug }}"
                        >
                            @csrf

                            <input
                                type="hidden"
                                name="tenant_id"
                                value="{{ $tenantItem->id }}"
                            >

                            <button
                                type="submit"
                                class="tenant-switch-button {{ $isActiveTenant ? 'active' : '' }}"
                                @if($isActiveTenant)
                                    aria-current="true"
                                @endif
                            >
                                <span class="tenant-icon" aria-hidden="true">
                                    <i class="ph-duotone ph-buildings"></i>
                                </span>

                                <span class="tenant-copy">
                                    <strong>{{ $tenantItem->name }}</strong>

                                    <span>
                                        {{ $isActiveTenant ? 'Organização atual' : $tenantItem->slug }}
                                    </span>
                                </span>

                                @if($isActiveTenant)
                                    <i
                                        class="ph ph-check tenant-check"
                                        aria-label="Organização atual"
                                    ></i>
                                @else
                        <i
                            class="ph ph-caret-right user-menu-arrow"
                            aria-hidden="true"
                        ></i>
                                @endif
                            </button>
                        </form>
                    @endforeach
                </div>
            </section>
        @endif

        @if($currentTenantSlug || ($bentoNavigation['portal'] ?? null) === 'hub')
            <section class="user-menu-section">
                <header class="user-menu-section-head">
                    <h2 class="user-menu-section-title">
                        <i class="ph-duotone ph-gear-six" aria-hidden="true"></i>
                        Conta e aplicativo
                    </h2>
                </header>

                <div class="user-menu-list">
                    @if($currentTenantSlug && ($bentoNavigation['portal'] ?? null) !== 'hub')
                    <a
                        href="{{ route('notifications.index', ['tenant' => $currentTenantSlug]) }}"
                        class="user-menu-item"
                    >
                        <span class="user-menu-icon tone-info" aria-hidden="true">
                            <i class="ph-duotone ph-bell-ringing"></i>
                        </span>

                        <span class="user-menu-text">
                            <h4>Notificações</h4>
                            <p>Avisos e permissões do dispositivo</p>
                        </span>

                        <span
                            class="notification-count"
                            data-notification-count
                            hidden
                        >
                            0
                        </span>
                    </a>
                    @endif

                    <button
                        type="button"
                        class="user-menu-item"
                        data-pwa-install
                        hidden
                    >
                        <span class="user-menu-icon tone-violet" aria-hidden="true">
                            <i class="ph-duotone ph-download-simple"></i>
                        </span>

                        <span class="user-menu-text">
                            <h4>Instalar aplicativo</h4>
                            <p>Adicionar o Sinorb a este dispositivo</p>
                        </span>
                        <i
                            class="ph ph-caret-right user-menu-arrow"
                            aria-hidden="true"
                        ></i>
                    </button>

                    <button
                        type="button"
                        class="user-menu-item"
                        data-sgc-native-files
                        hidden
                    >
                        <span class="user-menu-icon tone-primary" aria-hidden="true">
                            <i class="ph-duotone ph-folder-open"></i>
                        </span>

                        <span class="user-menu-text">
                            <h4>Meus arquivos baixados</h4>
                            <p>Relatórios, comprovantes e PDFs salvos no aparelho</p>
                        </span>
                        <i
                            class="ph ph-caret-right user-menu-arrow"
                            aria-hidden="true"
                        ></i>
                    </button>

                    @if($currentTenantSlug)
                    <a
                        href="{{ url('/' . $currentTenantSlug . '/profile') }}"
                        class="user-menu-item"
                    >
                        <span class="user-menu-icon tone-primary" aria-hidden="true">
                            <i class="ph-duotone ph-user-circle"></i>
                        </span>

                        <span class="user-menu-text">
                            <h4>Meu perfil</h4>
                            <p>Dados pessoais e segurança</p>
                        </span>
                        <i
                            class="ph ph-caret-right user-menu-arrow"
                            aria-hidden="true"
                        ></i>
                    </a>
                    @endif

                    <a
                        href="{{ route('security.index') }}"
                        class="user-menu-item"
                    >
                        <span class="user-menu-icon tone-warning" aria-hidden="true">
                            <i class="ph-duotone ph-key"></i>
                        </span>

                        <span class="user-menu-text">
                            <h4>Segurança e acesso</h4>
                            <p>Passkeys e contas vinculadas</p>
                        </span>
                        <i
                            class="ph ph-caret-right user-menu-arrow"
                            aria-hidden="true"
                        ></i>
                    </a>

                    @if(config('sgc_keyboard.enabled'))
                    <button
                        type="button"
                        class="user-menu-item"
                        data-sgc-keyboard-prefs-toggle
                    >
                        <span class="user-menu-icon tone-primary" aria-hidden="true">
                            <i class="ph-duotone ph-keyboard"></i>
                        </span>

                        <span class="user-menu-text">
                            <h4>Teclado inteligente SGC</h4>
                            <p data-sgc-keyboard-mode-label>Automático · Sugestões e calculadora</p>
                        </span>
                        <i
                            class="ph ph-caret-right user-menu-arrow"
                            aria-hidden="true"
                        ></i>
                    </button>
                    @endif

                    @if($currentTenantSlug)
                    <a
                        href="{{ route('wallet.show', ['tenant' => $currentTenantSlug]) }}"
                        class="user-menu-item"
                    >
                        <span class="user-menu-icon tone-blue" aria-hidden="true">
                            <i class="ph-duotone ph-wallet"></i>
                        </span>

                        <span class="user-menu-text">
                            <h4>Minha carteirinha</h4>
                            <p>Identificação e opções de impressão</p>
                        </span>
                        <i
                            class="ph ph-caret-right user-menu-arrow"
                            aria-hidden="true"
                        ></i>
                    </a>
                    @endif

                    <button
                        type="button"
                        class="user-menu-item"
                        data-sgc-theme-toggle
                        aria-label="Ativar tema escuro"
                        aria-pressed="false"
                    >
                        <span class="user-menu-icon tone-primary" aria-hidden="true">
                            <i class="ph ph-moon" data-sgc-theme-icon></i>
                        </span>

                        <span class="user-menu-text">
                            <h4>Modo escuro</h4>
                            <p data-sgc-theme-state>Desativado</p>
                        </span>
                        <i
                            class="ph ph-caret-right user-menu-arrow"
                            aria-hidden="true"
                        ></i>
                    </button>
                </div>
            </section>
        @endif
    </div>
    @endunless

    <footer class="user-menu-footer">
        <form
            action="{{ route($memberCard ? 'member-card.logout' : 'logout') }}"
            method="POST"
            class="user-menu-logout-form"
            @if($memberCard) data-sgc-navigation-message="Encerrando sessão…"
            @else onsubmit="try { localStorage.setItem('sgc-provider-offline-signed-out', '1') } catch {}" @endif
        >
            @csrf

            <button type="submit" class="user-menu-item">
                <span class="user-menu-icon danger" aria-hidden="true">
                    <i class="ph-duotone ph-sign-out"></i>
                </span>

                <span class="user-menu-text">
                    <h4>Sair</h4>
                    <p>Encerrar esta sessão</p>
                </span>
                        <i
                            class="ph ph-caret-right user-menu-arrow"
                            aria-hidden="true"
                        ></i>
            </button>
        </form>
    </footer>
    </aside>

    @if($hasBentoNavigation)
        <div id="app-portal-navigation" class="app-nav-layer {{ $hasActiveBentoNavigation ? 'has-active-item' : 'has-no-active-item' }}" aria-label="Navegação principal do portal">
            <x-portal.nav
                :items="$bentoNavigation['items']"
                :active="$bentoNavigation['active'] ?? null"
                :portal="$bentoNavigation['portal'] ?? 'custom'"
                :aria-label="$bentoNavigation['aria_label'] ?? 'Navegacao principal'"
            />
        </div>
    @endif

   

    <main class="bento-container">
        @if(session('success'))
            <div class="bento-card app-alert app-alert-success col-span-full" role="status">
                <span class="app-alert-icon" aria-hidden="true">
                    <i class="ph ph-check" aria-hidden="true"></i>
                </span>
                <p>{{ session('success') }}</p>
            </div>
        @endif

        @if(session('error'))
            <div class="bento-card app-alert app-alert-error col-span-full" role="alert">
                <span class="app-alert-icon" aria-hidden="true">
                    <i class="ph ph-x" aria-hidden="true"></i>
                </span>
                <p>{{ session('error') }}</p>
            </div>
        @endif

        @yield('content')
    </main>
    @if($hasBentoNavigation)
        <script>
            (() => {
                const root = document.documentElement;
                const nav = document.querySelector('#app-portal-navigation .nav-tabs');
                const toggles = Array.from(document.querySelectorAll('[data-sidebar-toggle]'));
                const isDesktop = () => window.innerWidth >= 1200;
                const isTablet = () => window.innerWidth >= 768 && window.innerWidth < 1200;
                const isCompactNow = () => (isDesktop() && root.dataset.sidebarCompact === 'true')
                    || (isTablet() && root.dataset.sidebarTabletOpen !== 'true');

                const backdrop = document.createElement('div');
                backdrop.className = 'app-sidebar-backdrop';
                backdrop.setAttribute('aria-hidden', 'true');
                document.body.appendChild(backdrop);

                const tooltip = document.createElement('div');
                tooltip.id = 'app-sidebar-tooltip';
                tooltip.className = 'app-sidebar-tooltip';
                tooltip.setAttribute('role', 'tooltip');
                tooltip.hidden = true;
                document.body.appendChild(tooltip);

                let activeTooltipTarget = null;
                const hideTooltip = () => {
                    activeTooltipTarget = null;
                    tooltip.classList.remove('is-visible');
                    tooltip.hidden = true;
                };
                const showTooltip = (target) => {
                    if (!isCompactNow()) { hideTooltip(); return; }
                    const label = target.dataset.navLabel || target.getAttribute('aria-label') || '';
                    if (!label) { hideTooltip(); return; }
                    activeTooltipTarget = target;
                    tooltip.textContent = label;
                    tooltip.hidden = false;
                    const rect = target.getBoundingClientRect();
                    tooltip.style.top = `${Math.round(rect.top + rect.height / 2)}px`;
                    tooltip.style.left = `${Math.round(rect.right + 10)}px`;
                    requestAnimationFrame(() => {
                        if (activeTooltipTarget === target) tooltip.classList.add('is-visible');
                    });
                };

                const closeTabletSidebar = () => {
                    if (root.dataset.sidebarTabletOpen !== 'true') return;
                    root.dataset.sidebarTabletOpen = 'false';
                    syncTitlesAndButtons();
                };

                const syncTitlesAndButtons = () => {
                    const compact = isCompactNow();
                    const actionLabel = compact ? 'Expandir menu lateral' : 'Recolher menu lateral';
                    toggles.forEach(btn => {
                        btn.setAttribute('aria-pressed', String(compact));
                        btn.setAttribute('aria-label', actionLabel);
                        if (compact) {
                            btn.dataset.navLabel = 'Expandir menu';
                            btn.removeAttribute('title');
                        } else {
                            btn.dataset.navLabel = 'Recolher menu';
                            btn.setAttribute('title', actionLabel);
                        }
                    });
                    if (nav) {
                        nav.querySelectorAll('.nav-tab').forEach(item => {
                            const label = item.dataset.navLabel || item.getAttribute('title') || '';
                            if (!item.dataset.navLabel && label) item.dataset.navLabel = label;
                            if (compact) {
                                item.removeAttribute('title');
                            } else if (label) {
                                item.setAttribute('title', label);
                            }
                        });
                    }
                    if (!compact) hideTooltip();
                };

                const toggleSidebar = () => {
                    hideTooltip();
                    if (isDesktop()) {
                        const compact = root.dataset.sidebarCompact !== 'true';
                        root.dataset.sidebarCompact = String(compact);
                        try { localStorage.setItem('sgc-sidebar-compact', compact ? '1' : '0'); } catch {}
                    } else if (isTablet()) {
                        const open = root.dataset.sidebarTabletOpen !== 'true';
                        root.dataset.sidebarTabletOpen = String(open);
                    }
                    syncTitlesAndButtons();
                };

                toggles.forEach(btn => btn.addEventListener('click', toggleSidebar));
                backdrop.addEventListener('click', closeTabletSidebar);

                if (nav) {
                    nav.querySelectorAll('.nav-tab, [data-sidebar-toggle]').forEach(item => {
                        item.addEventListener('pointerenter', () => showTooltip(item));
                        item.addEventListener('pointerleave', hideTooltip);
                        item.addEventListener('focusin', () => showTooltip(item));
                        item.addEventListener('focusout', hideTooltip);
                        item.addEventListener('click', hideTooltip);
                    });
                    nav.addEventListener('scroll', hideTooltip, { passive: true });
                }

                document.addEventListener('click', (event) => {
                    if (!isTablet() || root.dataset.sidebarTabletOpen !== 'true') return;
                    if (nav?.contains(event.target)) return;
                    closeTabletSidebar();
                });

                document.addEventListener('keydown', (event) => {
                    if (event.key === 'Escape' && isTablet() && root.dataset.sidebarTabletOpen === 'true') {
                        closeTabletSidebar();
                        toggles[0]?.focus({ preventScroll: true });
                    }
                });

                window.addEventListener('resize', () => {
                    hideTooltip();
                    if (isDesktop()) root.dataset.sidebarTabletOpen = 'false';
                    syncTitlesAndButtons();
                }, { passive: true });

                syncTitlesAndButtons();
            })();
        </script>
    @endif

    @stack('overlays')

    @if($hasPushPermissionControls)
        <dialog
            id="pushPermissionDialog"
            class="push-permission-dialog"
            aria-labelledby="pushPermissionTitle"
            aria-describedby="pushPermissionDescription"
            data-push-permission-entry="{{ $offerPushOnEntry ? 'true' : 'false' }}"
        >
            <div class="push-permission-content">
                <div class="push-permission-heading">
                    <span class="push-permission-icon" aria-hidden="true">
                        <i class="ph-duotone ph-bell-ringing"></i>
                    </span>
                    <h2 id="pushPermissionTitle">Ativar notificações</h2>
                </div>
                <p id="pushPermissionDescription">Receba comunicados e lembretes do Sinorb neste dispositivo.</p>
                @if(request()->routeIs('notifications.index'))
                    <label class="push-permission-sound" data-notification-sounds hidden>
                        Sons no Sinorb <input type="checkbox">
                    </label>
                @endif
                <p class="push-permission-feedback" data-push-permission-feedback role="status" hidden></p>
                <div class="push-permission-actions">
                    <button class="push-permission-button" type="button" data-push-permission-later autofocus>
                        Agora não
                    </button>
                    <button class="push-permission-button primary" type="button" data-push-permission-activate>
                        Ativar
                    </button>
                </div>
            </div>
        </dialog>
    @endif
   
    
    <!-- Lucide Icons -->
    <script src="https://unpkg.com/lucide@latest"></script>
    <script>
        (() => {
            const appHeader = document.querySelector('.app-header');

            function syncHeaderMetrics() {
                if (!appHeader) return;

                const renderedHeight = Math.ceil(
                    appHeader.getBoundingClientRect().height
                );

                document.documentElement.style.setProperty(
                    '--app-header-rendered-height',
                    `${renderedHeight}px`
                );
            }

            syncHeaderMetrics();
            window.addEventListener('resize', syncHeaderMetrics, { passive: true });

            if ('ResizeObserver' in window && appHeader) {
                new ResizeObserver(syncHeaderMetrics).observe(appHeader);
            }

             if (typeof lucide !== 'undefined') {
                lucide.createIcons();
            }

            const menuToggle = document.getElementById('userMenuToggle');
            const menuOverlay = document.getElementById('userMenuOverlay');
            const menuSheet = document.getElementById('userMenuSheet');
            const menuClose = document.getElementById('userMenuClose');

            function setMenuState(open) {
                menuOverlay?.classList.toggle('active', open);
                menuSheet?.classList.toggle('active', open);
                menuToggle?.setAttribute('aria-expanded', open ? 'true' : 'false');
                menuOverlay?.setAttribute('aria-hidden', open ? 'false' : 'true');
                menuSheet?.setAttribute('aria-hidden', open ? 'false' : 'true');
                document.documentElement.classList.toggle('menu-open', open);
            }

            menuToggle?.addEventListener('click', () => setMenuState(true));
            menuClose?.addEventListener('click', () => {
                setMenuState(false);
                menuToggle?.focus({preventScroll: true});
            });
            menuOverlay?.addEventListener('click', () => setMenuState(false));

            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') setMenuState(false);
            });

            document.querySelectorAll('.tenant-switch-form').forEach((form) => {
                form.addEventListener('submit', async (event) => {
                    event.preventDefault();

                    const button = form.querySelector('button');
                    const newSlug = form.dataset.tenantSlug;
                    const currentSlug = @json($currentTenantSlug ?? '');

                    button?.setAttribute('disabled', 'disabled');
                    button?.setAttribute('aria-busy', 'true');
                    window.showGlobalLoading?.('Trocando organização...');

                    try {
                        const response = await fetch(form.action, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: { 'X-Requested-With': 'XMLHttpRequest' },
                            body: new FormData(form),
                        });

                        if (! response.ok) throw new Error('Falha ao trocar de organização.');

                        const currentPath = window.location.pathname;
                        window.location.href = currentSlug && currentPath.includes('/' + currentSlug)
                            ? currentPath.replace('/' + currentSlug, '/' + newSlug)
                            : window.location.href;
                    } catch (error) {
                        console.error(error);
                        button?.removeAttribute('disabled');
                        button?.removeAttribute('aria-busy');
                        window.hideGlobalLoading?.();
                        window.alert('Não foi possível trocar de organização.');
                    }
                });
            });

            document.querySelectorAll('[data-nav-event]').forEach((button) => {
                button.addEventListener('click', () => {
                    window.dispatchEvent(new CustomEvent('bento:navigation-action', {
                        detail: {
                            action: button.dataset.navEvent,
                            key: button.dataset.navKey,
                        },
                    }));
                });
            });

            const activeMobileNavigation =
                document.querySelector(
                    '.nav-tabs .nav-tab.active'
                );

            if (
                activeMobileNavigation
                && window.matchMedia('(max-width: 1023px)').matches
            ) {
                requestAnimationFrame(() => {
                    activeMobileNavigation.scrollIntoView({
                        behavior: 'auto',
                        block: 'nearest',
                        inline: 'center',
                    });
                });
            }

        })();
    </script>

    <?php
        $sgcBuildId = \App\Support\AppBuildVersion::current();
        $sgcPwaConfig = [
            'versionUrl' => route('app.version'),
            'buildId' => $sgcBuildId,
        ];
        if (auth()->check()) {
            $sgcPwaConfig += [
                'nativePushStoreUrl' => route('notifications.push.devices.store'),
                'nativePushDestroyUrl' => route('notifications.push.devices.destroy'),
                'nativePushBindingScope' => hash_hmac('sha256', auth()->id().'|'.request()->session()->getId(), (string) config('app.key')),
            ];
        }
        if ($hasPushPermissionControls && \App\Support\BrowserPush::configured()) {
            $sgcPwaConfig += [
                'browserPushStatusUrl' => route('notifications.push.browser.status'),
                'browserPushStoreUrl' => route('notifications.push.browser.store'),
            ];
        }
        if ((auth()->check() || $memberNotices) && $currentTenantSlug) {
            $sgcPwaConfig += [
                'unreadCountUrl' => route('notifications.unread-count', ['tenant' => $currentTenantSlug]),
                'foregroundSince' => now()->timestamp,
            ];
        }
    ?>
    <script>
        window.SgcPwaConfig = <?= json_encode($sgcPwaConfig, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
    </script>

    <script src="{{ asset('js/image-compressor.js') }}?v={{ filemtime(public_path('js/image-compressor.js')) }}"></script>

    <script>
        (function () {
            const root = document.documentElement;
            const controls = document.querySelectorAll('[data-sgc-theme-toggle]');
            const meta = document.querySelector('meta[name="theme-color"]');
            function paint() {
                const isDark = root.dataset.theme === 'dark';
                controls.forEach(button => {
                    button.setAttribute('aria-pressed', String(isDark));
                    if (button.getAttribute('role') === 'switch') {
                        button.setAttribute('aria-checked', String(isDark));
                    }
                    button.classList.toggle('is-dark', isDark);
                    button.setAttribute('aria-label', isDark ? 'Ativar tema claro' : 'Ativar tema escuro');
                    const icon = button.querySelector('[data-sgc-theme-icon]');
                    if (icon) icon.className = 'ph ' + (isDark ? 'ph-sun' : 'ph-moon');
                    const state = button.querySelector('[data-sgc-theme-state]');
                    if (state) state.textContent = isDark ? 'Ativado' : 'Desativado';
                });
                document.querySelectorAll('[data-sgc-theme-state]').forEach(node => {
                    node.textContent = isDark ? 'Ativado' : 'Desativado';
                });
                document.querySelectorAll('[data-sgc-theme-icon]').forEach(icon => {
                    icon.className = 'ph ' + (isDark ? 'ph-sun' : 'ph-moon');
                });
                if (meta) meta.content = isDark ? '#151a20' : '#173c2e';
                try {
                    window.Capacitor?.Plugins?.NativeDocument?.setThemePreference?.({ theme: isDark ? 'dark' : 'light' });
                } catch (error) {}
                const manifest = document.querySelector('link[rel="manifest"]');
                if (manifest) manifest.href = isDark ? '/manifest-dark.json?v=campo' : '/manifest.json?v=campo';
            }
            controls.forEach(button => button.addEventListener('click', () => {
                root.dataset.theme = root.dataset.theme === 'dark' ? 'light' : 'dark';
                try { localStorage.setItem('sgc-campo-theme', root.dataset.theme); } catch (error) {}
                paint();
                window.dispatchEvent(new CustomEvent('sgc:theme-change', { detail: { theme: root.dataset.theme } }));
            }));
            paint();
        }());
    </script>
    @auth
        @include('auth._app-identity')
        @if(\App\Services\IdentityConfirmation::current(request()) || auth()->user()?->recentlyAuthenticated())
            <script>
                (() => {
                    const cap = window.Capacitor;
                    const native = cap?.isNativePlatform?.() && cap?.getPlatform?.() === 'android'
                        ? cap.Plugins?.NativeAuth : null;
                    if (!native?.deviceLockStatus || !native?.deviceLockEnroll) return;

                    const userId = @json((string) auth()->id());
                    const registerUrl = @json(route('identity.device-lock.register'));
                    const cacheKey = `sgc.device_lock.registered.v1:${userId}`;
                    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

                    const syncDeviceLock = async () => {
                        try {
                            const status = await native.deviceLockStatus({ userId });
                            if (!status?.available) return;
                            let keyId = status.keyId || '';
                            let publicKeySpki = '';
                            let deviceName = status.deviceName || '';
                            if (!status.enrolled || !keyId) {
                                const enrolled = await native.deviceLockEnroll({ userId });
                                keyId = enrolled?.keyId || '';
                                publicKeySpki = enrolled?.publicKeySpki || '';
                                deviceName = enrolled?.deviceName || deviceName;
                            } else {
                                if (localStorage.getItem(cacheKey) === keyId) return;
                                const exported = await native.deviceLockEnroll({ userId });
                                keyId = exported?.keyId || keyId;
                                publicKeySpki = exported?.publicKeySpki || '';
                                deviceName = exported?.deviceName || deviceName;
                            }
                            if (!keyId || !publicKeySpki) return;
                            if (localStorage.getItem(cacheKey) === keyId) return;

                            const response = await fetch(registerUrl, {
                                method: 'POST',
                                credentials: 'same-origin',
                                globalLoader: false,
                                headers: {
                                    Accept: 'application/json',
                                    'Content-Type': 'application/json',
                                    'X-Requested-With': 'XMLHttpRequest',
                                    'X-CSRF-TOKEN': csrf(),
                                },
                                body: JSON.stringify({
                                    key_id: keyId,
                                    public_key_spki: publicKeySpki,
                                    device_name: deviceName,
                                }),
                            });
                            if (response.ok) {
                                localStorage.setItem(cacheKey, keyId);
                            }
                        } catch {}
                    };

                    if ('requestIdleCallback' in window) window.requestIdleCallback(syncDeviceLock, { timeout: 2500 });
                    else setTimeout(syncDeviceLock, 800);
                })();
            </script>
        @endif
        <script>
            try {
                const user = @json((string) auth()->id());
                const accountKey = 'sgc-offline-account';
                const signedOutKey = 'sgc-provider-offline-signed-out';
                const previous = JSON.parse(localStorage.getItem(accountKey) || 'null');
                if (previous?.user !== user || !previous.epoch || localStorage.getItem(signedOutKey)) {
                    localStorage.setItem(accountKey, JSON.stringify({user, epoch: crypto.randomUUID()}));
                }
                localStorage.removeItem(signedOutKey);
                document.addEventListener('submit', event => {
                    if (/\/logout\/?$/.test(new URL(event.target.action).pathname)) localStorage.removeItem(accountKey);
                }, true);
            } catch {}
        </script>
        @if($currentTenantSlug)
            <script type="module" src="{{ asset('assets/provider-offline-store.js') }}?v={{ filemtime(public_path('assets/provider-offline-store.js')) }}"
                data-provider-offline-user="{{ auth()->id() }}"
                data-provider-offline-url="{{ route('provider.offline.data', ['tenant' => $currentTenantSlug]) }}"></script>
        @endif
    @endauth
    <?php
        $sgcKeyboardConfig = config('sgc_keyboard.enabled') ? [
            'enabled' => true,
            'tenantSlug' => $currentTenantSlug,
            'userKey' => auth()->check()
                ? substr(hash_hmac('sha256', (string) auth()->id(), (string) config('app.key')), 0, 16)
                : 'guest',
            'suggestionsUrl' => ($currentTenantSlug && auth()->check())
                ? route('sgc-keyboard.suggestions', ['tenant' => $currentTenantSlug])
                : null,
            'routeName' => request()->route()?->getName(),
        ] : ['enabled' => false];
    ?>
    <script>
        window.SgcKeyboardConfig = <?= json_encode($sgcKeyboardConfig, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
    </script>
    @stack('scripts')
</body>
</html>
