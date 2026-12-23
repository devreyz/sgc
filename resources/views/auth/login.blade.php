<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="#173c2e">
<meta name="description" content="Acesse o Sinorb com sua chave de acesso ou conta Google.">
<meta name="robots" content="noindex,nofollow">
<link rel="manifest" href="/manifest.json?v=campo">
<link rel="icon" href="/assets/favicon.ico?v=campo-light" sizes="any">
<link rel="apple-touch-icon" sizes="180x180" href="/assets/favicon-180.png?v=campo-mark">
<title>{{ isset($cardDetails) ? 'Carteira de associado' : 'Entrar' }} - {{ config('brand.name') }}</title>
@include('components.campo-public-theme')
<style>

:root {
  color-scheme:light;
  --canvas:#f4f6f1;--surface:#fffefb;--surface-soft:#f0f3ec;
  --text:#14261e;--muted:#53685e;--border:#dce5dd;
  --primary:#165b42;--primary-b:#0f3f2e;--primary-hover:#1b6c4f;--on-primary:#ffffff;
  --accent:#cfe866;--accent-hover:#c9e660;--accent-text:#173c2e;--focus:#157347;--ring:rgb(22 121 86 / .26);
  --soft-green:#f3f7f2;--soft-green-hover:#e8f2ec;--soft-border:#b8d8c6;
  --success:#157347;--success-soft:#e7f3ec;
  --danger:#a9362f;--danger-soft:#fef2f1;
}
html[data-theme="dark"]{
  color-scheme:dark;
  --canvas:#0f1514;--surface:#161f1e;--surface-soft:#1d2926;
  --text:#eef5f1;--muted:#9eb3aa;--border:#2a3a35;
  --primary:#1f7a57;--primary-b:#14563d;--primary-hover:#258d65;--on-primary:#ffffff;
  --accent:#cfe866;--accent-hover:#e5fa98;--accent-text:#173c2e;--focus:#65d49c;--ring:rgb(74 202 146 / .32);
  --soft-green:#1c2825;--soft-green-hover:#22312d;--soft-border:#3c5c50;
  --success:#8dd0a3;--success-soft:#1a2d27;
  --danger:#f4b7b2;--danger-soft:#2f1b19;
}
*,*::before,*::after{box-sizing:border-box}
html{min-width:320px;background:var(--canvas);-webkit-text-size-adjust:100%}
body{min-width:320px;min-height:100dvh;margin:0;background:radial-gradient(circle at 0% 0%,rgb(121 184 153 / .2),transparent 42%),radial-gradient(circle at 100% 100%,rgb(207 232 102 / .13),transparent 42%),var(--canvas);color:var(--text);font:400 15px/1.5 Inter,system-ui,-apple-system,"Segoe UI",Arial,sans-serif;-webkit-font-smoothing:antialiased}
html[data-theme="dark"] body{background:radial-gradient(circle at 0% 0%,rgb(42 110 81 / .18),transparent 42%),radial-gradient(circle at 100% 100%,rgb(20 86 61 / .2),transparent 42%),var(--canvas)}
button,a,summary{-webkit-tap-highlight-color:transparent}button{font:inherit;cursor:pointer}a{color:inherit;text-decoration:none}button:focus-visible,a:focus-visible,summary:focus-visible{outline:none!important;box-shadow:0 0 0 3px var(--ring)}[hidden]{display:none!important}
.icon{display:block;flex:none;width:19px;height:19px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linejoin:round;stroke-linecap:round}
.icon-sprite{position:absolute;width:0;height:0;overflow:hidden}
.login-page{display:flex;flex-direction:column;align-items:center;height:100vh;height:100dvh;overflow-y:auto;padding:16px;isolation:isolate}
.login-shell{flex:none;margin-block:auto;width:min(100%,452px);border:1px solid var(--border);border-radius:24px;background:var(--surface);box-shadow:0 24px 60px rgb(15 41 31 / .085),0 2px 8px rgb(15 41 31 / .03);overflow:hidden}
html[data-theme="dark"] .login-shell{box-shadow:0 26px 64px rgb(0 0 0 / .42)}
.login-accent{height:3px;background:linear-gradient(90deg,#173c2e 0%,#165b42 62%,#cfe866 100%)}
.login-content{padding:27px 30px 26px}
.login-brand{display:flex;align-items:center;gap:12px;margin-bottom:34px}
.brand-mark{display:grid;place-items:center;flex:none;width:50px;height:50px;border:1px solid transparent;border-radius:12px;background:var(--accent);overflow:hidden}
.brand-mark img{display:block;width:38px;height:38px;object-fit:contain}
html[data-theme="dark"] .brand-mark{background:#151a20;border-color:var(--border)}
.brand-mark .brand-dark,html[data-theme="dark"] .brand-mark .brand-light{display:none}
html[data-theme="dark"] .brand-mark .brand-dark{display:block}
.brand-copy{display:grid;align-content:center;min-width:0;gap:1px}
.brand-copy strong{display:block;font-size:23px;font-weight:850;letter-spacing:-.07em;line-height:1.1}
.brand-copy small{display:block;font-size:11px;font-weight:650;color:var(--muted)}
.brand-actions{display:flex;align-items:center;gap:6px;margin-left:auto}
.icon-button{display:grid;place-items:center;width:36px;height:36px;border:1px solid transparent;border-radius:10px;background:transparent;color:var(--muted)}
.icon-button:hover{background:var(--surface-soft);border-color:var(--border);color:var(--text)}
.heading{margin:0 0 6px;font-size:clamp(27px,5vw,33px);font-weight:830;line-height:1.15;letter-spacing:-.055em}
.lead{margin:0 0 26px;font-size:13px;color:var(--muted)}
.server-feedback{margin-bottom:17px}
.auth-options{display:grid;gap:8px}
.auth-option{position:relative;display:grid;grid-template-columns:36px minmax(0,1fr) 17px;align-items:center;gap:11px;width:100%;min-height:54px;padding:8px 12px;text-align:left;border:1px solid var(--border);border-radius:15px;background:var(--soft-green);color:var(--text);box-shadow:0 2px 8px rgb(15 41 31 / .035);transition:background .18s,border-color .18s,box-shadow .18s,transform .18s cubic-bezier(.22,1,.36,1)}
.auth-option:hover{background:var(--soft-green-hover);border-color:var(--soft-border);box-shadow:0 8px 20px rgb(15 41 31 / .08);transform:translateY(-1px)}
.auth-option{isolation:isolate;overflow:hidden}
.auth-option::before{position:absolute;z-index:-1;inset:0;pointer-events:none;content:"";background:radial-gradient(circle at 98% 145%,transparent 47px,currentColor 48px,transparent 49px 65px,currentColor 66px,transparent 67px 84px,currentColor 85px,transparent 86px);opacity:.06}
.auth-option.is-primary{background:linear-gradient(135deg,var(--primary) 0%,var(--primary-b) 100%);border-color:transparent;color:var(--on-primary);box-shadow:0 10px 24px rgb(15 63 46 / .2)}
.auth-option.is-primary:hover{background:linear-gradient(135deg,var(--primary-hover) 0%,var(--primary) 100%);border-color:transparent;box-shadow:0 14px 28px rgb(15 63 46 / .26)}
.auth-option:disabled,.auth-option.is-primary:disabled{opacity:.64;cursor:not-allowed;transform:none;box-shadow:none}
.auth-option-icon{display:grid;place-items:center;width:36px;height:36px;border-radius:11px;background:var(--surface);border:1px solid var(--border);color:var(--primary)}
.auth-option.is-primary .auth-option-icon{border:0;background:rgb(255 255 255 / .15);color:#ffffff}
html[data-theme="dark"] .auth-option-icon{background:var(--surface-soft);color:#65d49c}
html[data-theme="dark"] .auth-option.is-primary .auth-option-icon{background:rgb(255 255 255 / .15);color:#ffffff}
.auth-option-icon svg{display:block;width:18px;height:18px}
.auth-option-icon.is-yahoo{background:#f1e8ff;border-color:#e2d0ff}
.auth-option-copy{display:block;min-width:0}.auth-option-copy strong{display:block;font-size:14px;line-height:1.32;font-weight:700;letter-spacing:-.01em}
.auth-option-end{width:17px;height:17px;color:var(--muted)}.auth-option.is-primary .auth-option-end{color:rgb(255 255 255 / .88)}.auth-option-end .icon{width:17px;height:17px}
.auth-option.is-authenticating{box-shadow:0 0 0 3px var(--ring)}
.login-status{display:none;margin-top:16px}.login-status.show{display:flex}
.feedback{display:flex;gap:11px;align-items:flex-start;border:1px solid var(--border);border-radius:12px;padding:12px;background:var(--surface-soft)}
.feedback.is-error{background:var(--danger-soft);border-color:color-mix(in srgb,var(--danger) 26%,var(--border))}
.feedback.is-success{background:var(--success-soft);border-color:color-mix(in srgb,var(--success) 26%,var(--border))}
.feedback-icon{display:grid;place-items:center;flex:none;width:29px;height:29px;border-radius:8px;background:var(--surface);color:var(--muted)}.is-error .feedback-icon{color:var(--danger)}.is-success .feedback-icon{color:var(--success)}.feedback-icon .icon{width:17px;height:17px}
.feedback-copy{display:block;min-width:0;flex:1}.feedback-copy strong{display:block;font-size:12px;font-weight:770}.feedback-copy span,.feedback-copy p,.feedback-copy li{display:block;margin:4px 0 0;color:var(--muted);font-size:12px;line-height:1.45}.feedback-copy ul{margin:6px 0 0;padding-left:16px}.feedback-copy li{display:list-item}
.login-status:not(.show){display:none}
.login-status.is-progress{align-items:center;border:0;border-inline-start:2px solid var(--focus);border-radius:0;background:transparent;padding:.25rem .65rem}
.login-status.is-progress .feedback-icon{width:20px;height:20px;background:transparent}
.passkey-help{margin-top:21px}.passkey-help summary{display:flex;align-items:center;gap:7px;list-style:none;width:max-content;max-width:100%;font-size:12px;font-weight:660;color:var(--muted);cursor:pointer}.passkey-help summary::-webkit-details-marker{display:none}.passkey-help summary .icon{width:16px;height:16px}.passkey-help summary .chev{transition:transform .15s}.passkey-help[open] .chev{transform:rotate(180deg)}.help-copy{padding:9px 2px 0 23px;color:var(--muted);font-size:12px;line-height:1.55}.help-copy p{margin:0}
.login-footer{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:27px;padding-top:19px;border-top:1px solid var(--border)}
.footer-actions{display:flex;align-items:center;flex-wrap:wrap;gap:12px}.footer-link,.pwa-install-button{border:0;background:transparent;padding:0;color:var(--muted);font-size:12px;font-weight:680}.footer-link:hover,.pwa-install-button:hover{color:var(--text)}
.safe-label{display:inline-flex;align-items:center;gap:5px;color:var(--muted);font-size:11px;white-space:nowrap}.safe-label .icon{color:var(--success);width:15px;height:15px}
.legal-links{display:flex;gap:16px;flex-wrap:wrap;margin-top:18px}.legal-links a{color:var(--muted);font-size:11px}.legal-links a:hover{color:var(--text);text-decoration:underline}
.auth-success-layer{position:fixed;inset:0;z-index:4000;display:none;place-items:center;background:var(--canvas);padding:20px}.auth-success-layer.show{display:grid}
.auth-success-card{display:grid;gap:9px;justify-items:center;max-width:310px;text-align:center}.success-icon{display:grid;place-items:center;width:60px;height:60px;border-radius:18px;background:var(--primary);color:var(--on-primary)}.success-icon .icon{width:32px;height:32px}.auth-success-card strong{font-size:20px;letter-spacing:-.03em}.auth-success-card>span:last-child{font-size:13px;color:var(--muted)}
@media (max-width:520px){
  .login-page{align-items:center;padding:max(14px,env(safe-area-inset-top)) 14px max(14px,env(safe-area-inset-bottom))}
  .login-shell{border-radius:18px;box-shadow:0 12px 38px rgba(20,46,30,.065)}
  .login-content{padding:23px 21px 22px}
  .login-brand{margin-bottom:27px}.brand-mark{width:49px;height:49px}.heading{font-size:30px}.lead{margin-bottom:22px}
}
@media (max-width:360px){.login-content{padding:21px 15px}.auth-option-copy strong{font-size:13px}}
@media(max-height:650px){.login-content{padding-top:18px;padding-bottom:18px}.login-brand{margin-bottom:21px}.lead{margin-bottom:18px}.login-footer{margin-top:18px}}
@media(prefers-reduced-motion:reduce){*,*::before,*::after{animation:none!important;transition:none!important;scroll-behavior:auto!important}}

@if(isset($cardDetails))
body.member-card-details{overflow:hidden;overscroll-behavior:none}
.member-card-details .login-page{overflow:hidden;padding:0;justify-content:center}
.member-card-details .login-shell{display:flex;flex-direction:column;max-height:100%;margin:0}
.member-card-details .login-accent{flex:none;background:#173c2e}
.member-card-details .login-content{padding:clamp(12px,3dvh,24px);display:grid;gap:clamp(8px,2dvh,16px)}
.member-card-details .login-brand{margin:0}
.member-card-details .brand-mark{width:42px;height:42px}
.member-card-details .brand-mark img{width:32px;height:32px}
.member-card-details .brand-copy strong{font-size:20px}
.member-card-details .heading{font-size:clamp(20px,5vw,27px);margin:0}
.member-card-details .card-summary{--card-panel:#173c2e;--card-panel-text:#eff5ed;--card-panel-muted:#c6d9c9;min-width:0;background:repeating-radial-gradient(circle at 100% 100%,transparent 0 27px,#ffffff15 27px 28px,transparent 28px 41px) var(--card-panel);color:var(--card-panel-text);border-radius:14px;padding:14px}
html[data-theme="dark"] .member-card-details .card-summary{--card-panel:#14251e}
.member-card-details .card-summary p{margin:4px 0 0;color:var(--card-panel-muted);font-size:13px;line-height:1.25;overflow-wrap:anywhere;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden}
.member-card-details .card-summary dl{display:grid;grid-template-columns:minmax(0,1.5fr) minmax(0,1fr);gap:8px;margin:9px 0 0}
.member-card-details .card-summary dt{color:var(--card-panel-muted);font-size:11px}
.member-card-details .card-summary dd{margin:0;font-size:13px;font-weight:750;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.member-card-details .card-monthly{display:flex;align-items:center;gap:7px;margin-top:8px;font-size:12px;color:var(--card-panel-muted)}
.member-card-details .card-monthly strong{display:grid;place-items:center;min-width:22px;padding:2px 6px;border-radius:999px;background:var(--accent);color:var(--accent-text);font-variant-numeric:tabular-nums}
.member-card-details .login-status.show,.member-card-details .server-feedback{position:fixed;z-index:2;inset-inline:12px;bottom:max(10px,env(safe-area-inset-bottom));width:min(calc(100% - 24px),420px);margin:0 auto;background:var(--surface)}
@media(max-width:520px){
  .member-card-details .login-shell{width:100%;height:100%;border:none;border-radius:0}
  .member-card-details .login-content{height:100%;grid-template-rows:auto auto auto;align-content:center;padding-block:max(10px,env(safe-area-inset-top)) max(10px,env(safe-area-inset-bottom))}
}
@media(max-height:460px){
  .member-card-details .login-content{gap:7px}
  .member-card-details .card-summary{padding:8px 10px}
  .member-card-details .brand-mark{width:34px;height:34px}
  .member-card-details .auth-options{grid-template-columns:repeat(2,minmax(0,1fr))}
  .member-card-details .auth-option{grid-template-columns:27px minmax(0,1fr);padding:5px;min-height:44px}
  .member-card-details .auth-option-end{display:none}
  .member-card-details .auth-option-copy strong{font-size:12px}
}
@media(max-height:360px){
  .member-card-details .login-content{gap:5px;padding-block:max(6px,env(safe-area-inset-top)) max(6px,env(safe-area-inset-bottom))}
  .member-card-details .card-summary p{-webkit-line-clamp:1}
  .member-card-details .card-monthly{margin-top:5px}
}
@media(max-height:460px) and (min-width:521px), (max-height:360px) and (min-width:430px){
  .member-card-details .login-shell{width:min(100% - 24px,640px)}
  .member-card-details .login-content{grid-template-columns:minmax(0,1fr) minmax(0,1fr);align-items:center}
  .member-card-details .login-brand{grid-column:1/-1}
}
@media(min-width:760px) and (min-height:461px){
  .member-card-details .login-shell{width:min(100% - 32px,780px)}
  .member-card-details .login-content{grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:20px}
  .member-card-details .login-brand{grid-column:1/-1}
  .member-card-details .card-summary{display:flex;flex-direction:column;justify-content:center;padding:20px}
}
@endif
</style>
    @include('partials.campo-lume')
</head>
@php
    $confirmingSession = isset($cardDetails) && auth('web')->check();
    $googleLoginUrl = route('auth.google', $confirmingSession ? ['intent' => 'reauth'] : []);
    $nativeGoogleChallengeUrl = route($confirmingSession ? 'identity.google.native.challenge' : 'auth.google.native.challenge');
    $nativeGoogleLoginUrl = route($confirmingSession ? 'identity.google.native.verify' : 'auth.google.native');
    $passkeyOptionsUrl = route($confirmingSession ? 'security.reauth.passkey.options' : 'auth.passkey.options');
    $passkeyVerifyUrl = route($confirmingSession ? 'security.reauth.passkey.store' : 'auth.passkey.verify');
@endphp
<body @class(['member-card-details' => isset($cardDetails)])>
<svg class="icon-sprite" aria-hidden="true" xmlns="http://www.w3.org/2000/svg">
<symbol id="i-arrow" viewBox="0 0 24 24"><path d="M5 12h14m-6-6 6 6-6 6"/></symbol>
<symbol id="i-back" viewBox="0 0 24 24"><path d="m15 18-6-6 6-6M9 12h12"/></symbol>
<symbol id="i-shield" viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/></symbol>
<symbol id="i-fingerprint" viewBox="0 0 24 24"><path d="M12 11a2 2 0 0 0-2 2v2m4-2v3M7 13a5 5 0 0 1 10 0v3M5 16v-3a7 7 0 0 1 14 0v3M9 19c.5 1.5 1.5 2.5 3 3m5-4c-.3 1.5-1 2.7-2 3.7M4 9a9 9 0 0 1 16 0M7 20l-1-2"/></symbol>
<symbol id="i-info" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 10v6m0-9h.01"/></symbol>
<symbol id="i-chevron" viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></symbol>
<symbol id="i-check-circle" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/></symbol>
<symbol id="i-alert" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v6m0 4h.01"/></symbol>
<symbol id="i-lock" viewBox="0 0 24 24"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></symbol>
</svg>
<main class="login-page">
  <section class="login-shell" aria-labelledby="login-title">
    <div class="login-accent" aria-hidden="true"></div>
    <div class="login-content">
      <header class="login-brand">
        <span class="brand-copy"><strong><x-sinorb class="brand-light" width="100" /><x-sinorb class="brand-dark" variant="noturno" width="100" /></strong><small>{{ config('brand.description') }}</small></span>
        <span class="brand-actions">
          <a class="icon-button" href="{{ url('/') }}" title="Voltar ao início" aria-label="Voltar ao início"><svg class="icon" aria-hidden="true"><use href="#i-back"/></svg></a>
        </span>
      </header>
      @if(isset($cardDetails))
        <section class="card-summary" aria-labelledby="login-title">
          <h1 class="heading" id="login-title">{{ $cardDetails['validCard'] ? 'Carteirinha válida' : 'Carteirinha não validada' }}</h1>
          @if($cardDetails['validCard'])
            <p>{{ $cardDetails['organizationName'] }}</p>
            <dl>
              <div><dt>Associado</dt><dd>{{ $cardDetails['memberDisplayName'] }}</dd></div>
              <div><dt>Matrícula</dt><dd>{{ $cardDetails['memberCode'] }}</dd></div>
            </dl>
            @if($cardDetails['pendingMonthly'] !== null)
              <div class="card-monthly"><strong>{{ $cardDetails['pendingMonthly'] }}</strong> Mensalidades pendentes</div>
            @endif
          @else
            <p>Consulte a organização emissora.</p>
          @endif
        </section>
      @else
        <h1 class="heading" id="login-title">Entrar no Sinorb</h1>
        <p class="lead">Escolha uma forma de acesso.</p>
      @endif
      @if(session('status') || session('error') || $errors->any())
      <div class="server-feedback" role="region" aria-label="Retorno do acesso">
        @if(session('status'))
        <div class="feedback is-success" role="status"><span class="feedback-icon"><svg class="icon" aria-hidden="true"><use href="#i-check-circle"/></svg></span><span class="feedback-copy"><strong>Solicitação concluída</strong><span>{{ session('status') }}</span></span></div>
        @endif
        @if(session('error') || $errors->any())
        <div class="feedback is-error" role="alert"><span class="feedback-icon"><svg class="icon" aria-hidden="true"><use href="#i-alert"/></svg></span><div class="feedback-copy"><strong>Não foi possível entrar</strong>
          @if(session('error'))<p>{{ session('error') }}</p>@endif
          @if($errors->any())<ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
        </div></div>
        @endif
      </div>
      @endif
      @if(! empty($mcpAuthorizePending))
      <div class="server-feedback" role="status">
        <div class="feedback"><span class="feedback-icon"><svg class="icon" aria-hidden="true"><use href="#i-shield"/></svg></span><span class="feedback-copy"><strong>Conectando ao SGC</strong><span>Entre com Google, Yahoo ou Passkey para seguir para a tela de permissão do agente.</span></span></div>
      </div>
      @endif
      <div class="auth-options" role="group" aria-label="Formas de acesso">
        @empty($mcpAuthorizePending)
        <a class="auth-option" href="{{ isset($cardDetails) && $cardDetails['validCard'] ? route('member-card.scan', ['identifier' => $cardDetails['identifier'], 'start' => 1]) : route('member-card.access') }}">
          <span class="auth-option-icon"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="3"/><rect x="5" y="8" width="5" height="7" rx="1"/><path d="M13 9h6m-6 4h6"/></svg></span>
          <span class="auth-option-copy"><strong>Entrar com carteirinha</strong></span>
          <span class="auth-option-end"><svg class="icon" aria-hidden="true"><use href="#i-arrow"/></svg></span>
        </a>
        @endempty
        <button type="button" class="auth-option is-primary" id="passkey-login">
          <span class="auth-option-icon"><svg class="icon" aria-hidden="true"><use href="#i-fingerprint"/></svg></span>
          <span class="auth-option-copy"><strong>Passkey · Biometria ou PIN</strong></span>
          <span class="auth-option-end"><svg class="icon" aria-hidden="true"><use href="#i-arrow"/></svg></span>
        </button>
        <a class="auth-option" id="google-login" href="{{ $googleLoginUrl }}">
          <span class="auth-option-icon">@include('auth._provider-icon', ['provider' => 'google'])</span>
          <span class="auth-option-copy"><strong>Continuar com Google</strong></span>
          <span class="auth-option-end"><svg class="icon" aria-hidden="true"><use href="#i-arrow"/></svg></span>
        </a>
        @if (filled(config('services.yahoo.client_id')) && filled(config('services.yahoo.client_secret')) && filled(config('services.yahoo.redirect')))
          <a class="auth-option" id="yahoo-login" href="{{ route($confirmingSession ? 'identity.yahoo' : 'auth.yahoo.redirect') }}">
            <span class="auth-option-icon is-yahoo" aria-hidden="true">
              @include('auth._provider-icon', ['provider' => 'yahoo'])
            </span>
            <span class="auth-option-copy"><strong>Entrar com Yahoo</strong></span>
            <span class="auth-option-end"><svg class="icon" aria-hidden="true"><use href="#i-arrow"/></svg></span>
          </a>
        @endif
      </div>
      <div class="feedback login-status is-progress" id="login-status" role="status" aria-live="polite" aria-atomic="true">
        <span class="feedback-icon"><svg class="icon" aria-hidden="true"><use href="#i-fingerprint" id="login-status-icon"/></svg></span>
        <span class="feedback-copy"><strong id="login-status-title">Confirme no seu aparelho</strong><span id="login-status-text">Aguardando sua confirmação...</span></span>
      </div>
      @unless(isset($cardDetails))
      <details class="passkey-help">
        <summary><svg class="icon" aria-hidden="true"><use href="#i-info"/></svg>Como funciona a biometria?<svg class="icon chev" aria-hidden="true"><use href="#i-chevron"/></svg></summary>
        <div class="help-copy"><p>Confirme com sua digital, rosto ou PIN. Seus dados biométricos não são enviados ao Sinorb.</p></div>
      </details>
      <footer class="login-footer">
        <span class="footer-actions">
          <a class="footer-link" href="{{ url('/') }}">Voltar ao início</a>
          <button type="button" class="pwa-install-button" data-pwa-install hidden>Instalar app</button>
        </span>
        <span class="safe-label"><svg class="icon" aria-hidden="true"><use href="#i-lock"/></svg>Acesso seguro</span>
      </footer>
      <nav class="legal-links" aria-label="Documentos legais">
        <a href="{{ url('/legal/privacidade.html') }}">Privacidade</a>
        <a href="{{ url('/legal/termos.html') }}">Termos de uso</a>
      </nav>
      @endunless
    </div>
  </section>
</main>
<div class="auth-success-layer" id="auth-success-layer" aria-hidden="true"><div class="auth-success-card"><span class="success-icon"><svg class="icon" aria-hidden="true"><use href="#i-check-circle"/></svg></span><strong>Acesso confirmado</strong><span>Abrindo sua organização...</span></div></div>
<script>

        @unless(isset($cardDetails))
        window.addEventListener(
            'pageshow',
            async function () {
                try {
                    const response = await fetch(
                        @json(route('auth.state', request()->boolean('account') ? ['account' => 1] : [])),
                        {
                            credentials: 'same-origin',
                            cache: 'no-store',
                            headers: {
                                Accept: 'application/json'
                            }
                        }
                    );
                    const state = await response.json();
                    if (state.authenticated && state.redirect) {
                        window.location.replace(state.redirect);
                    }
                } catch (_) {
                    /* O estado remoto não impede o login manual. */
                }
            }
        );
        @else
        window.addEventListener('pageshow', event => { if (event.persisted) window.location.reload(); });
        @endunless
        // Implementação web local: substitui a dependência de resources/js/app.js.
        // O fluxo nativo Android/Capacitor abaixo permanece como no projeto original.
        if (!window.SgcPasskeys) {
            const encodeBase64Url = (value) => {
                if (!value) return null;
                const bytes = new Uint8Array(value);
                let binary = '';
                for (let index = 0; index < bytes.length; index += 1) binary += String.fromCharCode(bytes[index]);
                return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/g, '');
            };
            const decodeBase64Url = (value) => {
                const base64 = String(value).replace(/-/g, '+').replace(/_/g, '/');
                const binary = atob(base64.padEnd(Math.ceil(base64.length / 4) * 4, '='));
                return Uint8Array.from(binary, (character) => character.charCodeAt(0));
            };
            window.SgcPasskeys = {
                isSupported: () => Boolean(window.isSecureContext && navigator.credentials?.get && window.PublicKeyCredential),
                async verify({ routes }) {
                    const optionsResponse = await fetch(routes.options, {
                        credentials: 'same-origin', cache: 'no-store',
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    const serializedOptions = readPasskeyOptions(await jsonResponse(optionsResponse));
                    const publicKey = window.PublicKeyCredential.parseRequestOptionsFromJSON
                        ? window.PublicKeyCredential.parseRequestOptionsFromJSON(serializedOptions)
                        : {
                            ...serializedOptions,
                            challenge: decodeBase64Url(serializedOptions.challenge),
                            allowCredentials: (serializedOptions.allowCredentials || []).map((item) => ({
                                ...item, id: decodeBase64Url(item.id)
                            }))
                        };
                    const credential = await navigator.credentials.get({ publicKey });
                    if (!credential) {
                        const error = new Error('Nenhuma chave de acesso foi selecionada.');
                        error.code = 'NO_PASSKEY';
                        throw error;
                    }
                    const payload = typeof credential.toJSON === 'function' ? credential.toJSON() : {
                        id: credential.id,
                        rawId: encodeBase64Url(credential.rawId),
                        type: credential.type,
                        authenticatorAttachment: credential.authenticatorAttachment ?? null,
                        response: {
                            clientDataJSON: encodeBase64Url(credential.response.clientDataJSON),
                            authenticatorData: encodeBase64Url(credential.response.authenticatorData),
                            signature: encodeBase64Url(credential.response.signature),
                            userHandle: encodeBase64Url(credential.response.userHandle)
                        },
                        clientExtensionResults: credential.getClientExtensionResults?.() || {}
                    };
                    const verifyResponse = await fetch(routes.submit, {
                        method: 'POST', credentials: 'same-origin', cache: 'no-store',
                        headers: {
                            Accept: 'application/json', 'Content-Type': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
                        },
                        body: JSON.stringify({ credential: payload })
                    });
                    return jsonResponse(verifyResponse);
                }
            };
        }
        const PASSKEY_OPTIONS_URL = @json($passkeyOptionsUrl);
        const PASSKEY_VERIFY_URL = @json($passkeyVerifyUrl);
        const NATIVE_GOOGLE_CHALLENGE_URL = @json($nativeGoogleChallengeUrl);
        const NATIVE_GOOGLE_LOGIN_URL = @json($nativeGoogleLoginUrl);
        const passkeyButton = document.getElementById('passkey-login');
        const googleButton = document.getElementById('google-login');
        const statusBox = document.getElementById('login-status');
        const statusTitle = document.getElementById('login-status-title');
        const statusText = document.getElementById('login-status-text');
        const statusIcon = document.getElementById('login-status-icon');
        const successLayer = document.getElementById('auth-success-layer');
        let statusTimer = null;
        let passkeysInitialized = false;
        let googleLoginPending = false;
        let passkeyLoginPending = false;
        function setStatus({
            title,
            message,
            type = 'progress',
            visible = true,
            dismissAfter = null
        }) {
            window.clearTimeout(statusTimer);
            statusTitle.textContent = title;
            statusText.textContent = message;
            statusBox.classList.remove(
                'is-progress',
                'is-success',
                'is-error'
            );
            statusBox.classList.add(`is-${type}`);
            statusBox.classList.toggle('show', visible);
            statusBox.setAttribute(
                'role',
                type === 'error' ? 'alert' : 'status'
            );
            statusBox.setAttribute(
                'aria-live',
                type === 'error' ? 'assertive' : 'polite'
            );
            statusIcon.setAttribute('href', type === 'success' ? '#i-check-circle' : type === 'error' ? '#i-alert' : '#i-fingerprint');
            if (visible && dismissAfter) {
                statusTimer = window.setTimeout(
                    function () {
                        statusBox.classList.remove('show');
                    },
                    dismissAfter
                );
            }
        }
        function showSuccessAndRedirect(url) {
            successLayer.classList.add('show');
            successLayer.setAttribute('aria-hidden', 'false');
            window.setTimeout(
                function () {
                    window.location.href = url;
                },
                520
            );
        }
        function isNativeAndroid() {
            return Boolean(
                window.Capacitor?.isNativePlatform?.()
                && window.Capacitor?.getPlatform?.() === 'android'
            );
        }
        async function jsonResponse(response) {
            if (response.redirected || response.status === 401 || response.status === 419) {
                const error = new Error('Sua sessão mudou. Atualize a página e tente novamente.');
                error.code = 'AUTH_SESSION_CHANGED';
                throw error;
            }
            const data = await response.json().catch(() => ({}));
            if (!response.ok) {
                const error = new Error(
                    data.message || 'Não foi possível concluir a autenticação.'
                );
                error.code = data.code || null;
                throw error;
            }
            return data;
        }
        function readPasskeyOptions(data) {
            const options = data.options?.publicKey || data.options?.public_key || data.options || data.publicKey;
            if (typeof options?.challenge !== 'string' || !options.challenge) {
                const error = new Error('Não foi possível iniciar a passkey. Tente novamente ou use outra forma de acesso.');
                error.code = 'INVALID_PASSKEY_OPTIONS';
                throw error;
            }
            return options;
        }
        function csrfToken() {
            return document
                .querySelector('meta[name="csrf-token"]')
                ?.getAttribute('content') || '';
        }
        async function loginWithNativePasskey() {
            const nativeAuth = window.Capacitor?.Plugins?.NativeAuth;
            if (!nativeAuth?.passkeySignIn) {
                const error = new Error('Atualize o aplicativo e tente novamente.');
                error.code = 'NATIVE_PASSKEY_UNAVAILABLE';
                throw error;
            }
            const optionResponse = await fetch(PASSKEY_OPTIONS_URL, {
                credentials: 'same-origin',
                cache: 'no-store',
                globalLoader: false,
                headers: {
                    Accept: 'application/json',
                    'X-SGC-Platform': 'android'
                }
            }).then(jsonResponse);
            const passkeyRequestJson = JSON.stringify(readPasskeyOptions(optionResponse));
            let nativeCredential;
            try {
                nativeCredential = await nativeAuth.passkeySignIn({
                    requestJson: passkeyRequestJson,
                    force: true
                });
            } catch (nativeError) {
                const errCode = nativeError?.code || nativeError?.data?.code || '';
                if (errCode !== 'SIGN_IN_IN_PROGRESS' || typeof nativeAuth.cancelPending !== 'function') {
                    throw nativeError;
                }
                await Promise.resolve(nativeAuth.cancelPending()).catch(() => {});
                await new Promise(resolve => setTimeout(resolve, 200));
                nativeCredential = await nativeAuth.passkeySignIn({
                    requestJson: passkeyRequestJson,
                    force: true
                });
            }
            let credential;
            try {
                credential = JSON.parse(nativeCredential.credentialJson);
            } catch (_) {
                const error = new Error('O dispositivo retornou uma credencial inválida.');
                error.code = 'INVALID_PASSKEY_RESPONSE';
                throw error;
            }
            return fetch(PASSKEY_VERIFY_URL, {
                method: 'POST',
                globalLoader: false,
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken(),
                    'X-SGC-Platform': 'android'
                },
                body: JSON.stringify({ credential })
            }).then(jsonResponse);
        }
        async function loginWithNativeGoogle(event) {
            if (!isNativeAndroid()) {
                return;
            }
            event.preventDefault();
            if (googleLoginPending || passkeyLoginPending) {
                return;
            }
            const nativeAuth = window.Capacitor?.Plugins?.NativeAuth;
            if (!nativeAuth?.googleSignIn) {
                setStatus({
                    title: 'Login indisponível',
                    message: 'Atualize o aplicativo e tente novamente.',
                    type: 'error',
                    dismissAfter: 5000
                });
                return;
            }
            googleLoginPending = true;
            googleButton.setAttribute('aria-disabled', 'true');
            googleButton.setAttribute('aria-busy', 'true');
            googleButton.classList.add('is-authenticating');
            setStatus({
                title: 'Entrando com Google',
                message: 'Escolha sua conta para continuar.'
            });
            let authenticationStage = 'challenge';
            try {
                const challenge = await fetch(
                    NATIVE_GOOGLE_CHALLENGE_URL,
                    {
                        credentials: 'same-origin',
                        cache: 'no-store',
                        globalLoader: false,
                        headers: { Accept: 'application/json' }
                    }
                ).then(jsonResponse);
                authenticationStage = 'native_google';
                let credential;
                try {
                    credential = await nativeAuth.googleSignIn({
                        nonce: challenge.nonce,
                        force: true
                    });
                } catch (nativeError) {
                    const errCode = nativeError?.code || nativeError?.data?.code || '';
                    if (errCode !== 'SIGN_IN_IN_PROGRESS') {
                        throw nativeError;
                    }
                    let cleared = false;
                    if (typeof nativeAuth.cancelPending === 'function') {
                        try { await nativeAuth.cancelPending(); cleared = true; } catch (_) {}
                    }
                    if (!cleared) {
                        window.location.assign(googleButton.href);
                        return;
                    }
                    await new Promise(resolve => setTimeout(resolve, 200));
                    try {
                        credential = await nativeAuth.googleSignIn({
                            nonce: challenge.nonce,
                            force: true
                        });
                    } catch (retryError) {
                        if ((retryError?.code || retryError?.data?.code || '') === 'SIGN_IN_IN_PROGRESS') {
                            window.location.assign(googleButton.href);
                            return;
                        }
                        throw retryError;
                    }
                }
                authenticationStage = 'server_validation';
                const result = await fetch(NATIVE_GOOGLE_LOGIN_URL, {
                    method: 'POST',
                    globalLoader: false,
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrfToken()
                    },
                    body: JSON.stringify({ id_token: credential.idToken })
                }).then(jsonResponse);
                setStatus({
                    title: 'Identidade confirmada',
                    message: 'Acesso autorizado. Abrindo o Sinorb...',
                    type: 'success'
                });
                showSuccessAndRedirect(result.redirect || '/');
            } catch (error) {
                window.resetGlobalLoading?.();
                const errorCode = error?.code || error?.data?.code || 'GOOGLE_LOGIN_FAILED';
                const cancelled = errorCode === 'SIGN_IN_CANCELLED';
                if (!cancelled) {
                    window.SgcDiagnostics?.report({
                        category: 'authentication',
                        code: errorCode,
                        stage: authenticationStage,
                        message: error?.message || 'Falha no login Google'
                    });
                }
                setStatus({
                    title: cancelled ? 'Login cancelado' : 'Não foi possível entrar',
                    message: cancelled
                        ? 'Tente novamente quando quiser.'
                        : (error?.message || 'Verifique sua conexão e tente novamente.'),
                    type: 'error',
                    dismissAfter: cancelled ? 5000 : null
                });
            } finally {
                window.resetGlobalLoading?.();
                googleLoginPending = false;
                googleButton.removeAttribute('aria-disabled');
                googleButton.removeAttribute('aria-busy');
                googleButton.classList.remove('is-authenticating');
            }
        }
        googleButton?.addEventListener('click', loginWithNativeGoogle);
        function resetTransientLoginState() {
            if (googleLoginPending || passkeyLoginPending) {
                return;
            }
            window.resetGlobalLoading?.();
            successLayer.classList.remove('show');
            successLayer.setAttribute('aria-hidden', 'true');
            googleButton?.removeAttribute('aria-disabled');
            googleButton?.removeAttribute('aria-busy');
            googleButton?.classList.remove('is-authenticating');
            statusBox.classList.remove('show');
        }
        window.addEventListener('pageshow', resetTransientLoginState);
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'visible') {
                resetTransientLoginState();
            }
        });
        async function loginWithPasskey() {
            if (passkeyLoginPending || googleLoginPending) return;
            passkeyLoginPending = true;
            passkeyButton.disabled = true;
            passkeyButton.setAttribute('aria-busy', 'true');
            passkeyButton.classList.add('is-authenticating');
            setStatus({
                title: 'Confirme no seu aparelho',
                message: 'Use sua digital, rosto ou PIN para continuar.'
            });
            try {
                const result = isNativeAndroid()
                    ? await loginWithNativePasskey()
                    : await window.SgcPasskeys.verify({
                        routes: {
                            options: PASSKEY_OPTIONS_URL,
                            submit: PASSKEY_VERIFY_URL
                        }
                    });
                if (!result.redirect) throw new Error('Não foi possível confirmar o acesso. Tente novamente.');
                setStatus({
                    title: 'Identidade confirmada',
                    message: 'Acesso autorizado. Abrindo o Sinorb...',
                    type: 'success'
                });
                showSuccessAndRedirect(result.redirect);
            } catch (error) {
                window.resetGlobalLoading?.();
                const errorCode = error?.code || error?.data?.code || 'PASSKEY_LOGIN_FAILED';
                const nativeErrorType = error?.data?.nativeErrorType
                    || error?.nativeErrorType
                    || null;
                const diagnosticCode = nativeErrorType
                    ? `${errorCode}:${nativeErrorType}`.slice(0, 100)
                    : errorCode;
                const cancelled = error.name === 'UserCancelledError'
                    || errorCode === 'SIGN_IN_CANCELLED';
                const offline = navigator.onLine === false;
                const friendlyMessage = offline
                    ? 'Sem conexão com a internet. Conecte-se e tente novamente.'
                    : errorCode === 'NO_PASSKEY'
                        ? 'Nenhuma chave de acesso está disponível para o Sinorb neste dispositivo.'
                        : errorCode === 'CREDENTIAL_MANAGER_UNAVAILABLE'
                            ? 'O gerenciador de credenciais não está disponível neste aparelho.'
                            : (error.message || 'Tente novamente ou use o Google.');
                if (!cancelled) {
                    window.SgcDiagnostics?.report({
                        category: 'authentication',
                        code: diagnosticCode,
                        stage: isNativeAndroid() ? 'native_passkey' : 'web_passkey',
                        message: error?.message || 'Falha no login por chave de acesso'
                    });
                }
                setStatus({
                    title: cancelled
                        ? 'Acesso cancelado'
                        : 'Não foi possível entrar',
                    message: cancelled
                        ? 'Tente novamente quando quiser.'
                        : friendlyMessage,
                    type: 'error',
                    dismissAfter: 5000
                });
            } finally {
                window.resetGlobalLoading?.();
                passkeyLoginPending = false;
                passkeyButton.disabled = false;
                passkeyButton.removeAttribute('aria-busy');
                passkeyButton.classList.remove('is-authenticating');
            }
        }
        function initializePasskeys() {
            if (passkeysInitialized) {
                return;
            }
            passkeysInitialized = true;
            const nativePasskeySupported = Boolean(
                isNativeAndroid()
                && typeof window.Capacitor?.Plugins?.NativeAuth?.passkeySignIn === 'function'
            );
            // The Capacitor app also reports "; wv)" but uses Credential Manager directly.
            const webPasskeySupported = !isNativeAndroid() && Boolean(
                window.isSecureContext
                && window.SgcPasskeys
                && window.SgcPasskeys.isSupported()
            );
            const isInAppBrowser = !isNativeAndroid() && /WhatsApp|FBAN|FBAV|Instagram|Line\/|; wv\)/i.test(navigator.userAgent || '');
            const passkeySupported = nativePasskeySupported || (!isInAppBrowser && webPasskeySupported);
            if (!passkeySupported) {
                passkeyButton.disabled = true;
                passkeyButton.classList.remove('is-primary');
                const fallbackBtn = document.getElementById('google-login') || document.getElementById('yahoo-login');
                if (fallbackBtn) {
                    fallbackBtn.classList.add('is-primary');
                }
                @if(isset($cardDetails))
                passkeyButton.title = 'Passkey indisponível neste navegador.';
                @else
                setStatus({
                    title: isInAppBrowser ? 'Use Google ou Yahoo neste navegador' : 'Biometria indisponível',
                    message: isInAppBrowser
                        ? 'Navegadores internos (como WhatsApp ou apps de IA) não dão acesso à Passkey. Continue com Google ou Yahoo.'
                        : 'Use o Google, Yahoo ou abra em um navegador compatível.',
                    type: isInAppBrowser ? 'progress' : 'error'
                });
                @endif
                return;
            }
            passkeyButton.disabled = false;
            passkeyButton.addEventListener('click', loginWithPasskey);
        }
        window.SgcPasskeys
            ? initializePasskeys()
            : window.addEventListener(
                'sgc:passkeys-ready',
                initializePasskeys,
                { once: true }
            );
        // Instalação PWA somente quando o navegador oferecer o evento real.
        let installPrompt = null;
        const installButton = document.querySelector('[data-pwa-install]');
        window.addEventListener('beforeinstallprompt', (event) => {
            event.preventDefault();
            installPrompt = event;
            if (installButton) installButton.hidden = false;
        });
        installButton?.addEventListener('click', async () => {
            if (!installPrompt) return;
            const prompt = installPrompt;
            installPrompt = null;
            installButton.hidden = true;
            await prompt.prompt();
        });
        window.addEventListener('appinstalled', () => {
            installPrompt = null;
            if (installButton) installButton.hidden = true;
        });

</script>
</body>
</html>
