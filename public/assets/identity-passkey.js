(() => {
    const button = document.getElementById('identity-passkey');
    const status = document.getElementById('identity-status');
    if (!button || !status) return;

    const routes = { options: button.dataset.options, submit: button.dataset.submit };
    const capacitor = window.Capacitor;
    const native = capacitor?.isNativePlatform?.() && capacitor?.getPlatform?.() === 'android'
        ? capacitor.Plugins?.NativeAuth : null;
    const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

    async function json(response) {
        if (response.redirected || response.status === 401 || response.status === 419) {
            throw new Error('Sua sessão mudou. Atualize a página e tente novamente.');
        }
        const result = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(result.message || 'Não foi possível confirmar sua identidade.');
        return result;
    }

    async function confirm() {
        if (button.disabled) return;
        button.disabled = true;
        status.hidden = false;
        status.textContent = 'Confirme no seu dispositivo.';
        try {
            let result;
            if (native?.passkeySignIn) {
                const options = await fetch(routes.options, { headers, cache: 'no-store' }).then(json);
                if (!options.options?.challenge) throw new Error('Não foi possível iniciar a passkey. Tente novamente.');
                const assertion = await native.passkeySignIn({ requestJson: JSON.stringify(options.options) });
                result = await fetch(routes.submit, {
                    method: 'POST',
                    headers: { ...headers, 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                    body: JSON.stringify({ credential: JSON.parse(assertion.credentialJson) }),
                }).then(json);
            } else {
                if (!window.SgcPasskeys?.isSupported()) throw new Error('A passkey não está disponível neste dispositivo.');
                result = await window.SgcPasskeys.verify({ routes });
            }

            if (!result.redirect) throw new Error('Não foi possível confirmar o acesso. Tente novamente.');
            const target = new URL(result.redirect, location.origin);
            if (target.origin !== location.origin) throw new Error('Não foi possível abrir o SGC.');
            location.replace(target.href);
        } catch (error) {
            status.textContent = error.message || 'Tente novamente ou use outro método.';
            button.disabled = false;
        }
    }

    button.addEventListener('click', confirm);
    window.addEventListener('load', () => {
        if (native?.passkeySignIn || window.SgcPasskeys?.isSupported()) confirm();
    }, { once: true });
})();
