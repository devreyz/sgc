(() => {
    const button = document.getElementById('identity-passkey');
    const google = document.getElementById('identity-google');
    const status = document.getElementById('identity-status');
    const progress = document.getElementById('identity-passkey-progress');
    const progressMessage = document.getElementById('identity-progress-message');
    if (!status) return;

    function nativeAuth() {
        const capacitor = window.Capacitor;
        return capacitor?.isNativePlatform?.() && capacitor?.getPlatform?.() === 'android'
            ? capacitor.Plugins?.NativeAuth : null;
    }
    const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
    let pending = false;
    let autoStarted = false;
    let attemptedPasskey = false;

    function passkeyStage(message) {
        if (progressMessage) progressMessage.textContent = message;
        status.textContent = message;
    }

    async function json(response) {
        if (response.redirected || response.status === 401 || response.status === 419) {
            throw new Error('Sua sessão mudou. Atualize a página e tente novamente.');
        }
        const result = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(result.message || 'Não foi possível confirmar sua identidade.');
        return result;
    }

    function submit(url, body) {
        return fetch(url, {
            method: 'POST', cache: 'no-store',
            headers: { ...headers, 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
            body: JSON.stringify(body),
        }).then(json);
    }

    async function confirm(method, withPasskey = false) {
        if (pending) return;
        pending = true;
        if (button) button.disabled = true;
        status.hidden = false;
        status.textContent = 'Confirme no seu dispositivo.';
        try {
            if (withPasskey) {
                passkeyStage('Preparando a confirmação no seu dispositivo…');
                progress?.showModal?.();
                // Dê ao navegador uma oportunidade de pintar antes de abrir o diálogo do sistema.
                await new Promise(resolve => {
                    const limit = setTimeout(resolve, 100);
                    requestAnimationFrame(() => requestAnimationFrame(() => {
                        clearTimeout(limit);
                        resolve();
                    }));
                });
            }
            const result = await method();
            if (!result.redirect) throw new Error('Não foi possível confirmar o acesso. Tente novamente.');
            const target = new URL(result.redirect, location.origin);
            if (target.origin !== location.origin) throw new Error('Não foi possível abrir o Sinorb.');
            if (withPasskey) passkeyStage('Identidade confirmada. Abrindo o Sinorb…');
            location.replace(target.href);
        } catch (error) {
            if (progress?.open) progress.close();
            status.textContent = error.message || 'Tente novamente ou use outro método.';
            pending = false;
            if (button) button.disabled = false;
        }
    }

    function passkey() {
        attemptedPasskey = true;
        return confirm(async () => {
            const routes = { options: button.dataset.options, submit: button.dataset.submit };
            const native = nativeAuth();
            if (native?.passkeySignIn) {
                const options = await fetch(routes.options, { headers, cache: 'no-store' }).then(json);
                if (!options.options?.challenge) throw new Error('Não foi possível iniciar a passkey. Tente novamente.');
                passkeyStage('Siga o pedido de biometria ou PIN quando ele aparecer.');
                const assertion = await native.passkeySignIn({ requestJson: JSON.stringify(options.options) });
                passkeyStage('Validando a confirmação…');
                return submit(routes.submit, { credential: JSON.parse(assertion.credentialJson) });
            }
            if (!window.SgcPasskeys?.isSupported()) throw new Error('A passkey não está disponível neste dispositivo.');
            passkeyStage('Siga o pedido de biometria ou PIN quando ele aparecer.');
            return window.SgcPasskeys.verify({ routes });
        }, true);
    }

    google?.addEventListener('click', event => {
        const native = nativeAuth();
        if (pending || !native?.googleSignIn) return;
        event.preventDefault();
        confirm(async () => {
            const { nonce } = await fetch(google.dataset.options, { headers, cache: 'no-store' }).then(json);
            if (!nonce) throw new Error('Não foi possível iniciar a confirmação com Google.');
            const credential = await native.googleSignIn({ nonce });
            return submit(google.dataset.submit, { id_token: credential.idToken });
        });
    });
    button?.addEventListener('click', passkey);
    function startAutomaticPasskey() {
        if (autoStarted || attemptedPasskey || pending || !button) return;
        if (!nativeAuth()?.passkeySignIn && !window.SgcPasskeys?.isSupported()) return;
        autoStarted = true;
        passkey();
    }
    window.addEventListener('sgc:passkeys-ready', startAutomaticPasskey, { once: true });
    window.addEventListener('load', startAutomaticPasskey, { once: true });
    startAutomaticPasskey();
})();
