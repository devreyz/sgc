import { PushNotifications } from '@capacitor/push-notifications';
import '../css/foreground-notifications.css';
import { activateWithDefaultSound, playSound } from './notification-sounds';
import {
    clearNotificationPromptSnooze,
    isNotificationPromptCoolingDown,
    snoozeNotificationPrompt,
} from './notification-prompt-cooldown';

const config = window.SgcPwaConfig || {};
const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
let deferredInstallPrompt = null;
let nativePushInitialized = false;
let nativeRegistrationTimeout = null;
let nativeTokenBindingPromise = null;
const nativeBindingSessionKey = 'sgc.native.push.bound.auth-session.v3';
const permissionDismissedKey = 'sgc.push.permission.dismissed-session';
const permissionDialog = document.getElementById('pushPermissionDialog');
const deviceSettings = document.querySelector('[data-notification-device-settings]');

function isNativeAndroid() {
    return Boolean(window.Capacitor?.isNativePlatform?.() && window.Capacitor?.getPlatform?.() === 'android');
}

function installationId() {
    const key = 'sgc.native.push.installation.v1';
    let value = localStorage.getItem(key);
    if (value) return value;

    value = window.crypto?.randomUUID?.();
    if (!value) {
        const bytes = window.crypto.getRandomValues(new Uint8Array(16));
        bytes[6] = (bytes[6] & 0x0f) | 0x40;
        bytes[8] = (bytes[8] & 0x3f) | 0x80;
        const hex = [...bytes].map(item => item.toString(16).padStart(2, '0')).join('');
        value = `${hex.slice(0,8)}-${hex.slice(8,12)}-${hex.slice(12,16)}-${hex.slice(16,20)}-${hex.slice(20)}`;
    }
    localStorage.setItem(key, value);
    return value;
}

async function registration() {
    if (!('serviceWorker' in navigator)) return null;
    return navigator.serviceWorker.register('/sw.js', { scope: '/', updateViaCache: 'none' })
        .then(() => navigator.serviceWorker.ready);
}

let workerCheckedAt = 0;
async function checkAppUpdate() {
    if (!navigator.onLine || Date.now() - workerCheckedAt < 10 * 60 * 1000) return;
    workerCheckedAt = Date.now();
    try {
        const worker = await registration();
        await worker?.update();
    } catch {
        workerCheckedAt = 0;
    }
}

async function jsonRequest(url, options = {}) {
    const response = await fetch(url, {
        credentials: 'same-origin',
        headers: {'Accept':'application/json','Content-Type':'application/json','X-Requested-With':'XMLHttpRequest',...(csrf ? {'X-CSRF-TOKEN':csrf} : {})},
        globalLoader: false,
        ...options,
    });
    if (!response.ok) throw new Error('request_failed');
    return response.json();
}

async function nativeDeviceContext() {
    try {
        const context = await window.Capacitor?.Plugins?.NativeAuth?.getDiagnosticsContext?.();
        return {
            device_name: context?.device || null,
            app_version: context?.appVersion || null,
            os_version: context?.androidVersion || null,
        };
    } catch (_) {
        return {};
    }
}

async function bindNativeToken(token) {
    if (!config.nativePushStoreUrl || !token) return;
    if (nativeTokenBindingPromise) return nativeTokenBindingPromise;

    nativeTokenBindingPromise = (async () => {
        await jsonRequest(config.nativePushStoreUrl, {
            method: 'POST',
            body: JSON.stringify({ token, installation_id: installationId(), ...(await nativeDeviceContext()) }),
        });
        if (config.nativePushBindingScope) {
            sessionStorage.setItem(nativeBindingSessionKey, config.nativePushBindingScope);
        }
        window.dispatchEvent(new CustomEvent('sgc:native-push-bound'));
    })();

    try {
        return await nativeTokenBindingPromise;
    } finally {
        nativeTokenBindingPromise = null;
    }
}

function nativeTokenAlreadyBoundForSession() {
    return Boolean(
        config.nativePushBindingScope
        && sessionStorage.getItem(nativeBindingSessionKey) === config.nativePushBindingScope
    );
}

function safeNativeNotificationRoute(value) {
    if (typeof value !== 'string' || !/^\/[A-Za-z0-9_-]+\/notifications\/[0-9a-f-]{36}\/open$/i.test(value)) return null;
    const target = new URL(value, window.location.origin);
    return target.origin === window.location.origin ? target.href : null;
}

const noticeQueue = [];
const noticeHistoryKey = config.nativePushBindingScope && `sgc.foreground-notices.${config.nativePushBindingScope}`;
const seenNotices = new Set();
let noticeVisible = false;
try {
    const saved = noticeHistoryKey && JSON.parse(sessionStorage.getItem(noticeHistoryKey) || '[]');
    if (Array.isArray(saved)) saved.slice(-100).forEach(id => seenNotices.add(id));
} catch {}

function showForegroundNotification(notification, destination) {
    const id = notification.data?.notification_id || destination?.split('/').at(-2) || notification.id;
    if (id && (seenNotices.has(id) || noticeQueue.some(notice => notice.id === id))) return;
    if (noticeQueue.length >= 20) return;
    noticeQueue.push({ id, notification, destination });
    showNextNotice();
}

function showNextNotice() {
    if (noticeVisible || document.hidden || !noticeQueue.length) return;
    const { id, notification, destination } = noticeQueue.shift();
    if (id) seenNotices.add(id);
    if (seenNotices.size > 100) seenNotices.delete(seenNotices.values().next().value);
    try {
        if (noticeHistoryKey) sessionStorage.setItem(noticeHistoryKey, JSON.stringify([...seenNotices]));
    } catch {}
    noticeVisible = true;

    let region = document.getElementById('sgc-foreground-notices');
    if (!region) {
        region = document.createElement('section');
        region.id = 'sgc-foreground-notices';
        region.setAttribute('aria-label', 'Novas notificações');
        region.setAttribute('aria-live', 'polite');
        document.body.append(region);
    }
    const banner = document.createElement('article');
    banner.className = 'sgc-foreground-notice';
    banner.innerHTML = `
        <span class="sgc-notice-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
        <div class="sgc-notice-message"><strong></strong><span></span></div>
        <button class="sgc-notice-close" type="button" aria-label="Fechar notificação"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="m6 6 12 12M18 6 6 18" stroke-linecap="round"/></svg></button>`;
    const type = notification.data?.event_type || notification.event_type || 'notification';
    const tones = {
        payment: 'M12 6v12m4-9H9a2 2 0 0 0 0 4h6a2 2 0 0 1 0 4H8',
        warning: 'M12 4 2 21h20L12 4zm0 6v4m0 3h.01',
        delivery: 'm3 7 9-4 9 4v10l-9 4-9-4V7zm0 0 9 4 9-4m-9 4v10',
        message: 'M4 5h16v11H9l-5 4V5zm4 4h8m-8 3h5',
        reminder: 'M12 7v5l3 2M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
    };
    if (Object.hasOwn(tones, type)) banner.querySelector('.sgc-notice-icon path').setAttribute('d', tones[type]);
    if (type === 'warning') banner.dataset.tone = 'warning';
    banner.querySelector('strong').textContent = notification.title || 'Nova notificação';
    const message = banner.querySelector('.sgc-notice-message');
    message.querySelector('span').textContent = notification.body || 'Há uma nova atualização no SGC.';
    if (destination) {
        const link = document.createElement('a');
        link.href = destination;
        link.className = message.className;
        link.append(...message.childNodes);
        message.replaceWith(link);
    }

    let timer;
    let gesture;
    let suppressClick = false;
    const pause = () => window.clearTimeout(timer);
    const resume = () => {
        pause();
        if (!gesture && !banner.matches(':hover, :focus-within')) timer = window.setTimeout(dismiss, 10000);
    };
    function dismiss() {
        if (!banner.isConnected) return;
        pause();
        banner.remove();
        noticeVisible = false;
        showNextNotice();
    }
    banner.querySelector('button').addEventListener('click', dismiss);
    banner.addEventListener('keydown', event => {
        if (event.key === 'Escape') dismiss();
    });
    banner.addEventListener('mouseenter', pause);
    banner.addEventListener('mouseleave', resume);
    banner.addEventListener('focusin', pause);
    banner.addEventListener('focusout', () => window.setTimeout(resume, 0));
    banner.addEventListener('click', event => {
        if (suppressClick) { event.preventDefault(); event.stopImmediatePropagation(); }
    }, true);
    banner.addEventListener('pointerdown', event => {
        if (!event.isPrimary || event.button !== 0 || event.target.closest('button')) return;
        gesture = { id: event.pointerId, x: event.clientX, y: event.clientY, dx: 0, dy: 0, dragging: false };
        suppressClick = false;
        pause();
    });
    banner.addEventListener('pointermove', event => {
        if (event.pointerId !== gesture?.id) return;
        gesture.dx = event.clientX - gesture.x;
        gesture.dy = Math.min(0, event.clientY - gesture.y);
        if (!gesture.dragging && Math.max(Math.abs(gesture.dx), -gesture.dy) < 9) return;
        gesture.dragging = true;
        banner.setPointerCapture(event.pointerId);
        const horizontal = Math.abs(gesture.dx) >= -gesture.dy;
        banner.style.transform = `translate(${horizontal ? gesture.dx : 0}px, ${horizontal ? 0 : gesture.dy}px)`;
        banner.style.opacity = String(Math.max(.25, 1 - Math.max(Math.abs(gesture.dx), -gesture.dy) / 190));
    });
    function finishGesture(event) {
        if (event.pointerId !== gesture?.id) return;
        const moved = gesture;
        gesture = null;
        if (event.type === 'pointerup' && (Math.abs(moved.dx) >= 68 || moved.dy <= -45)) {
            dismiss();
            return;
        }
        suppressClick = moved.dragging;
        banner.style.transform = '';
        banner.style.opacity = '';
        window.setTimeout(() => { suppressClick = false; }, 0);
        resume();
    }
    banner.addEventListener('pointerup', finishGesture);
    banner.addEventListener('pointercancel', finishGesture);
    banner.addEventListener('pointerleave', event => { if (!gesture?.dragging) finishGesture(event); });
    region.append(banner);
    resume();
    void playSound(type);
}

document.addEventListener('visibilitychange', showNextNotice);

async function registerNativePush() {
    await PushNotifications.register();

    // Em reinstalações o evento `registration` pode chegar antes de a página
    // autenticada terminar de carregar. Consulte também o token atual uma vez
    // por abertura/sessão autenticada e refaça o vínculo com o Laravel.
    try {
        const current = await window.Capacitor?.Plugins?.NativeAuth?.getFcmToken?.();
        if (current?.token) await bindNativeToken(current.token);
    } catch (error) {
        window.SgcDiagnostics?.report({
            category:'push', stage:'token_reconciliation', message:error?.message || 'fcm_token_reconciliation_failed'
        });
    }
}

function canOfferPermissionOnEntry() {
    if (permissionDialog?.dataset.pushPermissionEntry !== 'true') return false;
    try {
        if (sessionStorage.getItem(permissionDismissedKey) === config.nativePushBindingScope) return false;
    } catch {}
    try {
        if (isNotificationPromptCoolingDown(localStorage, config.nativePushBindingScope)) return false;
    } catch {}
    return true;
}

function showPermissionPrompt({ enable, disable, blocked = false, description, errorMessage, manual = false } = {}) {
    if (!permissionDialog || permissionDialog.open || typeof permissionDialog.showModal !== 'function') return;
    const activate = permissionDialog.querySelector('[data-push-permission-activate]');
    const later = permissionDialog.querySelector('[data-push-permission-later]');
    const feedback = permissionDialog.querySelector('[data-push-permission-feedback]');
    permissionDialog.querySelector('#pushPermissionTitle').textContent = manual ? 'Neste dispositivo' : 'Ativar notificações';
    const details = permissionDialog.querySelector('#pushPermissionDescription');
    const soundNotice = 'Os sons dos avisos vêm ativados por padrão com o SGC aberto. Você pode silenciá-los nas preferências do dispositivo.';
    details.textContent = enable && !disable && !blocked ? `${description} ${soundNotice}` : description || '';
    details.hidden = !description;
    feedback.hidden = true;
    activate.textContent = disable ? 'Desativar' : 'Ativar';
    activate.hidden = blocked || !enable;
    activate.disabled = false;
    later.textContent = manual ? 'Fechar' : 'Agora não';
    later.disabled = false;
    let activated = false;
    later.onclick = () => permissionDialog.close();
    permissionDialog.oncancel = event => { if (later.disabled) event.preventDefault(); };
    permissionDialog.onclose = () => {
        try { sessionStorage.setItem(permissionDismissedKey, config.nativePushBindingScope); } catch {}
        if (!manual && !activated) {
            try { snoozeNotificationPrompt(localStorage, config.nativePushBindingScope); } catch {}
        }
    };
    activate.onclick = async () => {
        activate.disabled = true;
        later.disabled = true;
        feedback.hidden = true;
        try {
            if (disable) await disable();
            else {
                await activateWithDefaultSound(enable);
                activated = true;
                try { clearNotificationPromptSnooze(localStorage, config.nativePushBindingScope); } catch {}
            }
            permissionDialog.close();
        } catch (error) {
            activate.disabled = false;
            later.disabled = false;
            feedback.textContent = error.message === 'permission_denied' ? errorMessage : 'Não foi possível atualizar os avisos. Tente novamente.';
            feedback.hidden = false;
        }
    };
    permissionDialog.showModal();
}

if (deviceSettings && permissionDialog && typeof permissionDialog.showModal === 'function') {
    deviceSettings.hidden = !!permissionDialog.querySelector('[data-notification-sounds]')?.hidden;
    deviceSettings.onclick = () => showPermissionPrompt({ manual: true });
}

async function initializeNativePush() {
    if (nativePushInitialized || !config.nativePushStoreUrl) return;
    nativePushInitialized = true;

    // Uma navegação completa recria este módulo. Remova callbacks da página
    // anterior sem repetir o registro remoto do token.
    try { await PushNotifications.removeAllListeners(); } catch (_) {}

    await PushNotifications.addListener('registration', event => {
        if (nativeRegistrationTimeout) window.clearTimeout(nativeRegistrationTimeout);
        bindNativeToken(event.value).catch(error => window.SgcDiagnostics?.report({
            category:'push', stage:'token_binding', message:error?.message || 'push_binding_failed'
        }));
    });
    await PushNotifications.addListener('registrationError', error => window.SgcDiagnostics?.report({
        category:'push', stage:'native_registration', message:error?.error || 'push_registration_failed'
    }));
    await PushNotifications.addListener('pushNotificationReceived', notification => {
        showForegroundNotification(notification, safeNativeNotificationRoute(notification.data?.route));
        refreshUnreadCount();
    });
    await PushNotifications.addListener('pushNotificationActionPerformed', action => {
        const route = safeNativeNotificationRoute(action.notification?.data?.route);
        if (route) window.location.assign(route);
    });

    const permission = await PushNotifications.checkPermissions();
    if (permission.receive === 'granted') {
        if (nativeTokenAlreadyBoundForSession()) return;
        nativeRegistrationTimeout = window.setTimeout(() => window.SgcDiagnostics?.report({
            category:'push', stage:'token_timeout', message:'fcm_registration_token_not_received'
        }), 15000);
        await registerNativePush();
    }
    else if (canOfferPermissionOnEntry() && ['prompt', 'prompt-with-rationale'].includes(permission.receive)) {
        showPermissionPrompt({
            description: 'Receba comunicados e lembretes do SGC neste aparelho, mesmo com o app fechado.',
            errorMessage: 'Para receber avisos, permita as notificações do SGC nas configurações do aparelho.',
            enable: async () => {
                if ((await PushNotifications.requestPermissions()).receive !== 'granted') throw new Error('permission_denied');
                await registerNativePush();
            },
        });
    }
}

async function revokeNativePush() {
    try {
        if (config.nativePushDestroyUrl) {
            await jsonRequest(config.nativePushDestroyUrl, {
                method:'DELETE', body:JSON.stringify({ installation_id:installationId() })
            });
        }
    } finally {
        sessionStorage.removeItem(nativeBindingSessionKey);
        try { await PushNotifications.unregister(); } catch (_) {}
    }
}

window.SgcNativePush = Object.freeze({ revoke: revokeNativePush });

let unreadRefresh = false;
async function refreshUnreadCount() {
    if (!config.unreadCountUrl) return;
    if (document.hidden || unreadRefresh) return;
    unreadRefresh = true;
    try {
        const url = new URL(config.unreadCountUrl, window.location.origin);
        if (config.foregroundSince && document.hasFocus()) {
            url.searchParams.set('since', config.foregroundSince);
        }
        const { count, recent } = await jsonRequest(url, { cache: 'no-store' });
        document.querySelectorAll('[data-notification-count]').forEach(badge => {
            badge.textContent = count > 99 ? '99+' : String(count);
            badge.hidden = count < 1;
        });
        if (!document.hidden && document.hasFocus()) {
            for (const notification of recent || []) showForegroundNotification(notification, safeNativeNotificationRoute(notification.route));
        }
    } catch (_) {
        // The central remains available on the next successful refresh.
    } finally {
        unreadRefresh = false;
    }
}

async function bindBrowserPush() {
    if (!permissionDialog || !config.browserPushStatusUrl || !window.isSecureContext
        || !('PushManager' in window) || !('Notification' in window)) return;
    if (!deviceSettings && (!canOfferPermissionOnEntry() || Notification.permission === 'denied')) return;
    try {
        const [worker, server] = await Promise.all([registration(), jsonRequest(config.browserPushStatusUrl, { cache: 'no-store' })]);
        if (!server.configured || !server.schema_ready || !worker?.pushManager) return;
        const encoded = server.public_key.replace(/-/g, '+').replace(/_/g, '/');
        const key = Uint8Array.from(atob(encoded), char => char.charCodeAt(0));
        let subscription = await worker.pushManager.getSubscription();
        function matchesKey() {
            const currentKey = subscription?.options.applicationServerKey;
            if (!currentKey || currentKey.byteLength !== key.length) return false;
            const bytes = new Uint8Array(currentKey);
            return key.every((value, index) => bytes[index] === value);
        }
        let active = false;
        if (matchesKey() && Notification.permission === 'granted') {
            const hash = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(subscription.endpoint));
            const endpointHash = [...new Uint8Array(hash)].map(byte => byte.toString(16).padStart(2, '0')).join('');
            active = server.session_endpoint_hashes.includes(endpointHash);
        }
        async function enable() {
            const permission = Notification.permission === 'default'
                ? await Notification.requestPermission()
                : Notification.permission;
            if (permission !== 'granted') throw new Error('permission_denied');
            if (subscription && !matchesKey()) {
                await subscription.unsubscribe();
                subscription = null;
            }
            subscription ??= await worker.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key });
            await jsonRequest(config.browserPushStoreUrl, { method: 'POST', body: JSON.stringify(subscription.toJSON()) });
            active = true;
        }
        async function disable() {
            await jsonRequest(config.browserPushStoreUrl, { method: 'DELETE', body: JSON.stringify({ endpoint: subscription.endpoint }) });
            active = false;
            try {
                await subscription.unsubscribe();
                subscription = null;
            } catch { /* The server binding has already been removed. */ }
        }
        function openSettings(manual = false) {
            const blocked = Notification.permission === 'denied';
            showPermissionPrompt({
                enable,
                disable: active ? disable : null,
                blocked,
                manual,
                description: blocked ? 'A permissão está bloqueada. Você pode alterá-la nas configurações do site no navegador.'
                    : active ? 'Os avisos do SGC estão ativos neste navegador.'
                    : 'Receba comunicados e lembretes do SGC neste navegador, mesmo com o site fechado.',
                errorMessage: 'Para receber avisos, permita as notificações do SGC nas configurações do navegador.',
            });
        }
        if (deviceSettings) {
            deviceSettings.hidden = false;
            deviceSettings.onclick = () => openSettings(true);
        }
        if (!active && Notification.permission !== 'denied' && canOfferPermissionOnEntry()) openSettings();
    } catch (error) {
        window.SgcDiagnostics?.report({ category:'push', stage:'browser_initialization', message:error?.message || 'push_initialization_failed' });
    }
}

window.addEventListener('beforeinstallprompt', event => {
    event.preventDefault();
    deferredInstallPrompt = event;
    document.querySelectorAll('[data-pwa-install]').forEach(button => button.hidden = false);
});

window.addEventListener('appinstalled', () => {
    deferredInstallPrompt = null;
    document.querySelectorAll('[data-pwa-install]').forEach(button => button.hidden = true);
});

document.addEventListener('click', async event => {
    const button = event.target.closest('[data-pwa-install]');
    if (!button || !deferredInstallPrompt) return;
    await deferredInstallPrompt.prompt();
    deferredInstallPrompt = null;
    button.hidden = true;
});

window.addEventListener('notifications:changed', refreshUnreadCount);
document.addEventListener('visibilitychange', () => { if (!document.hidden) refreshUnreadCount(); });
if (config.unreadCountUrl) {
    window.addEventListener('focus', refreshUnreadCount);
    window.setInterval(refreshUnreadCount, 20000);
}

if (isNativeAndroid()) initializeNativePush().catch(error => window.SgcDiagnostics?.report({
    category:'push', stage:'initialization', message:error?.message || 'push_initialization_failed'
}));
else {
    bindBrowserPush();
    navigator.serviceWorker?.addEventListener('message', event => {
        if (event.data?.type === 'SGC_NOTIFICATION') refreshUnreadCount();
    });
    checkAppUpdate();
    window.addEventListener('online', checkAppUpdate);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) checkAppUpdate();
    });
    setInterval(checkAppUpdate, 10 * 60 * 1000);
}
refreshUnreadCount();
