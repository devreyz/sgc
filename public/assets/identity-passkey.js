(() => {
    const deviceLockBtn = document.getElementById('identity-device-lock');
    const noPasskeyHint = document.querySelector('[data-no-passkey-hint]');
    const button = document.getElementById('identity-passkey');
    const google = document.getElementById('identity-google');
    const yahoo = document.querySelector('a.campo-auth-option[href*="yahoo"]');
    const status = document.getElementById('identity-status');
    const statusText = document.getElementById('identity-status-text') || status;
    const progress = document.getElementById('identity-passkey-progress');
    const progressTitle = document.getElementById('identity-progress-title');
    const progressMessage = document.getElementById('identity-progress-message');
    const progressSteps = progress ? Array.from(progress.querySelectorAll('[data-identity-step]')) : [];
    const optionsGroup = document.querySelector('.campo-auth-options');
    const currentUserId = optionsGroup?.dataset?.userId || 'guest';
    const DEVICE_ENROLLED_KEY = `sgc.passkey.device.enrolled.v1:${currentUserId}`;
    const DEVICE_MISSING_KEY = `sgc.passkey.device.missing.v1:${currentUserId}`;
    const DEVICE_LOCK_CACHE_KEY = `sgc.device_lock.registered.v1:${currentUserId}`;
    const AUTO_START_COOLDOWN_KEY = `sgc.identity.autostart.v1:${currentUserId}`;
    const RATE_LIMIT_UNTIL_KEY = `sgc.identity.ratelimit.v1:${currentUserId}`;
    const AUTO_START_COOLDOWN_MS = 20000;
    const RATE_LIMIT_COOLDOWN_MS = 45000;
    if (!status) return;

    function markAutoStartAttempted() {
        try {
            sessionStorage.setItem(AUTO_START_COOLDOWN_KEY, String(Date.now()));
        } catch {}
    }

    function isAutoStartCoolingDown() {
        try {
            const raw = Number(sessionStorage.getItem(AUTO_START_COOLDOWN_KEY) || 0);
            return raw > 0 && (Date.now() - raw) < AUTO_START_COOLDOWN_MS;
        } catch {
            return false;
        }
    }

    function markRateLimited() {
        try {
            sessionStorage.setItem(RATE_LIMIT_UNTIL_KEY, String(Date.now() + RATE_LIMIT_COOLDOWN_MS));
        } catch {}
    }

    function isRateLimited() {
        try {
            const until = Number(sessionStorage.getItem(RATE_LIMIT_UNTIL_KEY) || 0);
            if (until > Date.now()) {
                return true;
            }
            if (until > 0) {
                sessionStorage.removeItem(RATE_LIMIT_UNTIL_KEY);
            }
        } catch {}
        return false;
    }

    function clearAttemptGuards() {
        try {
            sessionStorage.removeItem(AUTO_START_COOLDOWN_KEY);
            sessionStorage.removeItem(RATE_LIMIT_UNTIL_KEY);
        } catch {}
    }

    function markDeviceEnrolled() {
        try {
            localStorage.removeItem(DEVICE_MISSING_KEY);
            localStorage.setItem(DEVICE_ENROLLED_KEY, '1');
        } catch {}
    }

    function markDeviceMissing() {
        try {
            localStorage.removeItem(DEVICE_ENROLLED_KEY);
            localStorage.setItem(DEVICE_MISSING_KEY, '1');
        } catch {}
    }

    function isDeviceMarkedMissing() {
        try {
            return localStorage.getItem(DEVICE_MISSING_KEY) === '1';
        } catch {
            return false;
        }
    }

    const FETCH_TIMEOUT_MS = 20000;
    const AUTO_START_DELAY_MS = 220;
    const NATIVE_RETRY_DELAY_MS = 200;
    const STUCK_STORAGE_KEY = 'sgc_identity_native_stuck_at';
    const STUCK_WINDOW_MS = 15000;
    const SUCCESS_DELAY_MS = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ? 40 : 480;
    const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

    let pending = false;
    let autoStarted = false;
    let attemptedPasskey = false;
    let deviceLockProbeDone = false;
    let deviceLockAvailable = false;
    let enrolledDeviceKeyId = '';
    let nativePluginLocked = readRecentNativeLock();
    let activeAttemptId = 0;
    let activeAbortController = null;
    let suppressDialogCloseCancel = false;
    let redirectTimer = null;
    let autoStartTimer = null;

    function readRecentNativeLock() {
        try {
            const raw = Number(sessionStorage.getItem(STUCK_STORAGE_KEY) || 0);
            if (raw > 0 && Date.now() - raw < STUCK_WINDOW_MS) {
                return true;
            }
            if (raw > 0) {
                sessionStorage.removeItem(STUCK_STORAGE_KEY);
            }
        } catch {}
        return false;
    }

    function markNativeLocked() {
        nativePluginLocked = true;
        try {
            sessionStorage.setItem(STUCK_STORAGE_KEY, String(Date.now()));
        } catch {}
        promoteFallbackOption();
    }

    function clearNativeLockMark() {
        nativePluginLocked = false;
        try {
            sessionStorage.removeItem(STUCK_STORAGE_KEY);
        } catch {}
    }

    function promoteFallbackOption() {
        const fallback = google || yahoo;
        if (!fallback) return;
        button?.classList.remove('is-primary');
        fallback.classList.add('is-primary');
    }

    function nativeAuth() {
        const capacitor = window.Capacitor;
        return capacitor?.isNativePlatform?.() && capacitor?.getPlatform?.() === 'android'
            ? capacitor.Plugins?.NativeAuth : null;
    }

    function errorCodeOf(error) {
        return error?.code || error?.data?.code || '';
    }

    function csrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.content || '';
    }

    function updateCsrfToken(token) {
        if (!token) return;
        document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', token);
        document.querySelectorAll('input[name="_token"]').forEach(input => {
            input.value = token;
        });
    }

    function setStatus(message, type = 'info') {
        status.hidden = !message;
        status.classList.remove('is-info', 'is-error', 'is-success');
        if (type === 'error') {
            status.classList.add('is-error');
            status.setAttribute('role', 'alert');
            status.setAttribute('aria-live', 'assertive');
        } else if (type === 'success') {
            status.classList.add('is-success');
            status.setAttribute('role', 'status');
            status.setAttribute('aria-live', 'polite');
        } else {
            status.classList.add('is-info');
            status.setAttribute('role', 'status');
            status.setAttribute('aria-live', 'polite');
        }
        statusText.textContent = message || '';
        if (type === 'error') {
            status.classList.remove('is-shaking');
            void status.offsetWidth;
            status.classList.add('is-shaking');
        }
    }

    function setProgressState(state, message, title) {
        if (progress) {
            progress.dataset.state = state;
        }
        if (progressTitle && title) {
            progressTitle.textContent = title;
        }
        if (progressMessage && message) {
            progressMessage.textContent = message;
        }
        const stageIndex = state === 'preparing' ? 1
            : state === 'waiting' ? 2
            : state === 'validating' ? 3
            : state === 'success' ? 4
            : 0;
        progressSteps.forEach(step => {
            const index = Number(step.dataset.identityStep || 0);
            step.classList.toggle('is-done', index < stageIndex);
            step.classList.toggle('is-active', index === stageIndex);
        });
    }

    function setBusyOption(activeElement, busy) {
        if (optionsGroup) {
            optionsGroup.dataset.busy = busy ? 'true' : 'false';
        }
        [deviceLockBtn, button, google].forEach(element => {
            if (!element) return;
            const isTarget = busy && element === activeElement;
            element.classList.toggle('is-loading', isTarget);
            if (busy) {
                element.setAttribute('aria-disabled', 'true');
                if (isTarget) element.setAttribute('aria-busy', 'true');
            } else {
                element.removeAttribute('aria-disabled');
                element.removeAttribute('aria-busy');
            }
            if (element.tagName === 'BUTTON') {
                element.disabled = busy;
            }
        });
    }

    function closeProgressSilently() {
        if (!progress?.open) return;
        suppressDialogCloseCancel = true;
        try {
            progress.close();
        } finally {
            suppressDialogCloseCancel = false;
        }
    }

    function delay(ms) {
        return new Promise(resolve => window.setTimeout(resolve, ms));
    }

    async function clearPendingNative() {
        const native = nativeAuth();
        if (!native || typeof native.cancelPending !== 'function') {
            return false;
        }
        try {
            await native.cancelPending();
            return true;
        } catch {
            return false;
        }
    }

    function resetConfirmationState(message = null, type = 'info') {
        window.clearTimeout(redirectTimer);
        redirectTimer = null;
        if (activeAbortController) {
            try { activeAbortController.abort(); } catch {}
            activeAbortController = null;
        }
        pending = false;
        closeProgressSilently();
        setBusyOption(null, false);
        if (progressTitle) progressTitle.textContent = 'Confirmando com passkey';
        setProgressState('idle', 'Preparando a confirmação no seu dispositivo…');
        window.resetGlobalLoading?.();
        if (message !== null) {
            setStatus(message, type);
        }
    }

    function cancelActiveAttempt(message = 'Confirmação cancelada. Tente novamente quando quiser.') {
        activeAttemptId += 1;
        window.clearTimeout(autoStartTimer);
        window.SgcPasskeys?.cancel?.();
        void clearPendingNative();
        resetConfirmationState(message, 'info');
    }

    function createAbortController() {
        const controller = new AbortController();
        const timer = window.setTimeout(() => controller.abort(new DOMException('Tempo esgotado.', 'TimeoutError')), FETCH_TIMEOUT_MS);
        return {
            controller,
            clear: () => window.clearTimeout(timer),
        };
    }

    async function fetchJson(url, options = {}) {
        const { controller, clear } = createAbortController();
        activeAbortController = controller;
        try {
            const response = await fetch(url, {
                credentials: 'same-origin',
                cache: 'no-store',
                globalLoader: false,
                ...options,
                signal: controller.signal,
            });
            if (response.redirected || response.status === 401 || response.status === 419) {
                const error = new Error('Sua sessão mudou. Atualize a página e tente novamente.');
                error.code = 'AUTH_SESSION_CHANGED';
                throw error;
            }
            const result = await response.json().catch(() => ({}));
            if (!response.ok) {
                const error = new Error(result.message || 'Não foi possível confirmar sua identidade.');
                error.status = response.status;
                error.code = response.status === 429
                    ? (result.code || 'TOO_MANY_ATTEMPTS')
                    : (result.code || null);
                throw error;
            }
            return result;
        } finally {
            clear();
            if (activeAbortController === controller) {
                activeAbortController = null;
            }
        }
    }

    function submit(url, body, extraHeaders = {}) {
        return fetchJson(url, {
            method: 'POST',
            headers: {
                ...headers,
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                ...extraHeaders,
            },
            body: JSON.stringify(body),
        });
    }

    function describeError(error) {
        const code = errorCodeOf(error);
        const name = error?.name || '';
        if (navigator.onLine === false) {
            return { message: 'Sem conexão com a internet. Conecte-se e tente novamente.', type: 'error' };
        }
        if (error?.status === 429 || code === 'TOO_MANY_ATTEMPTS' || /too many attempts/i.test(String(error?.message || ''))) {
            markRateLimited();
            return {
                message: 'Muitas tentativas em sequência. Aguarde alguns instantes antes de tentar novamente ou confirme com outro método.',
                type: 'error',
            };
        }
        if (code === 'SIGN_IN_CANCELLED' || name === 'UserCancelledError') {
            return { message: 'Confirmação cancelada. Tente novamente quando quiser.', type: 'info' };
        }
        if (name === 'TimeoutError') {
            return { message: 'A confirmação demorou mais que o esperado. Tente novamente.', type: 'error' };
        }
        if (name === 'AbortError' || name === 'NotAllowedError') {
            return { message: 'A confirmação foi interrompida ou não autorizada. Tente novamente.', type: 'info' };
        }
        if (code === 'NO_PASSKEY') {
            return {
                message: (google || yahoo)
                    ? 'Nenhuma passkey encontrada neste aparelho. Confirme com Google/Yahoo abaixo e depois crie uma passkey para este dispositivo em Segurança e acesso.'
                    : 'Nenhuma passkey encontrada neste aparelho. Crie uma passkey em Segurança e acesso para usar acesso rápido.',
                type: 'error',
            };
        }
        if (code === 'NATIVE_PASSKEY_STUCK' || code === 'SIGN_IN_IN_PROGRESS') {
            return {
                message: google
                    ? 'Uma tentativa anterior ficou presa no aplicativo. Toque em Confirmar com Google abaixo para entrar agora, ou feche e abra o aplicativo novamente.'
                    : (yahoo
                        ? 'Uma tentativa anterior ficou presa no aplicativo. Toque em Confirmar com Yahoo abaixo para entrar agora, ou feche e abra o aplicativo novamente.'
                        : 'Uma tentativa anterior ficou presa no aplicativo. Feche e abra o aplicativo novamente para continuar.'),
                type: 'error',
            };
        }
        if (code === 'DEVICE_LOCK_LOCKED_OUT') {
            return {
                message: 'Muitas tentativas na biometria do aparelho. Use outro método ou tente novamente mais tarde.',
                type: 'error',
            };
        }
        if (code === 'DEVICE_LOCK_NOT_ENROLLED' || code === 'DEVICE_LOCK_KEY_INVALIDATED') {
            return {
                message: 'O desbloqueio rápido deste aparelho precisa ser reativado. Confirme com outro método acima.',
                type: 'info',
            };
        }
        if (code === 'PLAY_SERVICES_UNAVAILABLE' || code === 'CREDENTIAL_MANAGER_UNAVAILABLE') {
            return { message: 'O gerenciador de credenciais do aparelho não está disponível agora. Use outro método.', type: 'error' };
        }
        return {
            message: error?.message || 'Não foi possível confirmar sua identidade. Tente novamente ou use outro método.',
            type: 'error',
        };
    }

    function waitTwoFrames() {
        return new Promise(resolve => {
            const limit = setTimeout(resolve, 100);
            requestAnimationFrame(() => requestAnimationFrame(() => {
                clearTimeout(limit);
                resolve();
            }));
        });
    }

    function passkeyStage(state, message, title) {
        setProgressState(state, message, title);
        setStatus(message, state === 'success' ? 'success' : 'info');
    }

    async function invokeNativePasskeyWithRecovery(requestJson, attemptId) {
        const native = nativeAuth();
        try {
            const res = await native.passkeySignIn({ requestJson, force: true });
            clearNativeLockMark();
            return res;
        } catch (error) {
            if (attemptId !== activeAttemptId || errorCodeOf(error) !== 'SIGN_IN_IN_PROGRESS') {
                throw error;
            }
            const cleared = await clearPendingNative();
            if (!cleared) {
                return null;
            }
            await delay(NATIVE_RETRY_DELAY_MS);
            if (attemptId !== activeAttemptId) {
                return null;
            }
            try {
                const retryRes = await native.passkeySignIn({ requestJson, force: true });
                clearNativeLockMark();
                return retryRes;
            } catch (retryError) {
                if (errorCodeOf(retryError) === 'SIGN_IN_IN_PROGRESS') {
                    return null;
                }
                throw retryError;
            }
        }
    }

    async function invokeNativeGoogleWithRecovery(nonce, attemptId) {
        const native = nativeAuth();
        try {
            const res = await native.googleSignIn({ nonce, force: true });
            clearNativeLockMark();
            return res;
        } catch (error) {
            if (attemptId !== activeAttemptId || errorCodeOf(error) !== 'SIGN_IN_IN_PROGRESS') {
                throw error;
            }
            const cleared = await clearPendingNative();
            if (!cleared) {
                return null;
            }
            await delay(NATIVE_RETRY_DELAY_MS);
            if (attemptId !== activeAttemptId) {
                return null;
            }
            try {
                const retryRes = await native.googleSignIn({ nonce, force: true });
                clearNativeLockMark();
                return retryRes;
            } catch (retryError) {
                if (errorCodeOf(retryError) === 'SIGN_IN_IN_PROGRESS') {
                    return null;
                }
                throw retryError;
            }
        }
    }

    async function confirm(method, { withPasskey = false, trigger = null } = {}) {
        if (pending) return;
        const attemptId = ++activeAttemptId;
        pending = true;
        setBusyOption(trigger, true);
        setStatus('Confirme no seu dispositivo…', 'info');

        try {
            if (withPasskey) {
                passkeyStage('preparing', 'Preparando a confirmação no seu dispositivo…', 'Confirmando com passkey');
                if (progress && !progress.open) {
                    progress.showModal?.();
                }
                // Dê ao navegador uma oportunidade de pintar antes de abrir o diálogo do sistema.
                await waitTwoFrames();
                if (attemptId !== activeAttemptId) return;
            }

            const result = await method(attemptId);
            if (attemptId !== activeAttemptId) return;
            if (result === null) return;

            if (result?.csrf_token) {
                updateCsrfToken(result.csrf_token);
            }
            if (!result?.redirect) {
                throw new Error('Não foi possível confirmar o acesso. Tente novamente.');
            }
            const target = new URL(result.redirect, location.origin);
            if (target.origin !== location.origin) {
                throw new Error('Não foi possível abrir o Sinorb.');
            }

            clearAttemptGuards();
            if (withPasskey) {
                markDeviceEnrolled();
                passkeyStage('success', 'Acesso liberado. Abrindo o Sinorb…', 'Identidade confirmada');
            } else {
                setStatus('Identidade confirmada. Abrindo o Sinorb…', 'success');
            }

            redirectTimer = window.setTimeout(() => {
                if (attemptId !== activeAttemptId) return;
                location.replace(target.href);
            }, withPasskey ? SUCCESS_DELAY_MS : 180);
        } catch (error) {
            if (attemptId !== activeAttemptId) return;
            if (errorCodeOf(error) === 'NO_PASSKEY') {
                markDeviceMissing();
                promoteFallbackOption();
            }
            if (errorCodeOf(error) === 'NATIVE_PASSKEY_STUCK' || errorCodeOf(error) === 'SIGN_IN_IN_PROGRESS') {
                markNativeLocked();
            }
            const described = describeError(error);
            resetConfirmationState(described.message, described.type);
        }
    }

    function passkey() {
        window.clearTimeout(autoStartTimer);
        attemptedPasskey = true;
        return confirm(async attemptId => {
            const routes = { options: button.dataset.options, submit: button.dataset.submit };
            const native = nativeAuth();
            if (native?.passkeySignIn) {
                const options = await fetchJson(routes.options, {
                    headers: { ...headers, 'X-SGC-Platform': 'android' },
                });
                if (attemptId !== activeAttemptId) return null;
                if (!options.options?.challenge) {
                    throw new Error('Não foi possível iniciar a passkey. Tente novamente.');
                }
                passkeyStage('waiting', 'Siga o pedido de biometria ou PIN quando ele aparecer.');
                const assertion = await invokeNativePasskeyWithRecovery(JSON.stringify(options.options), attemptId);
                if (attemptId !== activeAttemptId) return null;
                if (!assertion) {
                    markNativeLocked();
                    if (window.SgcPasskeys?.isSupported?.()) {
                        passkeyStage('waiting', 'Usando a confirmação do navegador…');
                        return window.SgcPasskeys.verify({ routes });
                    }
                    const stuckError = new Error('Uma tentativa anterior ficou presa no aplicativo.');
                    stuckError.code = 'NATIVE_PASSKEY_STUCK';
                    throw stuckError;
                }
                let credential;
                try {
                    credential = JSON.parse(assertion.credentialJson);
                } catch {
                    throw new Error('O dispositivo retornou uma credencial inválida. Tente novamente.');
                }
                passkeyStage('validating', 'Validando sua confirmação com segurança…');
                return submit(routes.submit, { credential }, { 'X-SGC-Platform': 'android' });
            }
            if (!window.SgcPasskeys?.isSupported()) {
                throw new Error('A passkey não está disponível neste dispositivo.');
            }
            passkeyStage('waiting', 'Siga o pedido de biometria ou PIN quando ele aparecer.');
            return window.SgcPasskeys.verify({ routes });
        }, { withPasskey: true, trigger: button });
    }

    progress?.addEventListener('close', () => {
        if (!suppressDialogCloseCancel && pending) {
            cancelActiveAttempt('Confirmação cancelada. Tente novamente quando quiser.');
        }
    });

    google?.addEventListener('click', event => {
        window.clearTimeout(autoStartTimer);
        const native = nativeAuth();
        if (!native?.googleSignIn || nativePluginLocked) {
            if (pending) event.preventDefault();
            return;
        }
        event.preventDefault();
        if (pending) return;
        confirm(async attemptId => {
            const { nonce } = await fetchJson(google.dataset.options, { headers });
            if (attemptId !== activeAttemptId) return null;
            if (!nonce) throw new Error('Não foi possível iniciar a confirmação com Google.');
            setStatus('Escolha sua conta Google para confirmar…', 'info');
            const credential = await invokeNativeGoogleWithRecovery(nonce, attemptId);
            if (attemptId !== activeAttemptId) return null;
            if (!credential) {
                markNativeLocked();
                window.location.assign(google.href);
                return null;
            }
            setStatus('Validando sua conta Google…', 'info');
            return submit(google.dataset.submit, { id_token: credential.idToken });
        }, { trigger: google });
    });

    function hideDeviceLockAndPromoteFallback() {
        deviceLockAvailable = false;
        enrolledDeviceKeyId = '';
        if (deviceLockBtn) {
            deviceLockBtn.hidden = true;
            deviceLockBtn.classList.remove('is-primary');
        }
        try { localStorage.removeItem(DEVICE_LOCK_CACHE_KEY); } catch {}
        const fallback = button || google || yahoo;
        fallback?.classList.add('is-primary');
    }

    function deviceLock() {
        window.clearTimeout(autoStartTimer);
        if (!deviceLockBtn || !enrolledDeviceKeyId) return;
        attemptedPasskey = true;
        return confirm(async attemptId => {
            const native = nativeAuth();
            if (!native?.deviceLockSign) {
                throw new Error('O desbloqueio nativo não está disponível neste aparelho.');
            }
            passkeyStage('preparing', 'Preparando a biometria ou PIN do aparelho…', 'Confirmando identidade');
            const challengeRes = await submit(
                deviceLockBtn.dataset.challenge,
                { key_id: enrolledDeviceKeyId },
                { 'X-SGC-Platform': 'android' },
            ).catch(async err => {
                if (errorCodeOf(err) === 'DEVICE_LOCK_NOT_ENROLLED') {
                    hideDeviceLockAndPromoteFallback();
                    try { await native.deviceLockReset?.({ userId: currentUserId }); } catch {}
                }
                throw err;
            });
            if (attemptId !== activeAttemptId) return null;
            if (!challengeRes?.payload) {
                throw new Error('Não foi possível iniciar a confirmação neste aparelho.');
            }
            passkeyStage('waiting', 'Toque no sensor biométrico ou informe o PIN da tela.');
            const signed = await native.deviceLockSign({
                userId: currentUserId,
                payload: challengeRes.payload,
                title: 'Confirmar identidade',
                subtitle: 'Use sua biometria ou PIN do aparelho para continuar no Sinorb',
            }).catch(async err => {
                const code = errorCodeOf(err);
                if (code === 'DEVICE_LOCK_KEY_INVALIDATED' || code === 'DEVICE_LOCK_NOT_ENROLLED') {
                    hideDeviceLockAndPromoteFallback();
                    try { await native.deviceLockReset?.({ userId: currentUserId }); } catch {}
                }
                throw err;
            });
            if (attemptId !== activeAttemptId) return null;
            if (!signed?.signature || !signed?.keyId) {
                throw new Error('Não foi possível ler a assinatura do aparelho.');
            }
            passkeyStage('validating', 'Validando sua confirmação com segurança…');
            return submit(
                deviceLockBtn.dataset.verify,
                { key_id: signed.keyId, signature: signed.signature },
                { 'X-SGC-Platform': 'android' },
            );
        }, { withPasskey: true, trigger: deviceLockBtn });
    }

    async function initDeviceLock() {
        const native = nativeAuth();
        if (
            !deviceLockBtn
            || deviceLockBtn.dataset.hasServerKey !== 'true'
            || !native?.deviceLockStatus
            || !native?.deviceLockSign
        ) {
            deviceLockProbeDone = true;
            startAutomaticPasskey();
            return;
        }
        try {
            const info = await native.deviceLockStatus({ userId: currentUserId });
            if (info?.available && info?.enrolled && info?.keyId) {
                deviceLockAvailable = true;
                enrolledDeviceKeyId = info.keyId;
                [button, google, yahoo].forEach(el => el?.classList.remove('is-primary'));
                deviceLockBtn.hidden = false;
                deviceLockBtn.classList.add('is-primary');
                if (noPasskeyHint) noPasskeyHint.hidden = true;
                deviceLockProbeDone = true;
                if (deviceLockBtn.dataset.autoStart !== 'false' && !pending && !attemptedPasskey && !nativePluginLocked && !isAutoStartCoolingDown() && !isRateLimited()) {
                    autoStarted = true;
                    autoStartTimer = window.setTimeout(() => {
                        if (!attemptedPasskey && !pending && !nativePluginLocked && !isAutoStartCoolingDown() && !isRateLimited()) {
                            markAutoStartAttempted();
                            deviceLock();
                        }
                    }, AUTO_START_DELAY_MS);
                }
                return;
            }
        } catch {}
        deviceLockProbeDone = true;
        startAutomaticPasskey();
    }

    button?.addEventListener('click', passkey);
    deviceLockBtn?.addEventListener('click', deviceLock);

    // Garante estado limpo ao restaurar a página pelo histórico / BFCache.
    window.addEventListener('pageshow', event => {
        if (event.persisted) {
            activeAttemptId += 1;
            void clearPendingNative();
            resetConfirmationState();
        }
    });
    window.addEventListener('pagehide', () => {
        window.clearTimeout(autoStartTimer);
        window.clearTimeout(redirectTimer);
        window.SgcPasskeys?.cancel?.();
        if (activeAbortController) {
            try { activeAbortController.abort(); } catch {}
            activeAbortController = null;
        }
    });

    if (nativePluginLocked) {
        promoteFallbackOption();
        setStatus(
            google
                ? 'Uma tentativa anterior ficou presa no aplicativo. Toque em Confirmar com Google para entrar agora.'
                : 'Uma tentativa anterior ficou presa no aplicativo. Feche e abra o aplicativo novamente para continuar.',
            'info',
        );
    }

    function startAutomaticPasskey() {
        if (!deviceLockProbeDone || deviceLockAvailable) return;
        if (autoStarted || attemptedPasskey || pending || nativePluginLocked || !button) return;
        if (button.dataset.autoStart === 'false') return;
        if (isDeviceMarkedMissing() && (google || yahoo)) {
            promoteFallbackOption();
            setStatus('Nenhuma passkey encontrada neste aparelho. Confirme com outro método acima e depois ative uma passkey em Segurança e acesso.', 'info');
            return;
        }
        if (isRateLimited()) {
            setStatus('Muitas tentativas em sequência. Aguarde alguns instantes antes de tentar novamente ou confirme com outro método.', 'error');
            return;
        }
        if (isAutoStartCoolingDown()) return;
        if (!nativeAuth()?.passkeySignIn && !window.SgcPasskeys?.isSupported()) return;
        autoStarted = true;
        autoStartTimer = window.setTimeout(() => {
            if (!attemptedPasskey && !pending && !nativePluginLocked && !isAutoStartCoolingDown() && !isRateLimited()) {
                markAutoStartAttempted();
                passkey();
            }
        }, AUTO_START_DELAY_MS);
    }

    window.addEventListener('sgc:passkeys-ready', startAutomaticPasskey, { once: true });
    window.addEventListener('load', startAutomaticPasskey, { once: true });
    initDeviceLock();
})();
