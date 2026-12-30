@extends('layouts.campo')

@section('title', 'Segurança e acesso')
@section('page-title', 'Segurança e acesso')
@section('user-role', 'Minha conta')

@push('head')
<meta name="referrer" content="no-referrer">
<meta name="robots" content="noindex,nofollow,noarchive">
@endpush

@php
    $activePasskeysCount = $activePasskeys->count();
    $googleAccounts = $oauthAccounts->where('provider', 'google');
    $hasGoogleAccount = $googleAccounts->isNotEmpty();
    $hasYahooAccount = $oauthAccounts->contains('provider', 'yahoo');
    $yahooAvailable = \App\Http\Controllers\Auth\YahooAuthController::configured();
@endphp

@section('content')
<div class="ca-page" data-security-page>
    <div class="ca-loading" id="loading" role="status" aria-live="polite" aria-hidden="true">
        <div class="ca-loading-card">
            <i class="ph ph-spinner-gap" aria-hidden="true"></i>
            <span id="loading-label">Processando...</span>
        </div>
    </div>

    <header class="ca-hero">
        <div class="ca-hero-main">
            <span class="ca-hero-icon" aria-hidden="true">
                <i class="ph-duotone ph-shield-check"></i>
            </span>
            <div class="ca-hero-copy">
                <span class="ca-hero-eyebrow">Minha conta</span>
                <h1>Segurança e acesso</h1>
                <p>Gerencie suas passkeys e contas vinculadas para entrar com segurança no Sinorb.</p>
            </div>
        </div>
        <div class="ca-hero-actions">
            <span @class(['ca-hero-pill', 'is-ok' => $recentlyAuthenticated])>
                <i class="ph-fill {{ $recentlyAuthenticated ? 'ph-seal-check' : 'ph-clock-countdown' }}" aria-hidden="true"></i>
                {{ $recentlyAuthenticated ? 'Identidade confirmada' : 'Confirmação pendente' }}
            </span>
            @if(session('tenant_slug'))
                <a class="ca-hero-btn" href="{{ route('profile.show', ['tenant' => session('tenant_slug')]) }}">
                    <i class="ph ph-user-circle" aria-hidden="true"></i>
                    Meu perfil
                </a>
            @endif
        </div>
    </header>

    @if(session('error'))
        <div class="ca-alert is-error" role="alert">
            <i class="ph-fill ph-warning-circle" aria-hidden="true"></i>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    @if(session('success'))
        <div class="ca-alert is-success" role="status">
            <i class="ph-fill ph-check-circle" aria-hidden="true"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    <div class="ca-alert" id="security-status" role="status" aria-live="polite" hidden>
        <i class="ph-fill ph-info" id="security-status-icon" aria-hidden="true"></i>
        <span id="security-status-message"></span>
    </div>

    @if(!$recentlyAuthenticated)
        <section class="ca-reauth" aria-label="Confirmação de identidade">
            <span class="ca-reauth-icon" aria-hidden="true">
                <i class="ph-duotone ph-identification-badge"></i>
            </span>
            <div>
                <h2>Confirme sua identidade</h2>
                <p>Por segurança, confirme sua identidade antes de adicionar, revogar ou excluir métodos de acesso.</p>
            </div>
            <div class="ca-reauth-actions">
                @if($activePasskeys->isNotEmpty())
                    <button type="button" class="ca-btn" id="reauth-passkey">
                        <i class="ph ph-fingerprint" aria-hidden="true"></i>
                        Confirmar com passkey
                    </button>
                @endif

                @if($hasGoogleAccount)
                    <a
                        class="ca-btn ca-btn--secondary"
                        id="identity-google"
                        data-options="{{ route('identity.google.native.challenge') }}"
                        data-submit="{{ route('identity.google.native.verify') }}"
                        href="{{ route('auth.google', ['intent' => 'reauth']) }}"
                    >
                        <i class="ph ph-google-logo" aria-hidden="true"></i>
                        Confirmar com Google
                    </a>
                    <p role="status" id="identity-status" hidden></p>
                @endif
            </div>
        </section>
    @endif

    <section class="ca-kpi-grid" aria-label="Resumo de segurança">
        <article class="ca-kpi-card" data-tone="primary">
            <span class="ca-kpi-icon" aria-hidden="true">
                <i class="ph-duotone ph-fingerprint"></i>
            </span>
            <div class="ca-kpi-copy">
                <span>Passkeys ativas</span>
                <strong>{{ $activePasskeysCount }}</strong>
            </div>
        </article>

        <article class="ca-kpi-card" data-tone="info">
            <span class="ca-kpi-icon" aria-hidden="true">
                <i class="ph-duotone ph-link-simple"></i>
            </span>
            <div class="ca-kpi-copy">
                <span>Contas externas</span>
                <strong>{{ $oauthAccounts->count() }} {{ $oauthAccounts->count() === 1 ? 'vinculada' : 'vinculadas' }}</strong>
            </div>
        </article>

        <article class="ca-kpi-card" data-tone="{{ $recentlyAuthenticated ? 'success' : 'warning' }}">
            <span class="ca-kpi-icon" aria-hidden="true">
                <i class="ph-duotone ph-shield-check"></i>
            </span>
            <div class="ca-kpi-copy">
                <span>Confirmação recente</span>
                <strong>{{ $recentlyAuthenticated ? 'Confirmada' : 'Necessária' }}</strong>
            </div>
        </article>
    </section>

    <section class="ca-card">
        <header class="ca-card-head">
            <div class="ca-card-heading">
                <span class="ca-card-icon" aria-hidden="true">
                    <i class="ph-duotone ph-fingerprint"></i>
                </span>
                <div>
                    <h2>Passkeys</h2>
                    <p>Use biometria, PIN ou uma chave física para acessar sua conta sem depender de senha.</p>
                </div>
            </div>
            <button
                type="button"
                class="ca-btn"
                id="add-passkey"
                @disabled(!$recentlyAuthenticated)
                @if(!$recentlyAuthenticated) title="Confirme sua identidade para adicionar uma passkey" @endif
            >
                <i class="ph ph-plus" aria-hidden="true"></i>
                Adicionar passkey
            </button>
        </header>

        <div class="ca-card-body">
            <div class="ca-list">
                @forelse($passkeys as $passkey)
                    @php
                        $isRevoked = filled($passkey->revoked_at);
                        $isExpired = !$isRevoked && $passkey->expires_at?->isPast();
                        $isActive = !$isRevoked && !$isExpired;
                        $passkeyStatus = $isRevoked ? 'Revogada' : ($isExpired ? 'Expirada' : 'Ativa');
                        $passkeyBadgeClass = $isRevoked ? 'is-danger' : ($isExpired ? 'is-warning' : '');
                        $passkeyName = $passkey->name ?: 'Passkey';
                        $authenticator = $passkey->authenticator;
                    @endphp

                    <article @class(['ca-row', 'is-inactive' => !$isActive])>
                        <span class="ca-row-icon" @if($isRevoked) data-tone="danger" @elseif($isExpired) data-tone="warning" @endif aria-hidden="true">
                            <i class="ph-duotone {{ $isActive ? 'ph-key' : 'ph-lock-key-open' }}"></i>
                        </span>

                        <div class="ca-row-copy">
                            <div class="ca-row-title">
                                <strong>{{ $passkeyName }}</strong>
                                <span class="ca-badge {{ $passkeyBadgeClass }}">
                                    <i class="ph-fill {{ $isActive ? 'ph-check-circle' : 'ph-warning-circle' }}" aria-hidden="true"></i>
                                    {{ $passkeyStatus }}
                                </span>
                                @if($authenticator)
                                    <span class="ca-badge is-neutral">
                                        <i class="ph ph-device-mobile" aria-hidden="true"></i>
                                        {{ $authenticator }}
                                    </span>
                                @endif
                            </div>

                            <div class="ca-row-meta">
                                <span><i class="ph ph-calendar-blank" aria-hidden="true"></i> Criada em {{ $passkey->created_at?->format('d/m/Y H:i') ?? '—' }}</span>
                                <span><i class="ph ph-hourglass" aria-hidden="true"></i> Válida até {{ $passkey->expires_at?->format('d/m/Y H:i') ?? 'sem expiração' }}</span>
                                <span><i class="ph ph-clock" aria-hidden="true"></i> Último uso: {{ $passkey->last_used_at?->format('d/m/Y H:i') ?? 'nunca' }}</span>
                            </div>
                        </div>

                        <div class="ca-row-actions">
                            @if($isActive)
                                <button
                                    type="button"
                                    class="ca-btn ca-btn--sm ca-btn--warning revoke-passkey"
                                    data-id="{{ $passkey->id }}"
                                    data-name="{{ $passkeyName }}"
                                    @disabled(!$recentlyAuthenticated)
                                >
                                    <i class="ph ph-prohibit" aria-hidden="true"></i>
                                    Revogar
                                </button>
                            @endif

                            <button
                                type="button"
                                class="ca-btn ca-btn--sm ca-btn--danger delete-passkey"
                                data-id="{{ $passkey->id }}"
                                data-name="{{ $passkeyName }}"
                                data-active="{{ $isActive ? '1' : '0' }}"
                                @disabled(!$recentlyAuthenticated)
                            >
                                <i class="ph ph-trash" aria-hidden="true"></i>
                                Excluir
                            </button>
                        </div>
                    </article>
                @empty
                    <div class="ca-empty">
                        <span class="ca-empty-icon" aria-hidden="true">
                            <i class="ph-duotone ph-key"></i>
                        </span>
                        <strong>Nenhuma passkey cadastrada</strong>
                        <p>Após confirmar sua identidade, cadastre uma passkey para entrar com biometria, PIN ou chave física.</p>
                    </div>
                @endforelse
            </div>
        </div>
    </section>

    @if(($deviceLocks ?? collect())->isNotEmpty())
        <section class="ca-card">
            <header class="ca-card-head">
                <div class="ca-card-heading">
                    <span class="ca-card-icon" aria-hidden="true">
                        <i class="ph-duotone ph-device-mobile"></i>
                    </span>
                    <div>
                        <h2>Desbloqueio rápido no app (Biometria / PIN)</h2>
                        <p>Aparelhos Android que confirmam sua identidade com digital, rosto ou PIN da tela, sem precisar de passkey.</p>
                    </div>
                </div>
            </header>

            <div class="ca-card-body">
                <div class="ca-list">
                    @foreach($deviceLocks as $deviceLock)
                        <article class="ca-row">
                            <span class="ca-row-icon" aria-hidden="true">
                                <i class="ph-duotone ph-fingerprint"></i>
                            </span>
                            <div class="ca-row-copy">
                                <div class="ca-row-title">
                                    <strong>{{ $deviceLock->device_name ?: 'Dispositivo Android' }}</strong>
                                    <span class="ca-badge">
                                        <i class="ph-fill ph-check-circle" aria-hidden="true"></i>
                                        Ativo
                                    </span>
                                </div>
                                <div class="ca-row-meta">
                                    <span><i class="ph ph-clock" aria-hidden="true"></i> Último uso: {{ $deviceLock->last_used_at?->format('d/m/Y H:i') ?? 'ainda não usado' }}</span>
                                    <span><i class="ph ph-calendar-blank" aria-hidden="true"></i> Ativado em {{ $deviceLock->created_at?->format('d/m/Y H:i') ?? '—' }}</span>
                                </div>
                            </div>
                            <div class="ca-row-actions">
                                <form method="POST" action="{{ route('security.device-locks.destroy', $deviceLock) }}" onsubmit="return confirm('Remover o desbloqueio rápido deste aparelho?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="ca-btn ca-btn--sm ca-btn--danger">
                                        <i class="ph ph-trash" aria-hidden="true"></i>
                                        Remover
                                    </button>
                                </form>
                            </div>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    <section class="ca-card">
        <header class="ca-card-head">
            <div class="ca-card-heading">
                <span class="ca-card-icon" data-tone="info" aria-hidden="true">
                    <i class="ph-duotone ph-link-simple"></i>
                </span>
                <div>
                    <h2>Contas vinculadas</h2>
                    <p>Use Google ou Yahoo como método complementar para acessar sua conta.</p>
                </div>
            </div>
            <div class="ca-hero-actions">
                @if(!$hasGoogleAccount)
                    <a class="ca-btn ca-btn--sm" href="{{ route('auth.google', ['intent' => 'link']) }}">
                        <i class="ph ph-google-logo" aria-hidden="true"></i>
                        Vincular Google
                    </a>
                @endif
                @if(!$hasYahooAccount && $yahooAvailable)
                    <form method="POST" action="{{ route('security.yahoo.link') }}">
                        @csrf
                        <button class="ca-btn ca-btn--sm ca-btn--secondary" type="submit">
                            <i class="ph ph-at" aria-hidden="true"></i>
                            Vincular Yahoo
                        </button>
                    </form>
                @endif
            </div>
        </header>

        <div class="ca-card-body">
            <div class="ca-list">
                @forelse($oauthAccounts as $account)
                    <article class="ca-row">
                        <span class="ca-row-icon" @if($account->provider === 'google') data-tone="info" @endif aria-hidden="true">
                            <i class="ph {{ $account->provider === 'google' ? 'ph-google-logo' : 'ph-at' }}"></i>
                        </span>
                        <div class="ca-row-copy">
                            <div class="ca-row-title">
                                <strong>{{ ucfirst($account->provider) }}</strong>
                                <span class="ca-badge">
                                    <i class="ph-fill ph-check-circle" aria-hidden="true"></i>
                                    Vinculada
                                </span>
                            </div>
                            <div class="ca-row-meta">
                                <span><i class="ph ph-envelope-simple" aria-hidden="true"></i> {{ $account->provider_email }}</span>
                                <span><i class="ph ph-calendar-blank" aria-hidden="true"></i> Vinculada em {{ $account->linked_at?->format('d/m/Y') ?? 'data não informada' }}</span>
                            </div>
                        </div>
                    </article>
                @empty
                    <div class="ca-empty">
                        <span class="ca-empty-icon" aria-hidden="true">
                            <i class="ph-duotone ph-google-logo"></i>
                        </span>
                        <strong>Nenhuma conta externa vinculada</strong>
                        <p>Vincule uma conta Google ou Yahoo para ter uma alternativa segura de acesso.</p>
                    </div>
                @endforelse
            </div>
        </div>
    </section>

    <dialog class="ca-dialog" id="passkey-dialog" aria-labelledby="passkey-dialog-title">
        <form method="dialog" class="ca-dialog-panel" id="passkey-dialog-form">
            <header class="ca-dialog-head">
                <span class="ca-dialog-icon" aria-hidden="true"><i class="ph-duotone ph-fingerprint"></i></span>
                <div>
                    <h2 id="passkey-dialog-title">Nova passkey</h2>
                    <p>Dê um nome simples para reconhecer este dispositivo.</p>
                </div>
                <button type="submit" class="ca-dialog-close" value="cancel" data-back-close aria-label="Fechar">
                    <i class="ph ph-x" aria-hidden="true"></i>
                </button>
            </header>
            <div class="ca-dialog-body">
                <label class="ca-dialog-label" for="new-passkey-name">Nome da passkey</label>
                <input class="ca-dialog-input" id="new-passkey-name" maxlength="60" autocomplete="off" data-sgc-suggestions="none" value="{{ $suggestedPasskeyName }}" placeholder="Ex.: Celular pessoal">
                <div class="ca-note">
                    <i class="ph ph-info" aria-hidden="true"></i>
                    <span>Use até três palavras. Este nome serve apenas para identificar o dispositivo nesta página.</span>
                </div>
            </div>
            <footer class="ca-dialog-actions">
                <button type="submit" class="ca-btn ca-btn--secondary" value="cancel">Cancelar</button>
                <button type="button" class="ca-btn" id="confirm-passkey">
                    <i class="ph ph-fingerprint" aria-hidden="true"></i>
                    Criar passkey
                </button>
            </footer>
        </form>
    </dialog>

    <dialog class="ca-dialog" id="revoke-dialog" aria-labelledby="revoke-dialog-title">
        <form method="dialog" class="ca-dialog-panel is-warning" id="revoke-dialog-form">
            <header class="ca-dialog-head">
                <span class="ca-dialog-icon" aria-hidden="true"><i class="ph-duotone ph-prohibit"></i></span>
                <div>
                    <h2 id="revoke-dialog-title">Revogar passkey</h2>
                    <p id="revoke-dialog-subtitle">Confirme a desativação desta credencial.</p>
                </div>
                <button type="submit" class="ca-dialog-close" value="cancel" data-back-close aria-label="Fechar">
                    <i class="ph ph-x" aria-hidden="true"></i>
                </button>
            </header>
            <div class="ca-dialog-body">
                <div class="ca-alert is-warning">
                    <i class="ph-fill ph-warning-circle" aria-hidden="true"></i>
                    <span>A passkey será desativada imediatamente e ficará registrada como revogada no histórico. Se preferir removê-la da lista, use a opção <strong>Excluir</strong>.</span>
                </div>
            </div>
            <footer class="ca-dialog-actions">
                <button type="submit" class="ca-btn ca-btn--secondary" value="cancel">Cancelar</button>
                <button type="button" class="ca-btn ca-btn--warning" id="confirm-revoke">
                    <i class="ph ph-prohibit" aria-hidden="true"></i>
                    Revogar agora
                </button>
            </footer>
        </form>
    </dialog>

    <dialog class="ca-dialog" id="delete-dialog" aria-labelledby="delete-dialog-title">
        <form method="dialog" class="ca-dialog-panel is-danger" id="delete-dialog-form">
            <header class="ca-dialog-head">
                <span class="ca-dialog-icon" aria-hidden="true"><i class="ph-duotone ph-trash"></i></span>
                <div>
                    <h2 id="delete-dialog-title">Excluir passkey</h2>
                    <p id="delete-dialog-subtitle">Esta remoção é permanente.</p>
                </div>
                <button type="submit" class="ca-dialog-close" value="cancel" data-back-close aria-label="Fechar">
                    <i class="ph ph-x" aria-hidden="true"></i>
                </button>
            </header>
            <div class="ca-dialog-body">
                <div class="ca-alert is-error">
                    <i class="ph-fill ph-warning-circle" aria-hidden="true"></i>
                    <span id="delete-dialog-warning">Esta passkey será excluída permanentemente da sua conta e não poderá mais ser recuperada.</span>
                </div>
            </div>
            <footer class="ca-dialog-actions">
                <button type="submit" class="ca-btn ca-btn--secondary" value="cancel">Manter passkey</button>
                <button type="button" class="ca-btn ca-btn--danger-solid" id="confirm-delete">
                    <i class="ph ph-trash" aria-hidden="true"></i>
                    Excluir permanentemente
                </button>
            </footer>
        </form>
    </dialog>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/identity-passkey.js') }}?v=2" defer></script>
<script>
(() => {
    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    let csrf = csrfMeta?.content || '';

    const statusBox = document.getElementById('security-status');
    const statusIcon = document.getElementById('security-status-icon');
    const statusMessage = document.getElementById('security-status-message');
    const loading = document.getElementById('loading');
    const loadingLabel = document.getElementById('loading-label');

    const passkeyDialog = document.getElementById('passkey-dialog');
    const revokeDialog = document.getElementById('revoke-dialog');
    const deleteDialog = document.getElementById('delete-dialog');

    const passkeyName = document.getElementById('new-passkey-name');
    const revokeSubtitle = document.getElementById('revoke-dialog-subtitle');
    const deleteSubtitle = document.getElementById('delete-dialog-subtitle');
    const deleteWarning = document.getElementById('delete-dialog-warning');

    const revokeUrlTemplate = @json(route('security.passkeys.revoke', ['passkeyId' => '__ID__']));
    const destroyUrlTemplate = @json(route('security.passkeys.destroy', ['passkeyId' => '__ID__']));
    const currentUserId = @json((string) auth()->id());

    let selectedPasskeyId = null;

    function updateCsrf(token) {
        if (token) {
            csrf = token;
            if (csrfMeta) csrfMeta.content = token;
        }
    }

    function setStatus(message, type = 'error') {
        const map = {
            error: ['is-error', 'ph-warning-circle'],
            success: ['is-success', 'ph-check-circle'],
            warning: ['is-warning', 'ph-warning'],
            info: ['', 'ph-info'],
        };
        const [cls, icon] = map[type] || map.info;
        statusBox.hidden = false;
        statusBox.className = `ca-alert ${cls}`.trim();
        statusIcon.className = `ph-fill ${icon}`;
        statusMessage.textContent = message || 'Não foi possível concluir a operação.';
        statusBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function busy(value, message = 'Processando...') {
        loading.classList.toggle('show', value);
        loading.setAttribute('aria-hidden', value ? 'false' : 'true');
        loadingLabel.textContent = message;
    }

    function closeDialog(dialog) {
        if (dialog?.open) dialog.close();
    }

    function passkeysApi() {
        if (!window.SgcPasskeys) {
            throw new Error('O recurso de passkeys não está disponível neste navegador.');
        }
        return window.SgcPasskeys;
    }

    async function readJson(response) {
        const raw = await response.text();
        if (!raw) return {};
        try { return JSON.parse(raw); } catch { return {}; }
    }

    async function confirmIdentity(routes) {
        const capacitor = window.Capacitor;
        const isAndroid = capacitor?.isNativePlatform?.() && capacitor?.getPlatform?.() === 'android';
        if (!isAndroid) {
            return passkeysApi().verify({ routes });
        }

        const nativeAuth = capacitor.Plugins?.NativeAuth;
        if (!nativeAuth?.passkeySignIn) {
            throw new Error('Atualize o aplicativo para confirmar com passkey.');
        }

        const headers = { Accept: 'application/json', 'X-SGC-Platform': 'android' };
        const optionsResponse = await fetch(routes.options, {
            credentials: 'same-origin',
            cache: 'no-store',
            globalLoader: false,
            headers,
        });
        const { options, message } = await readJson(optionsResponse);
        if (!optionsResponse.ok || !options?.challenge) {
            throw new Error(message || 'Não foi possível iniciar a confirmação por passkey.');
        }

        const assertion = await nativeAuth.passkeySignIn({ requestJson: JSON.stringify(options) });
        const credential = JSON.parse(assertion.credentialJson);
        const verifyResponse = await fetch(routes.submit, {
            method: 'POST',
            credentials: 'same-origin',
            cache: 'no-store',
            globalLoader: false,
            headers: { ...headers, 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ credential }),
        });
        const result = await readJson(verifyResponse);
        if (!verifyResponse.ok) {
            throw new Error(result.message || 'Não foi possível confirmar sua identidade.');
        }
        updateCsrf(result.csrf_token);
        window.SgcPasskeyClient?.markDeviceEnrolled?.(currentUserId);
        return result;
    }

    function normalizePasskeyName() {
        const words = passkeyName.value.trimStart().split(/\s+/).filter(Boolean);
        if (words.length > 3) passkeyName.value = words.slice(0, 3).join(' ');
    }

    passkeyName?.addEventListener('input', normalizePasskeyName);

    document.getElementById('reauth-passkey')?.addEventListener('click', async () => {
        busy(true, 'Confirmando sua identidade...');
        try {
            await confirmIdentity({
                options: @json(route('security.reauth.passkey.options')),
                submit: @json(route('security.reauth.passkey.store')),
            });
            window.location.reload();
        } catch (error) {
            busy(false);
            setStatus(error.message, 'error');
        }
    });

    document.getElementById('add-passkey')?.addEventListener('click', () => {
        passkeyDialog.showModal();
        window.requestAnimationFrame(() => {
            passkeyName.focus();
            passkeyName.select();
        });
    });

    document.getElementById('confirm-passkey')?.addEventListener('click', async () => {
        const name = passkeyName.value.trim();
        if (!name) {
            setStatus('Informe um nome para identificar a passkey.', 'warning');
            passkeyName.focus();
            return;
        }
        busy(true, 'Criando sua passkey...');
        try {
            if (!window.SgcPasskeyClient?.register) {
                throw new Error('O recurso de passkeys não está disponível neste dispositivo.');
            }
            await window.SgcPasskeyClient.register({
                name,
                csrfToken: csrf,
                userId: currentUserId,
                onCsrfUpdate: updateCsrf,
                routes: {
                    options: @json(route('security.passkeys.options')),
                    submit: @json(route('security.passkeys.store')),
                },
            });
            reloadClean();
        } catch (error) {
            busy(false);
            closeDialog(passkeyDialog);
            setStatus(error.message, 'error');
        }
    });

    document.querySelectorAll('.revoke-passkey').forEach((button) => {
        button.addEventListener('click', () => {
            selectedPasskeyId = button.dataset.id || null;
            const displayName = button.dataset.name || 'esta passkey';
            revokeSubtitle.textContent = `Você está prestes a revogar “${displayName}”.`;
            revokeDialog.showModal();
        });
    });

    document.querySelectorAll('.delete-passkey').forEach((button) => {
        button.addEventListener('click', () => {
            selectedPasskeyId = button.dataset.id || null;
            const displayName = button.dataset.name || 'esta passkey';
            const isActive = button.dataset.active === '1';
            deleteSubtitle.textContent = `Você está prestes a excluir “${displayName}”.`;
            deleteWarning.textContent = isActive
                ? 'Esta passkey ativa deixará de funcionar e será removida permanentemente da sua conta.'
                : 'Este registro será removido permanentemente da lista e do histórico de passkeys.';
            deleteDialog.showModal();
        });
    });

    async function sendPasskeyAction(template, loadingText, fallbackError, dialog) {
        if (!selectedPasskeyId) {
            closeDialog(dialog);
            setStatus('Não foi possível identificar a passkey.', 'error');
            return;
        }

        busy(true, loadingText);
        try {
            const url = template.replace('__ID__', encodeURIComponent(selectedPasskeyId));
            const response = await fetch(url, {
                method: 'DELETE',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const data = await readJson(response);
            updateCsrf(data.csrf_token);
            if (!response.ok) {
                throw new Error(data.message || fallbackError);
            }
            reloadClean();
        } catch (error) {
            busy(false);
            closeDialog(dialog);
            setStatus(error.message, 'error');
        }
    }

    document.getElementById('confirm-revoke')?.addEventListener('click', () => {
        sendPasskeyAction(
            revokeUrlTemplate,
            'Revogando a passkey...',
            'Não foi possível revogar a passkey.',
            revokeDialog
        );
    });

    document.getElementById('confirm-delete')?.addEventListener('click', () => {
        sendPasskeyAction(
            destroyUrlTemplate,
            'Excluindo a passkey...',
            'Não foi possível excluir a passkey.',
            deleteDialog
        );
    });

    [passkeyDialog, revokeDialog, deleteDialog].forEach((dialog) => {
        dialog?.addEventListener('click', (event) => {
            if (event.target === dialog) dialog.close();
        });
        dialog?.addEventListener('close', () => {
            if (dialog === revokeDialog || dialog === deleteDialog) {
                selectedPasskeyId = null;
            }
        });
    });

    function cleanSecurityUrl() {
        const url = new URL(window.location.href);
        url.searchParams.delete('setup_passkey');
        return url.toString();
    }

    function reloadClean() {
        if (new URLSearchParams(window.location.search).has('setup_passkey')) {
            window.location.replace(cleanSecurityUrl());
            return;
        }
        window.location.reload();
    }

    if (new URLSearchParams(window.location.search).get('setup_passkey') === '1') {
        const addBtn = document.getElementById('add-passkey');
        if (addBtn && !addBtn.disabled) {
            try {
                window.history.replaceState(window.history.state, '', cleanSecurityUrl());
            } catch {}
            window.requestAnimationFrame(() => {
                passkeyDialog.showModal();
                passkeyName.focus();
                passkeyName.select();
            });
        } else {
            const reauthBtn = document.getElementById('reauth-passkey') || document.querySelector('a[href*="reauth"]');
            setStatus('Confirme sua identidade abaixo para cadastrar uma passkey neste dispositivo.', 'info');
            reauthBtn?.scrollIntoView?.({ behavior: 'smooth', block: 'center' });
        }
    }
})();
</script>
@endpush
