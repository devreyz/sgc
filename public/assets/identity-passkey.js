(() => {
    const button = document.getElementById('identity-passkey');
    const google = document.getElementById('identity-google');
    const status = document.getElementById('identity-status');
    if (!status) return;

    const capacitor = window.Capacitor;
    const native = capacitor?.isNativePlatform?.() && capacitor?.getPlatform?.() === 'android'
        ? capacitor.Plugins?.NativeAuth : null;
    const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
    let pending = false;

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

    async function confirm(method) {
        if (pending) return;
        pending = true;
        if (button) button.disabled = true;
        status.hidden = false;
        status.textContent = 'Confirme no seu dispositivo.';
        try {
            const result = await method();
            if (!result.redirect) throw new Error('Não foi possível confirmar o acesso. Tente novamente.');
            const target = new URL(result.redirect, location.origin);
            if (target.origin !== location.origin) throw new Error('Não foi possível abrir o SGC.');
            location.replace(target.href);
        } catch (error) {
            status.textContent = error.message || 'Tente novamente ou use outro método.';
            pending = false;
            if (button) button.disabled = false;
        }
    }

    function passkey() {
        return confirm(async () => {
            const routes = { options: button.dataset.options, submit: button.dataset.submit };
            if (native?.passkeySignIn) {
                const options = await fetch(routes.options, { headers, cache: 'no-store' }).then(json);
                if (!options.options?.challenge) throw new Error('Não foi possível iniciar a passkey. Tente novamente.');
                const assertion = await native.passkeySignIn({ requestJson: JSON.stringify(options.options) });
                return submit(routes.submit, { credential: JSON.parse(assertion.credentialJson) });
            }
            if (!window.SgcPasskeys?.isSupported()) throw new Error('A passkey não está disponível neste dispositivo.');
            return window.SgcPasskeys.verify({ routes });
        });
    }

    google?.addEventListener('click', event => {
        if (!native?.googleSignIn) return;
        event.preventDefault();
        confirm(async () => {
            const { nonce } = await fetch(google.dataset.options, { headers, cache: 'no-store' }).then(json);
            if (!nonce) throw new Error('Não foi possível iniciar a confirmação com Google.');
            const credential = await native.googleSignIn({ nonce });
            return submit(google.dataset.submit, { id_token: credential.idToken });
        });
    });
    button?.addEventListener('click', passkey);
    window.addEventListener('load', () => {
        if (button && (native?.passkeySignIn || window.SgcPasskeys?.isSupported())) passkey();
    }, { once: true });
})();
