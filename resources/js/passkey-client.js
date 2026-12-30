export const PASSKEY_SUGGESTION_COOLDOWN_MS = 3 * 24 * 60 * 60 * 1000;

export function deviceEnrolledKey(userId) {
    return `sgc.passkey.device.enrolled.v1:${userId || 'guest'}`;
}

export function deviceMissingKey(userId) {
    return `sgc.passkey.device.missing.v1:${userId || 'guest'}`;
}

export function suggestionSnoozeKey(userId) {
    return `sgc.passkey.suggestion.snoozed-until.v1:${userId || 'guest'}`;
}

function safeStorageGet(storage, key) {
    if (!storage || typeof storage.getItem !== 'function') return null;
    try { return storage.getItem(key); } catch { return null; }
}

function safeStorageSet(storage, key, value) {
    if (!storage || typeof storage.setItem !== 'function') return false;
    try { storage.setItem(key, String(value)); return true; } catch { return false; }
}

function safeStorageRemove(storage, key) {
    if (!storage || typeof storage.removeItem !== 'function') return false;
    try { storage.removeItem(key); return true; } catch { return false; }
}

export function markDevicePasskeyEnrolled(storage, userId) {
    safeStorageRemove(storage, deviceMissingKey(userId));
    safeStorageRemove(storage, suggestionSnoozeKey(userId));
    return safeStorageSet(storage, deviceEnrolledKey(userId), '1');
}

export function hasDevicePasskeyEnrolled(storage, userId) {
    return safeStorageGet(storage, deviceEnrolledKey(userId)) === '1';
}

export function markDevicePasskeyMissing(storage, userId) {
    safeStorageRemove(storage, deviceEnrolledKey(userId));
    return safeStorageSet(storage, deviceMissingKey(userId), '1');
}

export function hasDevicePasskeyMissing(storage, userId) {
    return safeStorageGet(storage, deviceMissingKey(userId)) === '1';
}

export function snoozePasskeySuggestion(storage, userId, now = Date.now(), durationMs = PASSKEY_SUGGESTION_COOLDOWN_MS) {
    return safeStorageSet(storage, suggestionSnoozeKey(userId), String(now + durationMs));
}

export function isPasskeySuggestionSnoozed(storage, userId, now = Date.now()) {
    const raw = safeStorageGet(storage, suggestionSnoozeKey(userId));
    if (!raw) return false;
    const until = Number(raw);
    return Number.isFinite(until) && until > now;
}

export function shouldShowHomePasskeySuggestion({
    storage,
    userId,
    hasAccountPasskey = false,
    supported = false,
    now = Date.now(),
} = {}) {
    if (!supported) return false;
    if (isPasskeySuggestionSnoozed(storage, userId, now)) return false;
    if (!hasAccountPasskey) return true;
    return !hasDevicePasskeyEnrolled(storage, userId);
}

function isNativeAndroid() {
    if (typeof window === 'undefined') return false;
    const capacitor = window.Capacitor;
    return Boolean(capacitor?.isNativePlatform?.() && capacitor?.getPlatform?.() === 'android');
}

function nativeAuthPlugin() {
    return isNativeAndroid() ? window.Capacitor?.Plugins?.NativeAuth || null : null;
}

function isRegistrationSupported() {
    if (typeof window === 'undefined') return false;
    if (isNativeAndroid()) {
        return typeof nativeAuthPlugin()?.passkeyCreate === 'function';
    }
    return Boolean(window.isSecureContext && window.SgcPasskeys?.isSupported?.());
}

function friendlyErrorMessage(error, fallback) {
    const code = error?.code || error?.data?.code || '';
    const name = error?.name || '';
    const rawMsg = String(error?.message || '');

    if (code === 'PASSKEY_CREATE_CANCELLED' || code === 'SIGN_IN_CANCELLED' || name === 'UserCancelledError') {
        return 'Criação da passkey cancelada.';
    }
    if (name === 'InvalidStateError' || rawMsg.includes('InvalidStateError')) {
        return 'Já existe uma passkey desta conta cadastrada neste dispositivo.';
    }
    if (name === 'NotAllowedError') {
        return 'Operação cancelada ou não autorizada no dispositivo.';
    }
    if (code === 'PLAY_SERVICES_UNAVAILABLE' || code === 'CREDENTIAL_MANAGER_UNAVAILABLE') {
        return 'O gerenciador de credenciais do aparelho não está disponível agora.';
    }
    if (rawMsg && /not supported/i.test(rawMsg)) {
        return 'Este navegador ou conexão não oferece suporte a passkeys.';
    }
    return rawMsg || fallback;
}

async function readJsonResponse(response) {
    const raw = await response.text();
    if (!raw) return {};
    try { return JSON.parse(raw); } catch { return {}; }
}

function currentCsrf(explicit) {
    return explicit || document.querySelector('meta[name="csrf-token"]')?.content || '';
}

async function invokeNativePasskeyCreate(nativeAuth, requestJson) {
    try {
        return await nativeAuth.passkeyCreate({ requestJson, force: true });
    } catch (error) {
        const code = error?.code || error?.data?.code || '';
        if (code !== 'SIGN_IN_IN_PROGRESS' || typeof nativeAuth.cancelPending !== 'function') {
            throw error;
        }
        await nativeAuth.cancelPending();
        return nativeAuth.passkeyCreate({ requestJson, force: true });
    }
}

async function register({ name, routes, csrfToken = '', userId = null, onCsrfUpdate = null } = {}) {
    if (isNativeAndroid()) {
        const nativeAuth = nativeAuthPlugin();
        if (typeof nativeAuth?.passkeyCreate !== 'function') {
            throw new Error('Atualize o aplicativo Android do Sinorb para criar passkeys neste dispositivo.');
        }

        const headers = {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-SGC-Platform': 'android',
        };

        const optionsResponse = await fetch(routes.options, {
            credentials: 'same-origin',
            cache: 'no-store',
            globalLoader: false,
            headers,
        });
        const optionsPayload = await readJsonResponse(optionsResponse);
        if (!optionsResponse.ok || !optionsPayload?.options?.challenge) {
            throw new Error(optionsPayload?.message || 'Não foi possível iniciar o cadastro da passkey.');
        }

        let created;
        try {
            created = await invokeNativePasskeyCreate(nativeAuth, JSON.stringify(optionsPayload.options));
        } catch (error) {
            const wrapped = new Error(friendlyErrorMessage(error, 'Não foi possível criar a passkey neste aparelho.'));
            wrapped.code = error?.code || error?.data?.code || '';
            throw wrapped;
        }

        const credential = JSON.parse(created.credentialJson);
        const submitResponse = await fetch(routes.submit, {
            method: 'POST',
            credentials: 'same-origin',
            cache: 'no-store',
            globalLoader: false,
            headers: {
                ...headers,
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': currentCsrf(csrfToken),
            },
            body: JSON.stringify({ name, credential }),
        });
        const result = await readJsonResponse(submitResponse);
        if (result?.csrf_token && typeof onCsrfUpdate === 'function') {
            onCsrfUpdate(result.csrf_token);
        }
        if (!submitResponse.ok) {
            throw new Error(result?.message || 'Não foi possível salvar a passkey.');
        }
        markDevicePasskeyEnrolled(window.localStorage, userId);
        return result;
    }

    if (!window.isSecureContext || !window.SgcPasskeys?.isSupported?.()) {
        throw new Error('Este navegador ou conexão não oferece suporte a passkeys.');
    }

    try {
        const result = await window.SgcPasskeys.register({ name, routes });
        if (result?.csrf_token && typeof onCsrfUpdate === 'function') {
            onCsrfUpdate(result.csrf_token);
        }
        markDevicePasskeyEnrolled(window.localStorage, userId);
        return result;
    } catch (error) {
        const wrapped = new Error(friendlyErrorMessage(error, 'Não foi possível criar a passkey.'));
        wrapped.code = error?.code || '';
        wrapped.name = error?.name || 'Error';
        throw wrapped;
    }
}

export function installPasskeyClient() {
    if (typeof window === 'undefined') return;
    window.SgcPasskeyClient = Object.freeze({
        isNativeAndroid,
        isRegistrationSupported,
        register,
        markDeviceEnrolled: (userId) => markDevicePasskeyEnrolled(window.localStorage, userId),
        hasDeviceEnrolled: (userId) => hasDevicePasskeyEnrolled(window.localStorage, userId),
        markDeviceMissing: (userId) => markDevicePasskeyMissing(window.localStorage, userId),
        hasDeviceMissing: (userId) => hasDevicePasskeyMissing(window.localStorage, userId),
        snoozeSuggestion: (userId) => snoozePasskeySuggestion(window.localStorage, userId),
        shouldShowHomeSuggestion: ({ userId, hasAccountPasskey }) => shouldShowHomePasskeySuggestion({
            storage: window.localStorage,
            userId,
            hasAccountPasskey,
            supported: isRegistrationSupported(),
        }),
    });
    window.dispatchEvent(new CustomEvent('sgc:passkey-client-ready'));
}
