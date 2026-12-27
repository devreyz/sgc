<!doctype html>
<html lang="pt-BR" data-theme="light" data-app-entry>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
    <meta name="theme-color" content="#173c2e">
    <meta name="robots" content="noindex,follow">
    <title>Entrar no Sinorb</title>
    <link rel="manifest" href="/manifest.json?v=campo">
    <link rel="icon" type="image/svg+xml" href="/assets/sinorb/favicon.svg">
    <link rel="icon" href="/assets/favicon.ico?v=campo-light">
    <script src="{{ asset('assets/public-theme.js') }}?v=1"></script>
    <script src="{{ asset('assets/pwa-entry.js') }}?v=3"></script>
    <link rel="stylesheet" href="{{ asset('assets/sgc-app-portal.css') }}?v=6">
    @include('partials.campo-lume')
</head>
<body>
<div class="entry-ambient" aria-hidden="true">
    <span class="entry-ambient-glow entry-ambient-glow--one"></span>
    <span class="entry-ambient-glow entry-ambient-glow--two"></span>
</div>
<main class="entry-page">
    <div class="entry-shell">
        <header class="entry-brand">
            <a href="{{ route('home', ['apresentacao' => 1]) }}" aria-label="Conhecer o Sinorb">
                <x-sinorb-wordmark width="130" />
                <small>{{ config('brand.description') }}</small>
            </a>
            <button type="button" class="entry-theme-toggle" data-public-theme-toggle aria-label="Ativar tema escuro" title="Ativar tema escuro" aria-pressed="false">
                <svg class="icon-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20.4 15.3A9 9 0 0 1 8.7 3.6 9 9 0 1 0 20.4 15.3Z"/></svg>
                <svg class="icon-sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M4.9 4.9l1.4 1.4m11.4 11.4 1.4 1.4m0-14.2-1.4 1.4M6.3 17.7l-1.4 1.4"/></svg>
            </button>
        </header>

        <section class="entry-card" aria-labelledby="entry-title">
            <div class="entry-hero">
                <span class="entry-eyebrow">
                    <span class="entry-eyebrow-dot" aria-hidden="true"></span>
                    Acesso ao sistema
                </span>
                <h1 id="entry-title">Acesse sua<br>organização.</h1>
                <p>Projetos, entregas e serviços da sua organização.</p>
            </div>
            <div class="entry-actions">
                <a class="entry-login" href="{{ route('login') }}">
                    <span>Entrar no Sinorb</span>
                    <span class="entry-login-arrow" aria-hidden="true">→</span>
                </a>
                <nav class="entry-links" aria-label="Acesso e demonstração">
                    <a href="mailto:{{ config('legal.contact_email') }}?subject=Solicitar%20acesso%20ao%20Sinorb">Solicitar acesso</a>
                    <a href="{{ route('home', ['apresentacao' => 1]) }}#contato">Solicitar demonstração</a>
                </nav>
            </div>
        </section>

        <nav class="entry-legal" aria-label="Informações legais e sobre o Sinorb">
            <a href="{{ route('home', ['apresentacao' => 1]) }}">Conhecer o Sinorb</a>
            <a href="/legal/">Central Legal</a>
            <a href="/legal/privacidade.html">Privacidade</a>
            <a href="/legal/termos.html">Termos de uso</a>
        </nav>
    </div>
</main>
</body>
</html>
