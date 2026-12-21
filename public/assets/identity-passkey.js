(() => {
    const button = document.getElementById('identity-passkey');
    const google = document.getElementById('identity-google');
    const status = document.getElementById('identity-status');
    const statusText = document.getElementById('identity-status-text') || status;
    const progress = document.getElementById('identity-passkey-progress');
    const progressTitle = document.getElementById('identity-progress-title');
    const progressMessage = document.getElementById('identity-progress-message');
    const progressSteps = progress ? Array.from(progress.querySelectorAll('[data-identity-step]')) : [];
    const optionsGroup = document.querySelector('.campo-auth-options');
    if (!status) return;

    const FETCH_TIMEOUT_MS = 20000;
    const AUTO_START_DELAY_MS = 220;
    const SUCCESS_DELAY_MS = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ? 40 : 520;
    const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

    let pending = false;
    let autoStarted = false;
    let attemptedPasskey = false;
    let activeAttemptId = 0;
    let activeAbortController = null;
    let suppressDialogCloseCancel = false;
    let redirectTimer = null;
    let autoStartTimer = null;

    function nativeAuth() {
        const capacitor = window.Capacitor;
        return capacitor?.isNativePlatform?.() && capacitor?.getPlatform?.() === 'android'
            ? capacitor.Plugins?.NativeAuth : null;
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
            // Force replay of subtle error animation on consecutive errors.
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
        [button, google].forEach(element => {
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

    function clearPendingNative() {
        const native = nativeAuth();
        if (native?.cancelPending) {
            Promise.resolve(native.cancelPending()).catch(() => {});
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
        clearPendingNative();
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
                error.code = result.code || null;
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
        const code = error?.code || error?.data?.code || '';
        const name = error?.name || '';
        if (navigator.onLine === false) {
            return { message: 'Sem conexão com a internet. Conecte-se e tente novamente.', type: 'error' };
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
            return { message: 'Nenhuma passkey está disponível para o Sinorb neste dispositivo. Use outro método.', type: 'error' };
        }
        if (code === 'SIGN_IN_IN_PROGRESS') {
            return { message: 'Uma tentativa anterior ainda estava sendo finalizada. Ela foi limpa — toque para tentar novamente.', type: 'info' };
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

            if (withPasskey) {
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
            const errorCode = error?.code || error?.data?.code || '';
            if (errorCode === 'SIGN_IN_IN_PROGRESS') {
                clearPendingNative();
            }
            const described = describeError(error);
            resetConfirmationState(described.message, described.type);
        }
    }

    function passkey() {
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
                const assertion = await native.passkeySignIn({ requestJson: JSON.stringify(options.options) });
                if (attemptId !== activeAttemptId) return null;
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
        const native = nativeAuth();
        if (!native?.googleSignIn) {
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
            const credential = await native.googleSignIn({ nonce });
            if (attemptId !== activeAttemptId) return null;
            setStatus('Validando sua conta Google…', 'info');
            return submit(google.dataset.submit, { id_token: credential.idToken });
        }, { trigger: google });
    });

    button?.addEventListener('click', passkey);

    // Garante estado limpo ao restaurar a página pelo histórico / BFCache.
    window.addEventListener('pageshow', event => {
        if (event.persisted) {
            activeAttemptId += 1;
            clearPendingNative();
            resetConfirmationState();
        }
    });
    window.addEventListener('pagehide', () => {
        window.clearTimeout(autoStartTimer);
        window.clearTimeout(redirectTimer);
        if (activeAbortController) {
            try { activeAbortController.abort(); } catch {}
            activeAbortController = null;
        }
    });

    function startAutomaticPasskey() {
        if (autoStarted || attemptedPasskey || pending || !button) return;
        if (button.dataset.autoStart === 'false') return;
        if (!nativeAuth()?.passkeySignIn && !window.SgcPasskeys?.isSupported()) return;
        autoStarted = true;
        autoStartTimer = window.setTimeout(() => {
            if (!attemptedPasskey && !pending) passkey();
        }, AUTO_START_DELAY_MS);
    }

    window.addEventListener('sgc:passkeys-ready', startAutomaticPasskey, { once: true });
    window.addEventListener('load', startAutomaticPasskey, { once: true });
    startAutomaticPasskey();
})();
