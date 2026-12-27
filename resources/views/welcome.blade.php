<!doctype html>
<html lang="pt-BR" data-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#173c2e">
  <meta name="description" content="Sinorb — {{ config('brand.description') }}. Pessoas, projetos, entregas, financeiro e prestação de contas em uma gestão conectada.">
  <meta name="robots" content="index,follow">
  <meta property="og:type" content="website">
  <meta property="og:title" content="Sinorb — {{ config('brand.description') }}">
  <meta property="og:description" content="Da rotina à prestação de contas. Tudo no seu lugar.">
  <meta property="og:locale" content="pt_BR">
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="Sinorb — {{ config('brand.description') }}">
  <meta name="twitter:description" content="Gestão integrada para organizações, projetos, pessoas e operações.">
  <title>Sinorb — Gestão cooperativa com clareza</title>
  <link rel="manifest" href="/manifest.json?v=campo">
  <link rel="icon" type="image/svg+xml" href="/assets/sinorb/favicon.svg">
  <link rel="icon" href="/assets/favicon.ico?v=campo-light">
  <script src="{{ asset('assets/public-theme.js') }}?v=1"></script>
  <script src="{{ asset('assets/pwa-entry.js') }}?v=2"></script>
  <style id="sgc-campo-welcome" nonce="{{ request()->attributes->get('welcome_style_nonce') }}">
:root {
  color-scheme: light;
}
html[data-theme="dark"] {
  color-scheme: dark;
}
.campo-landing {
  --lp-canvas:#f4f6f1;
  --lp-surface:#fffefb;
  --lp-surface-soft:#eef2ea;
  --lp-ink:#14261e;
  --lp-muted:#53685e;
  --lp-faint:#76887f;
  --lp-rule:#dce5dd;
  --lp-rule-strong:#c5d4c8;
  --lp-deep:#173c2e;
  --lp-deep-a:#165b42;
  --lp-deep-b:#0f3f2e;
  --lp-on-deep:#f3f7f2;
  --lp-accent:#cfe866;
  --lp-on-accent:#173c2e;
  --lp-accent-hover:#dff480;
  --lp-success:#165b42;
  --lp-warn:#946525;
  --lp-alert-bg:#fbf3df;
  --lp-shadow:0 22px 60px rgb(15 41 31 / .085), 0 2px 8px rgb(15 41 31 / .03);
  --lp-ring:rgb(22 121 86 / .28);
  background:var(--lp-canvas);
  color:var(--lp-ink);
  margin:0;
  min-width:320px;
  font-family:Inter,ui-sans-serif,-apple-system,BlinkMacSystemFont,"Segoe UI",Arial,sans-serif;
  font-size:15px;
  line-height:1.55;
  -webkit-font-smoothing:antialiased;
  display:block;
  min-height:100vh;
}
html[data-theme="dark"] .campo-landing,
.theme-toggle-input:checked ~ .campo-landing {
  color-scheme:dark;
  --lp-canvas:#0f1514;
  --lp-surface:#161f1e;
  --lp-surface-soft:#1d2926;
  --lp-ink:#eef5f1;
  --lp-muted:#9eb3aa;
  --lp-faint:#748b81;
  --lp-rule:#2a3a35;
  --lp-rule-strong:#384d46;
  --lp-deep:#0f2c21;
  --lp-deep-a:#1f7a57;
  --lp-deep-b:#14563d;
  --lp-on-deep:#f2f9f5;
  --lp-accent:#cfe866;
  --lp-on-accent:#14261e;
  --lp-accent-hover:#dff480;
  --lp-success:#65d49c;
  --lp-warn:#fbbf24;
  --lp-alert-bg:rgb(251 191 36 / .14);
  --lp-shadow:0 26px 64px rgb(0 0 0 / .44);
  --lp-ring:rgb(74 202 146 / .32);
}

html { scroll-behavior:smooth; scroll-padding-top:90px; }
body { margin:0; background:#f4f6f1; }
html[data-theme="dark"] body { background:#0f1514; }
[hidden] { display:none!important; }

.theme-toggle-input {
  position:absolute;
  width:1px;
  height:1px;
  opacity:0;
  overflow:hidden;
  clip-path:inset(50%);
}
.campo-landing *, .campo-landing *::before, .campo-landing *::after { box-sizing:border-box; }
.campo-landing a { text-decoration:none; color:inherit; }
.campo-landing :is(a,button,input,textarea,summary,label.lp-theme-toggle):focus-visible {
  outline:none;
  box-shadow:0 0 0 3px var(--lp-ring);
}
.campo-landing button, .campo-landing input, .campo-landing textarea { font:inherit; }
.campo-landing button { cursor:pointer; }
.campo-landing h1,.campo-landing h2,.campo-landing h3,.campo-landing h4,.campo-landing p { margin-top:0; }

/* Wordmark swap (light/dark) */
.sinorb-wordmark { display:inline-flex; align-items:center; line-height:0; }
.sinorb-wordmark > img { display:block; height:auto; max-width:100%; }
html:not([data-theme="dark"]) .sinorb-wordmark .sinorb-wordmark-dark,
html[data-theme="dark"] .sinorb-wordmark .sinorb-wordmark-light { display:none; }
.theme-toggle-input:checked ~ .campo-landing .sinorb-wordmark .sinorb-wordmark-light { display:none; }
.theme-toggle-input:checked ~ .campo-landing .sinorb-wordmark .sinorb-wordmark-dark { display:block; }

.campo-landing .lp-container { width:min(100% - 64px,1320px); margin-inline:auto; min-width:0; }
.campo-landing .lp-icon { width:20px; height:20px; fill:none; stroke:currentColor; stroke-width:1.75; stroke-linecap:round; stroke-linejoin:round; display:block; flex-shrink:0; }
.campo-landing .lp-icons { position:absolute; width:0; height:0; overflow:hidden; }

.campo-landing .lp-eyebrow {
  display:inline-flex;
  align-items:center;
  gap:8px;
  color:var(--lp-success);
  font-weight:800;
  font-size:11px;
  letter-spacing:.14em;
  line-height:1.3;
  text-transform:uppercase;
}
.campo-landing .lp-button {
  display:inline-flex;
  align-items:center;
  justify-content:center;
  gap:14px;
  min-height:52px;
  padding:13px 22px;
  border:1px solid var(--lp-rule-strong);
  border-radius:14px;
  font-size:13.5px;
  font-weight:720;
  letter-spacing:-.01em;
  white-space:nowrap;
  transition:background .16s ease,border-color .16s ease,transform .16s ease,box-shadow .16s ease;
}
.campo-landing .lp-button:hover { transform:translateY(-1px); }
.campo-landing .lp-button-primary {
  background:linear-gradient(135deg,var(--lp-deep-a) 0%,var(--lp-deep-b) 100%);
  color:#ffffff;
  border-color:transparent;
  box-shadow:0 12px 28px rgb(15 63 46 / .2);
}
.campo-landing .lp-button-primary:hover { filter:brightness(1.06); box-shadow:0 16px 32px rgb(15 63 46 / .25); }
.campo-landing .lp-button-primary .lp-icon { color:var(--lp-accent); }
html[data-theme="dark"] .campo-landing .lp-button-primary,
.theme-toggle-input:checked ~ .campo-landing .lp-button-primary {
  background:var(--lp-accent);
  color:var(--lp-on-accent);
  box-shadow:0 12px 28px rgb(0 0 0 / .3);
}
html[data-theme="dark"] .campo-landing .lp-button-primary .lp-icon,
.theme-toggle-input:checked ~ .campo-landing .lp-button-primary .lp-icon { color:var(--lp-on-accent); }

.campo-landing .lp-button-outline {
  background:var(--lp-surface);
  color:var(--lp-ink);
  border-color:var(--lp-rule-strong);
}
.campo-landing .lp-button-outline:hover { border-color:var(--lp-success); background:var(--lp-surface-soft); }

.campo-landing .lp-button-gold {
  background:var(--lp-accent);
  color:var(--lp-on-accent);
  border-color:var(--lp-accent);
  box-shadow:0 12px 26px rgb(0 0 0 / .22);
}
.campo-landing .lp-button-gold:hover { background:var(--lp-accent-hover); }

.campo-landing .lp-text-link {
  display:inline-flex;
  align-items:center;
  gap:10px;
  color:var(--lp-success);
  font-size:13.5px;
  font-weight:760;
  border-bottom:1.5px solid color-mix(in srgb,var(--lp-success) 38%,transparent);
  padding-bottom:6px;
}
.campo-landing .lp-text-link svg { width:16px; height:16px; transition:transform .2s; }
.campo-landing .lp-text-link:hover svg { transform:translateX(4px); }

/* HEADER */
.campo-landing .lp-header {
  position:sticky;
  top:0;
  z-index:60;
  border-bottom:1px solid var(--lp-rule);
  background:color-mix(in srgb,var(--lp-surface) 95%,transparent);
  backdrop-filter:blur(14px);
}
.campo-landing .lp-header-inner { height:76px; display:flex; align-items:center; gap:24px; }
.campo-landing .lp-logo { display:inline-flex; align-items:center; flex-shrink:0; border-radius:8px; }
.campo-landing .lp-main-nav { display:flex; align-items:center; gap:clamp(14px,2vw,28px); margin-left:auto; }
.campo-landing .lp-main-nav a { font-size:13px; font-weight:680; color:var(--lp-muted); transition:color .15s; }
.campo-landing .lp-main-nav a:hover { color:var(--lp-ink); }
.campo-landing .lp-header-actions { display:flex; align-items:center; gap:10px; flex-shrink:0; margin-left:4px; }
.campo-landing .lp-theme-toggle {
  display:grid;
  place-items:center;
  width:42px;
  height:42px;
  flex:0 0 auto;
  border-radius:12px;
  border:1px solid var(--lp-rule);
  background:var(--lp-surface-soft);
  color:var(--lp-ink);
  cursor:pointer;
  transition:border-color .15s,background .15s;
}
.campo-landing .lp-theme-toggle:hover { border-color:var(--lp-success); }
.campo-landing .lp-theme-toggle .lp-icon { width:19px; height:19px; }
.campo-landing .lp-theme-toggle .theme-sun { display:none; }
html[data-theme="dark"] .campo-landing .lp-theme-toggle .theme-sun,
.theme-toggle-input:checked ~ .campo-landing .lp-theme-toggle .theme-sun { display:block; }
html[data-theme="dark"] .campo-landing .lp-theme-toggle .theme-moon,
.theme-toggle-input:checked ~ .campo-landing .lp-theme-toggle .theme-moon { display:none; }

.campo-landing .lp-signin {
  display:inline-flex;
  align-items:center;
  gap:9px;
  padding:0 18px;
  height:42px;
  border-radius:12px;
  background:linear-gradient(135deg,var(--lp-deep-a),var(--lp-deep-b));
  color:#ffffff;
  font-size:13px;
  font-weight:750;
  box-shadow:0 8px 20px rgb(15 63 46 / .18);
  transition:filter .15s,transform .15s;
}
.campo-landing .lp-signin:hover { filter:brightness(1.07); transform:translateY(-1px); }
.campo-landing .lp-signin .lp-icon { width:16px; height:16px; color:var(--lp-accent); }
html[data-theme="dark"] .campo-landing .lp-signin,
.theme-toggle-input:checked ~ .campo-landing .lp-signin {
  background:var(--lp-accent);
  color:var(--lp-on-accent);
}
html[data-theme="dark"] .campo-landing .lp-signin .lp-icon,
.theme-toggle-input:checked ~ .campo-landing .lp-signin .lp-icon { color:var(--lp-on-accent); }

.campo-landing .lp-menu-details { display:none; position:relative; }
.campo-landing .lp-menu-details summary { list-style:none; cursor:pointer; }
.campo-landing .lp-menu-details summary::-webkit-details-marker { display:none; }
.campo-landing .lp-menu-button {
  display:grid;
  place-items:center;
  width:42px;
  height:42px;
  border:1px solid var(--lp-rule);
  background:var(--lp-surface-soft);
  color:var(--lp-ink);
  border-radius:12px;
}
.campo-landing .lp-menu-dropdown {
  position:absolute;
  top:calc(100% + 12px);
  right:0;
  z-index:80;
  width:min(300px,calc(100vw - 28px));
  padding:8px 16px 12px;
  border-radius:16px;
  border:1px solid var(--lp-rule-strong);
  background:var(--lp-surface);
  box-shadow:var(--lp-shadow);
}
.campo-landing .lp-menu-dropdown a { display:block; padding:12px 4px; border-bottom:1px solid var(--lp-rule); color:var(--lp-ink); font-size:14px; font-weight:700; }
.campo-landing .lp-menu-dropdown a:last-child { border-bottom:0; color:var(--lp-success); }

/* HERO */
.campo-landing .lp-hero {
  position:relative;
  overflow:hidden;
  padding-block:clamp(56px,7vw,96px);
  background:
    radial-gradient(circle at 14% 8%, rgb(121 184 153 / .18) 0, transparent 42%),
    radial-gradient(circle at 88% 92%, rgb(207 232 102 / .14) 0, transparent 36%),
    var(--lp-canvas);
}
.campo-landing .lp-hero::after {
  content:"";
  position:absolute;
  right:-180px;
  top:-160px;
  width:520px;
  height:520px;
  border-radius:50%;
  border:1px solid color-mix(in srgb,var(--lp-success) 14%,transparent);
  box-shadow:0 0 0 58px color-mix(in srgb,var(--lp-success) 6%,transparent);
  pointer-events:none;
}
.campo-landing .lp-hero-grid {
  position:relative;
  z-index:1;
  display:grid;
  grid-template-columns:minmax(0,.95fr) minmax(0,1.05fr);
  gap:clamp(36px,5vw,78px);
  align-items:center;
}
.campo-landing .lp-hero-copy { min-width:0; }
.campo-landing .lp-kicker {
  display:inline-flex;
  align-items:center;
  gap:8px;
  padding:6px 13px;
  border:1px solid var(--lp-rule-strong);
  border-radius:999px;
  background:var(--lp-surface);
  font-size:11px;
  font-weight:800;
  letter-spacing:.08em;
  color:var(--lp-success);
  text-transform:uppercase;
}
.campo-landing .lp-kicker-dot { width:7px; height:7px; border-radius:50%; background:var(--lp-accent); box-shadow:0 0 0 2px color-mix(in srgb,var(--lp-deep-a) 22%,transparent); }
.campo-landing .lp-hero h1 {
  font-size:clamp(40px,4.9vw,70px);
  max-width:680px;
  line-height:1.04;
  letter-spacing:-.055em;
  font-weight:850;
  margin:22px 0 20px;
}
.campo-landing .lp-hero h1 span { color:var(--lp-success); }
html[data-theme="dark"] .campo-landing .lp-hero h1 span,
.theme-toggle-input:checked ~ .campo-landing .lp-hero h1 span { color:var(--lp-accent); }
.campo-landing .lp-lead { max-width:520px; font-size:clamp(15px,1.35vw,17px); line-height:1.7; color:var(--lp-muted); }
.campo-landing .lp-hero-cta { display:flex; flex-wrap:wrap; gap:12px; margin-top:28px; }
.campo-landing .lp-hero-meta {
  display:flex;
  flex-wrap:wrap;
  gap:10px 22px;
  margin-top:28px;
  padding-top:20px;
  border-top:1px solid var(--lp-rule);
  font-size:12.5px;
  font-weight:650;
  color:var(--lp-muted);
}
.campo-landing .lp-hero-meta span { display:inline-flex; align-items:center; gap:7px; }
.campo-landing .lp-hero-meta .lp-icon { width:16px; height:16px; color:var(--lp-success); }

/* Hero visual mockup */
.campo-landing .lp-product-stage { min-width:0; position:relative; }
.campo-landing .lp-stage-label {
  display:flex;
  align-items:center;
  gap:8px;
  font-size:10.5px;
  letter-spacing:.12em;
  font-weight:800;
  color:var(--lp-ink);
  margin-bottom:12px;
  text-transform:uppercase;
}
.campo-landing .lp-stage-label span { color:var(--lp-faint); }
.campo-landing .lp-app-shot {
  display:grid;
  grid-template-columns:148px minmax(0,1fr);
  min-width:0;
  background:var(--lp-surface);
  border:1px solid var(--lp-rule-strong);
  border-radius:20px;
  overflow:hidden;
  box-shadow:var(--lp-shadow);
  min-height:390px;
}
.campo-landing .lp-shot-side {
  display:flex;
  flex-direction:column;
  background:linear-gradient(180deg,var(--lp-deep-a) 0%,var(--lp-deep-b) 100%);
  color:var(--lp-on-deep);
  padding:20px 10px 16px;
  min-width:0;
}
.campo-landing .lp-shot-mark {
  display:grid;
  place-items:center;
  width:38px;
  height:38px;
  background:var(--lp-accent);
  border-radius:12px;
  margin:0 0 24px 8px;
}
.campo-landing .lp-shot-mark img { width:24px; height:24px; object-fit:contain; display:block; }
.campo-landing .lp-shot-side-line {
  display:flex;
  align-items:center;
  gap:10px;
  min-height:40px;
  padding:6px 10px;
  border-radius:10px;
  font-size:11.5px;
  font-weight:650;
  color:rgb(243 247 242 / .74);
}
.campo-landing .lp-shot-side-line svg { height:16px; width:16px; }
.campo-landing .lp-shot-side-line.active { background:var(--lp-accent); color:var(--lp-on-accent); font-weight:800; }
.campo-landing .lp-shot-main { min-width:0; display:flex; flex-direction:column; }
.campo-landing .lp-shot-toolbar {
  display:flex;
  align-items:center;
  justify-content:space-between;
  height:54px;
  padding:0 22px;
  border-bottom:1px solid var(--lp-rule);
  font-size:11.5px;
  font-weight:650;
  color:var(--lp-muted);
}
.campo-landing .lp-shot-crumb b { padding:0 8px; color:var(--lp-faint); font-weight:400; }
.campo-landing .lp-shot-pill {
  padding:4px 10px;
  border-radius:999px;
  background:var(--lp-surface-soft);
  color:var(--lp-success);
  font-size:10px;
  font-weight:800;
}
.campo-landing .lp-shot-content { padding:24px; flex:1; }
.campo-landing .lp-shot-heading strong { display:block; font-size:21px; line-height:1.15; letter-spacing:-.04em; color:var(--lp-ink); }
.campo-landing .lp-shot-heading small { display:block; color:var(--lp-muted); font-size:12px; margin-top:6px; }
.campo-landing .lp-shot-list {
  margin-top:20px;
  border:1px solid var(--lp-rule);
  border-radius:14px;
  background:var(--lp-canvas);
  overflow:hidden;
}
.campo-landing .lp-shot-list > div {
  display:grid;
  grid-template-columns:34px minmax(0,1fr) auto;
  align-items:center;
  gap:12px;
  padding:13px 14px;
  border-top:1px solid var(--lp-rule);
}
.campo-landing .lp-shot-list > div:first-child { border-top:0; }
.campo-landing .lp-shot-list-icon {
  display:grid;
  place-items:center;
  width:34px;
  height:34px;
  border-radius:10px;
  background:var(--lp-surface);
  border:1px solid var(--lp-rule);
  color:var(--lp-success);
}
.campo-landing .lp-shot-list-icon svg { width:16px; height:16px; }
.campo-landing .lp-shot-list b { display:block; font-size:12.5px; line-height:1.25; color:var(--lp-ink); }
.campo-landing .lp-shot-list small { display:block; margin-top:2px; color:var(--lp-muted); font-size:11px; line-height:1.3; }
.campo-landing .lp-shot-list em {
  border-radius:999px;
  background:var(--lp-alert-bg);
  color:var(--lp-warn);
  font-size:10px;
  font-weight:800;
  font-style:normal;
  padding:4px 9px;
  white-space:nowrap;
}
.campo-landing .lp-shot-list em.complete {
  background:color-mix(in srgb,var(--lp-success) 13%,var(--lp-surface));
  color:var(--lp-success);
}
.campo-landing .lp-stage-footnote { text-align:right; margin-top:10px; font-size:11px; color:var(--lp-faint); }

/* SECTIONS */
.campo-landing .lp-section { padding-block:clamp(68px,7.5vw,112px); }
.campo-landing .lp-section-heading { max-width:820px; margin-bottom:44px; }
.campo-landing .lp-section-heading h2,
.campo-landing .lp-platform h2,
.campo-landing .lp-assurance h2,
.campo-landing .lp-faq h2,
.campo-landing .lp-contact h2 {
  font-size:clamp(32px,3.9vw,56px);
  line-height:1.08;
  letter-spacing:-.05em;
  font-weight:840;
  margin:14px 0 16px;
}
.campo-landing .lp-section-heading h2 em,
.campo-landing .lp-platform h2 em { font-style:normal; color:var(--lp-success); }
html[data-theme="dark"] .campo-landing .lp-section-heading h2 em,
.theme-toggle-input:checked ~ .campo-landing .lp-section-heading h2 em { color:var(--lp-accent); }
.campo-landing .lp-section-heading p,
.campo-landing .lp-platform-copy > p,
.campo-landing .lp-assurance-layout > div > p,
.campo-landing .lp-faq-grid > div > p,
.campo-landing .lp-contact-copy > p {
  color:var(--lp-muted);
  max-width:560px;
  font-size:15.5px;
  line-height:1.7;
}
.campo-landing .lp-heading-split { max-width:none; display:grid; grid-template-columns:minmax(0,1fr) minmax(0,.72fr); gap:42px; align-items:end; }
.campo-landing .lp-heading-split p { margin:0 0 10px; }

/* FEATURES */
.campo-landing .lp-features { background:var(--lp-surface); border-top:1px solid var(--lp-rule); }
.campo-landing .lp-feature-list { border-top:1px solid var(--lp-rule); }
.campo-landing .lp-feature-row {
  display:grid;
  grid-template-columns:46px 52px minmax(0,1fr) 128px;
  gap:22px;
  align-items:center;
  min-height:116px;
  padding:22px 14px;
  border-bottom:1px solid var(--lp-rule);
  transition:background .16s ease;
}
.campo-landing .lp-feature-row:hover { background:var(--lp-surface-soft); }
.campo-landing .lp-feature-number { font-size:12px; font-weight:850; color:var(--lp-faint); font-variant-numeric:tabular-nums; }
.campo-landing .lp-feature-icon {
  display:grid;
  place-items:center;
  width:48px;
  height:48px;
  border:1px solid var(--lp-rule-strong);
  background:var(--lp-canvas);
  border-radius:14px;
  color:var(--lp-success);
}
.campo-landing .lp-feature-icon .lp-icon { width:21px; height:21px; }
.campo-landing .lp-feature-row h3 { font-size:clamp(18px,1.55vw,22px); margin:0 0 4px; letter-spacing:-.03em; font-weight:800; }
.campo-landing .lp-feature-row p { font-size:13.5px; line-height:1.55; color:var(--lp-muted); margin:0; max-width:650px; }
.campo-landing .lp-feature-tag {
  justify-self:end;
  padding:5px 10px;
  border-radius:999px;
  border:1px solid var(--lp-rule);
  background:var(--lp-canvas);
  font-size:10px;
  color:var(--lp-muted);
  font-weight:800;
  letter-spacing:.1em;
}

/* SERVICES / PLATFORM */
.campo-landing .lp-platform { background:var(--lp-canvas); border-block:1px solid var(--lp-rule); }
.campo-landing .lp-platform-inner {
  display:grid;
  grid-template-columns:minmax(0,.9fr) minmax(0,1.1fr);
  gap:clamp(34px,5vw,78px);
  align-items:center;
}
.campo-landing .lp-platform-window {
  border:1px solid var(--lp-rule-strong);
  border-radius:20px;
  overflow:hidden;
  background:var(--lp-surface);
  box-shadow:var(--lp-shadow);
}
.campo-landing .lp-window-top {
  height:44px;
  padding:0 18px;
  display:flex;
  align-items:center;
  justify-content:space-between;
  border-bottom:1px solid var(--lp-rule);
  background:var(--lp-surface-soft);
}
.campo-landing .lp-window-dots { display:flex; gap:6px; }
.campo-landing .lp-window-dots i { width:8px; height:8px; border-radius:50%; background:var(--lp-rule-strong); }
.campo-landing .lp-window-top small { font-size:10px; font-weight:780; letter-spacing:.1em; color:var(--lp-muted); text-transform:uppercase; }
.campo-landing .lp-platform-window-body { padding:26px; }
.campo-landing .lp-platform-window h3 { font-size:clamp(22px,2.2vw,28px); letter-spacing:-.04em; font-weight:830; margin:0 0 18px; }
.campo-landing .lp-window-rows { border:1px solid var(--lp-rule); border-radius:14px; background:var(--lp-canvas); overflow:hidden; }
.campo-landing .lp-window-rows > div {
  display:flex;
  gap:14px;
  justify-content:space-between;
  align-items:center;
  padding:15px 16px;
  border-top:1px solid var(--lp-rule);
}
.campo-landing .lp-window-rows > div:first-child { border-top:0; }
.campo-landing .lp-window-rows span { display:inline-flex; align-items:center; gap:9px; font-size:13px; font-weight:700; color:var(--lp-ink); }
.campo-landing .lp-window-rows strong { font-size:12.5px; color:var(--lp-muted); font-weight:620; text-align:right; }
.campo-landing .lp-window-dot { width:8px; height:8px; border-radius:50%; background:var(--lp-success); flex-shrink:0; }

/* PROCESS */
.campo-landing .lp-process { background:var(--lp-surface); }
.campo-landing .lp-process-grid {
  display:grid;
  grid-template-columns:repeat(4,minmax(0,1fr));
  gap:16px;
}
.campo-landing .lp-process-grid article {
  padding:24px 22px;
  border:1px solid var(--lp-rule);
  border-radius:18px;
  background:var(--lp-canvas);
}
.campo-landing .lp-process-grid article > span {
  display:flex;
  justify-content:space-between;
  align-items:center;
  color:var(--lp-success);
  font-size:12px;
  font-weight:850;
  margin-bottom:24px;
}
.campo-landing .lp-process-grid article > span svg { width:17px; height:17px; }
.campo-landing .lp-process-grid h3 { font-size:21px; line-height:1.18; letter-spacing:-.04em; margin-bottom:10px; font-weight:820; }
.campo-landing .lp-process-grid p { color:var(--lp-muted); font-size:13px; line-height:1.6; margin:0; }

/* ASSURANCE */
.campo-landing .lp-assurance {
  position:relative;
  isolation:isolate;
  overflow:hidden;
  background:linear-gradient(135deg,#165b42 0%,#0f3f2e 100%);
  color:#f3f7f2;
}
.campo-landing .lp-assurance::after {
  content:"";
  position:absolute;
  z-index:-1;
  inset:0;
  pointer-events:none;
  background:radial-gradient(circle at 92% 118%,transparent 32%,rgb(207 232 102 / .13) 32.3% 32.7%,transparent 33% 48%,rgb(207 232 102 / .12) 48.3% 48.7%,transparent 49%);
}
.campo-landing .lp-assurance-layout {
  display:grid;
  grid-template-columns:minmax(0,1fr) minmax(0,.95fr);
  gap:clamp(40px,7vw,108px);
  align-items:start;
}
.campo-landing .lp-assurance .lp-eyebrow { color:var(--lp-accent); }
.campo-landing .lp-assurance h2 { color:#ffffff; max-width:580px; }
.campo-landing .lp-assurance-layout > div > p { color:rgb(235 245 237 / .82); margin:0 0 28px; }
.campo-landing .lp-assurance-list { border-top:1px solid rgb(255 255 255 / .18); }
.campo-landing .lp-assurance-list > div {
  display:flex;
  gap:16px;
  padding:20px 6px;
  border-bottom:1px solid rgb(255 255 255 / .18);
}
.campo-landing .lp-assurance-list > div > .lp-icon { width:22px; height:22px; color:var(--lp-accent); margin-top:2px; }
.campo-landing .lp-assurance-list strong { display:block; font-size:14.5px; font-weight:760; color:#ffffff; }
.campo-landing .lp-assurance-list small { display:block; margin-top:4px; font-size:12.5px; line-height:1.5; color:rgb(235 245 237 / .72); }

/* FAQ */
.campo-landing .lp-faq { background:var(--lp-canvas); border-bottom:1px solid var(--lp-rule); }
.campo-landing .lp-faq-grid { display:grid; grid-template-columns:minmax(0,.78fr) minmax(0,1fr); gap:clamp(40px,7vw,104px); }
.campo-landing .lp-faq-grid > div > p { margin:0 0 26px; max-width:360px; }
.campo-landing .lp-faq-list { display:grid; gap:10px; }
.campo-landing .lp-faq-list details {
  border:1px solid var(--lp-rule);
  border-radius:14px;
  background:var(--lp-surface);
  overflow:hidden;
}
.campo-landing .lp-faq-list details[open] { border-color:var(--lp-rule-strong); }
.campo-landing .lp-faq-list summary {
  list-style:none;
  display:flex;
  gap:14px;
  justify-content:space-between;
  align-items:center;
  padding:18px 20px;
  font-size:14.5px;
  font-weight:740;
  cursor:pointer;
  line-height:1.4;
}
.campo-landing .lp-faq-list summary::-webkit-details-marker { display:none; }
.campo-landing .lp-faq-list summary .lp-icon { width:18px; height:18px; transition:transform .18s; color:var(--lp-success); }
.campo-landing .lp-faq-list details[open] summary .lp-icon { transform:rotate(180deg); }
.campo-landing .lp-faq-list details p { padding:0 20px 18px; margin:0; color:var(--lp-muted); font-size:13.5px; line-height:1.68; }

/* CONTACT */
.campo-landing .lp-contact { background:var(--lp-surface); }
.campo-landing .lp-contact-card {
  display:grid;
  grid-template-columns:minmax(0,1.1fr) minmax(0,.9fr);
  gap:32px;
  align-items:center;
  padding:clamp(28px,4vw,52px);
  border:1px solid var(--lp-rule-strong);
  border-radius:24px;
  background:var(--lp-canvas);
  box-shadow:var(--lp-shadow);
}
.campo-landing .lp-contact-card h2 { margin:12px 0 14px; font-size:clamp(28px,3.2vw,44px); }
.campo-landing .lp-contact-card p { margin:0; color:var(--lp-muted); font-size:15px; line-height:1.68; max-width:520px; }
.campo-landing .lp-contact-actions {
  display:grid;
  gap:12px;
  padding:24px;
  border:1px solid var(--lp-rule);
  border-radius:18px;
  background:var(--lp-surface);
}
.campo-landing .lp-contact-links {
  display:flex;
  flex-wrap:wrap;
  gap:8px;
  padding-top:12px;
  border-top:1px solid var(--lp-rule);
}
.campo-landing .lp-contact-links a {
  display:inline-flex;
  align-items:center;
  min-height:38px;
  padding:6px 13px;
  border-radius:999px;
  border:1px solid var(--lp-rule);
  background:var(--lp-surface-soft);
  color:var(--lp-ink);
  font-size:12.5px;
  font-weight:650;
}
.campo-landing .lp-contact-links a:hover { border-color:var(--lp-success); }

/* FOOTER */
.campo-landing .lp-footer { background:#14261e; color:#f3f7f2; padding:62px 0 26px; }
.campo-landing .lp-footer-top { display:grid; grid-template-columns:1.1fr 1fr; gap:40px; padding-bottom:46px; }
.campo-landing .lp-footer-top > div > p { max-width:360px; color:rgb(243 247 242 / .68); font-size:13.5px; line-height:1.65; margin:16px 0 0; }
.campo-landing .lp-footer-links { display:grid; grid-template-columns:1fr 1fr; gap:24px; }
.campo-landing .lp-footer-links > div { display:flex; flex-direction:column; align-items:flex-start; gap:9px; }
.campo-landing .lp-footer-links strong { font-size:10.5px; letter-spacing:.14em; text-transform:uppercase; color:var(--lp-accent); margin-bottom:6px; }
.campo-landing .lp-footer-links a { color:rgb(243 247 242 / .74); font-size:13px; line-height:1.6; }
.campo-landing .lp-footer-links a:hover { color:#ffffff; text-decoration:underline; text-underline-offset:3px; }
.campo-landing .lp-footer-bottom {
  border-top:1px solid rgb(243 247 242 / .14);
  display:flex;
  justify-content:space-between;
  gap:20px;
  align-items:center;
  padding-top:22px;
  font-size:12px;
  color:rgb(243 247 242 / .58);
}
.campo-landing .lp-footer-bottom div { display:flex; flex-wrap:wrap; gap:18px; }
.campo-landing .lp-footer-bottom a:hover { color:#ffffff; text-decoration:underline; }

/* RESPONSIVE */
@media (max-width:1024px) {
  .campo-landing .lp-main-nav { display:none; }
  .campo-landing .lp-menu-details { display:block; }
  .campo-landing .lp-header-actions { margin-left:auto; }
  .campo-landing .lp-hero-grid,
  .campo-landing .lp-platform-inner,
  .campo-landing .lp-assurance-layout,
  .campo-landing .lp-faq-grid,
  .campo-landing .lp-contact-card { grid-template-columns:1fr; }
  .campo-landing .lp-heading-split { grid-template-columns:1fr; gap:12px; }
  .campo-landing .lp-process-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
}
@media (max-width:767px) {
  .campo-landing .lp-container { width:min(100% - 32px,1320px); }
  .campo-landing .lp-header-inner { height:68px; }
  .campo-landing .lp-feature-row { grid-template-columns:28px 42px minmax(0,1fr); gap:12px; min-height:0; padding:18px 4px; }
  .campo-landing .lp-feature-tag { display:none; }
  .campo-landing .lp-footer-top { grid-template-columns:1fr; }
}
@media (max-width:560px) {
  .campo-landing .lp-app-shot { grid-template-columns:56px minmax(0,1fr); min-height:0; }
  .campo-landing .lp-shot-side { padding:14px 6px; }
  .campo-landing .lp-shot-mark { width:34px; height:34px; margin:0 auto 18px; }
  .campo-landing .lp-shot-side-line { justify-content:center; padding:8px 0; }
  .campo-landing .lp-shot-side-line span { display:none; }
  .campo-landing .lp-shot-content { padding:16px; }
  .campo-landing .lp-shot-list > div { grid-template-columns:30px minmax(0,1fr); }
  .campo-landing .lp-shot-list em { grid-column:2; justify-self:start; }
  .campo-landing .lp-process-grid { grid-template-columns:1fr; }
  .campo-landing .lp-hero-cta { display:grid; grid-template-columns:1fr; }
  .campo-landing .lp-footer-bottom { flex-direction:column; align-items:flex-start; }
}
@media (prefers-reduced-motion:reduce) {
  .campo-landing *, .campo-landing *::before, .campo-landing *::after {
    scroll-behavior:auto!important;
    animation-duration:.01ms!important;
    transition-duration:.01ms!important;
  }
}
  </style>
  @include('partials.campo-lume')
</head>
<body>
  <input id="sgcDarkMode" class="theme-toggle-input" type="checkbox" aria-label="Ativar tema escuro">
  <div class="campo-welcome campo-landing">

  <svg xmlns="http://www.w3.org/2000/svg" aria-hidden="true" class="lp-icons" viewBox="0 0 24 24">
    <symbol id="lp-sun" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M4.9 4.9l1.4 1.4m11.4 11.4 1.4 1.4m0-14.2-1.4 1.4M6.3 17.7l-1.4 1.4"/></symbol>
    <symbol id="lp-moon" viewBox="0 0 24 24"><path d="M20.4 15.3A9 9 0 0 1 8.7 3.6 9 9 0 1 0 20.4 15.3Z"/></symbol>
    <symbol id="lp-arrow" viewBox="0 0 24 24"><path d="M4 12h16m-7-7 7 7-7 7"/></symbol>
    <symbol id="lp-chevron" viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></symbol>
    <symbol id="lp-menu" viewBox="0 0 24 24"><path d="M4 7h16M4 12h16M4 17h16"/></symbol>
    <symbol id="lp-lock" viewBox="0 0 24 24"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></symbol>
    <symbol id="lp-check" viewBox="0 0 24 24"><path d="m4 12 5 5L20 6"/></symbol>
    <symbol id="lp-users" viewBox="0 0 24 24"><path d="M16 20v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M22 20v-2a4 4 0 0 0-3-3.87M16 4a4 4 0 0 1 0 8"/><circle cx="9" cy="7" r="4"/></symbol>
    <symbol id="lp-box" viewBox="0 0 24 24"><path d="m12 3 9 5-9 5-9-5 9-5Zm-9 5v9l9 5 9-5V8M12 13v9"/></symbol>
    <symbol id="lp-wallet" viewBox="0 0 24 24"><path d="M20 7V5a2 2 0 0 0-2-2H5a3 3 0 0 0-3 3v13a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-9a3 3 0 0 0-3-3H3"/><path d="M22 12h-7a2 2 0 0 0 0 4h7"/></symbol>
    <symbol id="lp-archive" viewBox="0 0 24 24"><path d="M4 4h16v4H4zM6 8v12h12V8m-9 5h6"/></symbol>
    <symbol id="lp-chart" viewBox="0 0 24 24"><path d="M3 3v18h18M7 16l5-5 4 3 5-7"/></symbol>
    <symbol id="lp-shield" viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></symbol>
    <symbol id="lp-layers" viewBox="0 0 24 24"><path d="m12 3 9 5-9 5-9-5 9-5ZM3 12l9 5 9-5M3 16l9 5 9-5"/></symbol>
    <symbol id="lp-file" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h8"/></symbol>
  </svg>

  <header id="top" class="lp-header">
    <div class="lp-container lp-header-inner">
      <a class="lp-logo" href="#inicio" aria-label="Sinorb, voltar ao início">
        <x-sinorb-wordmark width="118" />
      </a>
      <nav class="lp-main-nav" aria-label="Navegação principal">
        <a href="#recursos">Recursos</a>
        <a href="#plataforma">A plataforma</a>
        <a href="#beneficios">Como funciona</a>
        <a href="#seguranca">Segurança</a>
        <a href="#faq">Dúvidas</a>
        <a href="/legal/">Central Legal</a>
      </nav>
      <div class="lp-header-actions">
        <label for="sgcDarkMode" class="lp-theme-toggle" title="Alternar tema claro ou escuro" aria-label="Alternar tema claro ou escuro">
          <svg class="lp-icon theme-moon" aria-hidden="true"><use href="#lp-moon"/></svg>
          <svg class="lp-icon theme-sun" aria-hidden="true"><use href="#lp-sun"/></svg>
        </label>
        <a class="lp-signin" href="/login">Entrar <svg class="lp-icon" aria-hidden="true"><use href="#lp-arrow"/></svg></a>
        <details class="lp-menu-details">
          <summary class="lp-menu-button" aria-label="Abrir navegação"><svg class="lp-icon" aria-hidden="true"><use href="#lp-menu"/></svg></summary>
          <nav class="lp-menu-dropdown" aria-label="Navegação mobile">
            <a href="#recursos">Recursos</a>
            <a href="#plataforma">A plataforma</a>
            <a href="#beneficios">Como funciona</a>
            <a href="#seguranca">Segurança</a>
            <a href="#faq">Perguntas frequentes</a>
            <a href="/legal/">Central Legal</a>
            <a href="#contato">Contato</a>
            <a href="/login">Entrar no Sinorb</a>
          </nav>
        </details>
      </div>
    </div>
  </header>

  <main>
    <section id="inicio" class="lp-hero">
      <div class="lp-container lp-hero-grid">
        <div class="lp-hero-copy">
          <div class="lp-kicker"><span class="lp-kicker-dot" aria-hidden="true"></span> {{ config('brand.description') }}</div>
          <h1>Da entrega à <span>prestação de contas.</span></h1>
          <p class="lp-lead">Registre o que cada produtor entrega, acompanhe a distribuição para escolas e outros clientes e confira os valores antes de emitir recibos. Gerencie também as ordens de serviço e os pagamentos aos prestadores.</p>
          <div class="lp-hero-cta">
            <a href="#contato" class="lp-button lp-button-primary">Conversar sobre o Sinorb <svg class="lp-icon" aria-hidden="true"><use href="#lp-arrow"/></svg></a>
            <a href="#plataforma" class="lp-button lp-button-outline">Explorar a plataforma</a>
          </div>
          <div class="lp-hero-meta" aria-label="Pilares da plataforma">
            <span><svg class="lp-icon" aria-hidden="true"><use href="#lp-shield"/></svg> Isolamento por organização</span>
            <span><svg class="lp-icon" aria-hidden="true"><use href="#lp-check"/></svg> Conferência com rastreabilidade</span>
            <span><svg class="lp-icon" aria-hidden="true"><use href="#lp-lock"/></svg> Acesso por passkey ou Google</span>
          </div>
        </div>
        <div class="lp-product-stage" aria-label="Exemplo de fluxo de entregas no Sinorb">
          <div class="lp-stage-label">Exemplo de uso <span>/ Projeto PNAE</span></div>
          <div class="lp-app-shot">
            <aside class="lp-shot-side" aria-hidden="true">
              <span class="lp-shot-mark"><x-sinorb compact variant="campo" width="24" decorative /></span>
              <div class="lp-shot-side-line active"><svg class="lp-icon"><use href="#lp-box"/></svg><span>Entregas</span></div>
              <div class="lp-shot-side-line"><svg class="lp-icon"><use href="#lp-users"/></svg><span>Produtores</span></div>
              <div class="lp-shot-side-line"><svg class="lp-icon"><use href="#lp-file"/></svg><span>Recibos</span></div>
            </aside>
            <div class="lp-shot-main">
              <div class="lp-shot-toolbar">
                <span class="lp-shot-crumb">Projetos <b>/</b> PNAE</span>
                <span class="lp-shot-pill">Em andamento</span>
              </div>
              <div class="lp-shot-content">
                <div class="lp-shot-heading"><strong>Da produção à escola</strong><small>Exemplo de uma entrega de banana</small></div>
                <div class="lp-shot-list">
                  <div><span class="lp-shot-list-icon"><svg class="lp-icon"><use href="#lp-box"/></svg></span><span><b>Recebimento</b><small>20 kg recebidos do produtor</small></span><em class="complete">Registrado</em></div>
                  <div><span class="lp-shot-list-icon"><svg class="lp-icon"><use href="#lp-layers"/></svg></span><span><b>Distribuição</b><small>12 kg para a escola e 8 kg para a creche</small></span><em class="complete">Distribuído</em></div>
                  <div><span class="lp-shot-list-icon"><svg class="lp-icon"><use href="#lp-file"/></svg></span><span><b>Conferência</b><small>Quantidades e destinos prontos para revisão</small></span><em>A conferir</em></div>
                </div>
              </div>
            </div>
          </div>
          <p class="lp-stage-footnote">Ilustração do fluxo de entregas e distribuição</p>
        </div>
      </div>
    </section>

    <section id="recursos" class="lp-section lp-features">
      <div class="lp-container">
        <div class="lp-section-heading lp-heading-split">
          <div>
            <span class="lp-eyebrow">O que o Sinorb reúne</span>
            <h2>Uma gestão só.<br><em>Sem informações soltas.</em></h2>
          </div>
          <p>Um cadastro alimenta a próxima etapa. Cada movimentação mantém o contexto da organização, do projeto e das pessoas envolvidas.</p>
        </div>
        <div class="lp-feature-list">
          <article class="lp-feature-row"><span class="lp-feature-number">01</span><span class="lp-feature-icon"><svg class="lp-icon"><use href="#lp-users"/></svg></span><div><h3>Pessoas e organizações</h3><p>Associados, clientes, equipes, vínculos, acessos e responsabilidades em um lugar só.</p></div><span class="lp-feature-tag">CADASTROS</span></article>
          <article class="lp-feature-row"><span class="lp-feature-number">02</span><span class="lp-feature-icon"><svg class="lp-icon"><use href="#lp-box"/></svg></span><div><h3>Projetos e entregas</h3><p>Registros, quantidades, destinos e distribuições acompanhados de ponta a ponta.</p></div><span class="lp-feature-tag">OPERAÇÃO</span></article>
          <article class="lp-feature-row"><span class="lp-feature-number">03</span><span class="lp-feature-icon"><svg class="lp-icon"><use href="#lp-wallet"/></svg></span><div><h3>Financeiro conectado</h3><p>Recebimentos, pagamentos e saldos relacionados aos fatos que lhes deram origem.</p></div><span class="lp-feature-tag">FINANCEIRO</span></article>
          <article class="lp-feature-row"><span class="lp-feature-number">04</span><span class="lp-feature-icon"><svg class="lp-icon"><use href="#lp-file"/></svg></span><div><h3>Documentos e comprovantes</h3><p>Conferência e consulta de documentos dentro do processo ao qual pertencem.</p></div><span class="lp-feature-tag">ARQUIVOS</span></article>
          <article class="lp-feature-row"><span class="lp-feature-number">05</span><span class="lp-feature-icon"><svg class="lp-icon"><use href="#lp-chart"/></svg></span><div><h3>Relatórios para decidir</h3><p>Resultados, pendências e históricos construídos com os dados da operação.</p></div><span class="lp-feature-tag">ANÁLISE</span></article>
        </div>
      </div>
    </section>

    <section id="plataforma" class="lp-section lp-platform">
      <div class="lp-container lp-platform-inner">
        <div class="lp-platform-copy">
          <span class="lp-eyebrow">Ordens de serviço</span>
          <h2>Da agenda ao acerto com o prestador.</h2>
          <p>Uma associação pode agendar um serviço de trator, registrar as horas trabalhadas com fotos do horímetro e conferir os valores antes de concluir a ordem.</p>
          <a href="#contato" class="lp-text-link">Conversar sobre a implantação <svg class="lp-icon"><use href="#lp-arrow"/></svg></a>
        </div>
        <div class="lp-platform-window">
          <div class="lp-window-top">
            <div class="lp-window-dots" aria-hidden="true"><i></i><i></i><i></i></div>
            <small>Fluxo operacional</small>
          </div>
          <div class="lp-platform-window-body">
            <h3>Serviço de trator</h3>
            <div class="lp-window-rows">
              <div><span><i class="lp-window-dot" aria-hidden="true"></i> Agenda</span><strong>Data, local e prestador</strong></div>
              <div><span><i class="lp-window-dot" aria-hidden="true"></i> Execução</span><strong>Medições e fotos</strong></div>
              <div><span><i class="lp-window-dot" aria-hidden="true"></i> Conferência</span><strong>Cobrança e remuneração</strong></div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <section id="beneficios" class="lp-section lp-process">
      <div class="lp-container">
        <div class="lp-section-heading">
          <span class="lp-eyebrow">Um fluxo que faz sentido</span>
          <h2>Do primeiro registro<br>ao resultado compartilhado.</h2>
          <p>O processo continua, mas a informação não precisa ser recomeçada a cada etapa.</p>
        </div>
        <div class="lp-process-grid">
          <article><span>01 <svg class="lp-icon"><use href="#lp-arrow"/></svg></span><h3>Organize</h3><p>Cadastre pessoas, projetos, serviços e responsabilidades no contexto certo.</p></article>
          <article><span>02 <svg class="lp-icon"><use href="#lp-arrow"/></svg></span><h3>Execute</h3><p>Registre entregas, distribuições e movimentações enquanto acontecem.</p></article>
          <article><span>03 <svg class="lp-icon"><use href="#lp-arrow"/></svg></span><h3>Confira</h3><p>Revise pendências, vínculos, valores e comprovantes antes de concluir.</p></article>
          <article><span>04 <svg class="lp-icon"><use href="#lp-check"/></svg></span><h3>Acompanhe</h3><p>Consulte o histórico e gere relatórios com a origem dos dados preservada.</p></article>
        </div>
      </div>
    </section>

    <section id="seguranca" class="lp-section lp-assurance">
      <div class="lp-container lp-assurance-layout">
        <div>
          <span class="lp-eyebrow">Confiança no processo</span>
          <h2>Controle e simplicidade podem andar juntos.</h2>
          <p>Uma boa interface mantém o trabalho direto sem perder os cuidados necessários para operações responsáveis.</p>
          <a href="#contato" class="lp-button lp-button-gold">Conversar sobre o Sinorb <svg class="lp-icon"><use href="#lp-arrow"/></svg></a>
        </div>
        <div class="lp-assurance-list">
          <div><svg class="lp-icon"><use href="#lp-shield"/></svg><span><strong>Separação entre organizações</strong><small>Operações dentro do contexto e das permissões corretas.</small></span></div>
          <div><svg class="lp-icon"><use href="#lp-archive"/></svg><span><strong>Histórico e rastreabilidade</strong><small>Informações relacionadas à origem dos registros.</small></span></div>
          <div><svg class="lp-icon"><use href="#lp-check"/></svg><span><strong>Conferência antes de avançar</strong><small>Validações e etapas adequadas a cada fluxo.</small></span></div>
          <div><svg class="lp-icon"><use href="#lp-lock"/></svg><span><strong>Acesso por responsabilidade</strong><small>Cada perfil visualiza o que precisa para trabalhar.</small></span></div>
        </div>
      </div>
    </section>

    <section id="faq" class="lp-section lp-faq">
      <div class="lp-container lp-faq-grid">
        <div>
          <span class="lp-eyebrow">Perguntas frequentes</span>
          <h2>Antes de começar.</h2>
          <p>O essencial sobre como a plataforma funciona e para quem foi pensada.</p>
          <a class="lp-text-link" href="#contato">Ainda tem alguma dúvida? <svg class="lp-icon"><use href="#lp-arrow"/></svg></a>
        </div>
        <div class="lp-faq-list">
          <details><summary>O Sinorb é somente para associações rurais?<svg class="lp-icon"><use href="#lp-chevron"/></svg></summary><p>Não. A plataforma pode atender cooperativas, associações e organizações que precisam coordenar pessoas, projetos, operações, documentos e finanças. Os módulos dependem do contexto de cada implantação.</p></details>
          <details><summary>É possível usar pelo celular?<svg class="lp-icon"><use href="#lp-chevron"/></svg></summary><p>Sim. A interface é responsiva e prioriza ações e informações operacionais no celular, sem perder a organização de uma tela grande.</p></details>
          <details><summary>Como funcionam os módulos?<svg class="lp-icon"><use href="#lp-chevron"/></svg></summary><p>Os módulos compartilham o contexto das informações para evitar controles isolados e manter a relação entre cadastros, entregas, documentos e valores.</p></details>
          <details><summary>Uma organização pode ter diferentes perfis?<svg class="lp-icon"><use href="#lp-chevron"/></svg></summary><p>Sim. O acesso pode ser configurado por responsabilidades e permissões, respeitando a separação de dados por organização.</p></details>
          <details><summary>É possível adaptar a implantação?<svg class="lp-icon"><use href="#lp-chevron"/></svg></summary><p>O conjunto de módulos e fluxos deve ser avaliado conforme a operação. Solicite uma demonstração para conversar sobre as necessidades da sua organização.</p></details>
        </div>
      </div>
    </section>

    <section id="contato" class="lp-section lp-contact">
      <div class="lp-container">
        <div class="lp-contact-card">
          <div>
            <span class="lp-eyebrow">Demonstração e contato</span>
            <h2>Conheça o Sinorb na sua operação.</h2>
            <p>Conte como sua organização acompanha entregas, serviços ou pagamentos para conversar sobre a implantação.</p>
          </div>
          <div class="lp-contact-actions">
            <a class="lp-button lp-button-primary" href="mailto:{{ config('legal.contact_email') }}?subject=Conhecer%20o%20Sinorb">Conversar por e-mail <svg class="lp-icon" aria-hidden="true"><use href="#lp-arrow"/></svg></a>
            <div class="lp-contact-links">
              <a href="/login">Entrar no Sinorb</a>
              <a href="/legal/">Central Legal</a>
              <a href="/legal/privacidade.html">Privacidade</a>
            </div>
          </div>
        </div>
      </div>
    </section>
  </main>

  <footer class="lp-footer">
    <div class="lp-container lp-footer-top">
      <div>
        <a class="lp-logo" href="#top" aria-label="Sinorb, topo da página"><x-sinorb width="120" variant="noturno" /></a>
        <p>O trabalho de muita gente, com a informação no lugar certo.</p>
      </div>
      <div class="lp-footer-links">
        <div>
          <strong>Plataforma</strong>
          <a href="#recursos">Recursos</a>
          <a href="#plataforma">A plataforma</a>
          <a href="#seguranca">Segurança</a>
          <a href="#contato">Contato</a>
        </div>
        <div>
          <strong>Informações legais</strong>
          <a href="/legal/">Central Legal</a>
          <a href="/legal/privacidade.html">Privacidade</a>
          <a href="/legal/termos.html">Termos</a>
          <a href="/legal/cookies.html">Cookies</a>
          <a href="/legal/seguranca.html">Segurança da informação</a>
        </div>
      </div>
    </div>
    <div class="lp-container lp-footer-bottom">
      <span>© 2026 Sinorb — {{ config('brand.description') }}.</span>
      <div>
        <a href="/legal/direitos.html">Direitos LGPD</a>
        <a href="/legal/exclusao.html">Excluir conta/dados</a>
      </div>
    </div>
  </footer>
  </div>
</body>
</html>
