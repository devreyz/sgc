<!doctype html>
<html lang="pt-BR" data-theme="light" data-app-entry>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
    <meta name="theme-color" content="#173c2e">
    <meta name="robots" content="noindex,follow">
    <title>Entrar no Sinorb</title>
    <link rel="manifest" href="/manifest.json?v=campo">
    <link rel="icon" href="/assets/favicon.ico?v=campo-light">
    <script src="{{ asset('assets/pwa-entry.js') }}?v=3"></script>
    @include('components.campo-public-style')
    <link rel="stylesheet" href="{{ asset('assets/sgc-app-portal.css') }}?v=5">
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
