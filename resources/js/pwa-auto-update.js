/**
 * Sinorb PWA — Atualização Automática (estilo Painel Hostinger)
 * Detecta novas publicações automaticamente via /app/version + Service Worker + falhas de chunk Vite,
 * limpa caches estáticos obsoletos (preservando IndexedDB/offline do prestador) e recarrega com segurança.
 */

export const UPDATE_CHECK_INTERVAL_MS = 90 * 1000;
export const UPDATE_FOCUS_MIN_INTERVAL_MS = 45 * 1000;
export const UPDATE_COUNTDOWN_MS = 3000;
export const UPDATE_LOOP_COOLDOWN_MS = 60 * 1000;
export const UPDATE_RELOAD_KEY = 'sgc.pwa.last_reload_build';
export const UPDATE_CHANNEL_NAME = 'sgc-pwa-update';

export function hasNewBuild(currentBuild, remoteBuild) {
    const cur = typeof currentBuild === 'string' ? currentBuild.trim() : '';
    const rem = typeof remoteBuild === 'string' ? remoteBuild.trim() : '';
    if (!cur || !rem) return false;
    return cur !== rem;
}

export function shouldCheckNow({
    online = true,
    hidden = false,
    lastCheckedAt = 0,
    now = Date.now(),
    minIntervalMs = UPDATE_FOCUS_MIN_INTERVAL_MS,
} = {}) {
    if (!online || hidden) return false;
    if (!Number.isFinite(lastCheckedAt) || lastCheckedAt <= 0) return true;
    return (now - lastCheckedAt) >= minIntervalMs;
}

export function isAuthFlowPath(pathname) {
    return /^(?:\/identity(?:\/|$)|\/login(?:\/|$)|\/auth\/|\/acesso\/)/i.test(String(pathname || ''));
}

export function isLoopGuarded(lastReloadRecord, targetBuild, now = Date.now(), cooldownMs = UPDATE_LOOP_COOLDOWN_MS) {
    if (!lastReloadRecord || typeof lastReloadRecord !== 'object') return false;
    const build = typeof targetBuild === 'string' ? targetBuild.trim() : '';
    if (!build || lastReloadRecord.build !== build) return false;
    const at = Number(lastReloadRecord.at) || 0;
    return at > 0 && (now - at) < cooldownMs;
}

export function buildCacheBustUrl(currentHref, buildId) {
    const url = new URL(currentHref);
    const token = String(buildId || Date.now()).replace(/[^A-Za-z0-9._-]/g, '').slice(0, 48);
    url.searchParams.set('_app_v', token || String(Date.now()));
    return url.toString();
}

function stripCacheBustParam() {
    try {
        const url = new URL(window.location.href);
        if (!url.searchParams.has('_app_v')) return;
        url.searchParams.delete('_app_v');
        window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash);
    } catch {}
}

function readReloadRecord() {
    try {
        const raw = window.sessionStorage.getItem(UPDATE_RELOAD_KEY);
        return raw ? JSON.parse(raw) : null;
    } catch {
        return null;
    }
}

function writeReloadRecord(build) {
    try {
        window.sessionStorage.setItem(UPDATE_RELOAD_KEY, JSON.stringify({
            build: String(build || ''),
            at: Date.now(),
        }));
    } catch {}
}

export function installPwaAutoUpdater() {
    if (typeof window === 'undefined' || typeof document === 'undefined') return null;
    if (window.SgcAppUpdater) return window.SgcAppUpdater;

    stripCacheBustParam();

    const pwaConfig = window.SgcPwaConfig || {};
    const currentBuild = String(
        document.querySelector('meta[name="app-build"]')?.content
        || pwaConfig.buildId
        || ''
    ).trim();
    const versionUrl = String(pwaConfig.versionUrl || '/app/version');
    const isNativeAndroid = Boolean(
        window.Capacitor?.isNativePlatform?.() && window.Capacitor?.getPlatform?.() === 'android'
    );

    let lastCheckedAt = 0;
    let checkingPromise = null;
    let swRegistration = null;
    let pendingBuild = '';
    let pendingSwHash = '';
    let currentSwHash = '';
    let postponed = false;
    let applying = false;
    let countdownTimer = null;
    let idleRetryTimer = null;
    let bannerEl = null;
    let channel = null;

    try {
        if (typeof window.BroadcastChannel === 'function') {
            channel = new window.BroadcastChannel(UPDATE_CHANNEL_NAME);
        }
    } catch {}

    // Rastreia formulários editados para nunca interromper o preenchimento do usuário.
    const markDirty = (event) => {
        const target = event.target;
        if (!target || !target.form || target.matches?.('[data-sgc-ignore-dirty]')) return;
        const type = String(target.type || '').toLowerCase();
        if (type === 'search' || type === 'hidden' || type === 'submit' || type === 'button') return;
        target.form.dataset.sgcDirty = '1';
    };
    const clearDirty = (event) => {
        const form = event.target;
        if (form?.dataset) delete form.dataset.sgcDirty;
    };
    document.addEventListener('input', markDirty, true);
    document.addEventListener('change', markDirty, true);
    document.addEventListener('submit', clearDirty, true);
    document.addEventListener('reset', clearDirty, true);

    function isUserBusy() {
        if (isAuthFlowPath(window.location.pathname)) return true;
        if (document.querySelector('[data-busy="true"], [aria-busy="true"]')) return true;
        if (document.querySelector('form[aria-busy="true"]')) return true;
        if (document.querySelector('form[data-sgc-dirty="1"]')) return true;
        if (document.querySelector('.campo-overlay.is-open, dialog[open]')) return true;
        if (window.SgcKeyboard?.mobile?.visible) return true;
        const active = document.activeElement;
        if (active && (
            active.isContentEditable
            || (['INPUT', 'TEXTAREA', 'SELECT'].includes(active.tagName)
                && !['search', 'button', 'submit', 'checkbox', 'radio'].includes(String(active.type || '').toLowerCase()))
        )) {
            return true;
        }
        return false;
    }

    function sendSwMessage(message) {
        try {
            navigator.serviceWorker?.controller?.postMessage(message);
            swRegistration?.waiting?.postMessage(message);
            swRegistration?.active?.postMessage(message);
        } catch {}
    }

    function clearTimers() {
        if (countdownTimer) {
            window.clearTimeout(countdownTimer);
            countdownTimer = null;
        }
        if (idleRetryTimer) {
            window.clearInterval(idleRetryTimer);
            idleRetryTimer = null;
        }
    }

    function dismissBanner() {
        if (!bannerEl) return;
        bannerEl.classList.add('is-leaving');
        const el = bannerEl;
        bannerEl = null;
        window.setTimeout(() => el.remove(), 190);
    }

    function ensureBanner() {
        if (bannerEl?.isConnected) return bannerEl;
        const el = document.createElement('aside');
        el.className = 'sgc-update-banner';
        el.setAttribute('role', 'status');
        el.setAttribute('aria-live', 'polite');
        el.innerHTML = `
            <span class="sgc-update-banner__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 12a9 9 0 1 1-2.64-6.36"/>
                    <polyline points="21 3 21 9 15 9"/>
                </svg>
            </span>
            <div class="sgc-update-banner__copy">
                <strong data-sgc-update-title>Nova versão disponível</strong>
                <span data-sgc-update-desc>Atualizando automaticamente em instantes…</span>
            </div>
            <div class="sgc-update-banner__actions">
                <button type="button" class="sgc-update-btn is-primary" data-sgc-update-now>Atualizar</button>
                <button type="button" class="sgc-update-btn" data-sgc-update-later>Adiar</button>
            </div>
            <div class="sgc-update-progress" data-sgc-update-progress hidden><span></span></div>
        `;
        el.querySelector('[data-sgc-update-now]')?.addEventListener('click', () => {
            applyUpdate({ manual: true });
        });
        el.querySelector('[data-sgc-update-later]')?.addEventListener('click', () => {
            postponed = true;
            clearTimers();
            el.classList.remove('is-counting');
            const progress = el.querySelector('[data-sgc-update-progress]');
            if (progress) progress.hidden = true;
            const title = el.querySelector('[data-sgc-update-title]');
            const desc = el.querySelector('[data-sgc-update-desc]');
            const later = el.querySelector('[data-sgc-update-later]');
            if (title) title.textContent = 'Atualização pronta';
            if (desc) desc.textContent = 'Clique em Atualizar quando terminar.';
            if (later) {
                later.textContent = 'Fechar';
                later.onclick = () => dismissBanner();
            }
        });
        document.body.append(el);
        bannerEl = el;
        return el;
    }

    function watchUntilIdle() {
        if (idleRetryTimer || postponed) return;
        idleRetryTimer = window.setInterval(() => {
            if (postponed || !pendingBuild) {
                clearTimers();
                return;
            }
            if (!isUserBusy() && !document.hidden) {
                window.clearInterval(idleRetryTimer);
                idleRetryTimer = null;
                scheduleAutoReload(pendingBuild);
            }
        }, 4000);
    }

    function applyUpdate({ manual = false } = {}) {
        if (applying) return;
        const targetBuild = pendingBuild || `manual-${Date.now()}`;
        if (!manual && isLoopGuarded(readReloadRecord(), targetBuild)) {
            showManualBanner('Nova versão pronta', 'Clique em Atualizar para concluir.');
            return;
        }
        applying = true;
        clearTimers();
        writeReloadRecord(targetBuild);

        try {
            channel?.postMessage({ type: 'SGC_UPDATE_READY', build: targetBuild });
        } catch {}

        sendSwMessage({ type: 'SGC_PURGE_STATIC_CACHES' });
        if (swRegistration?.waiting) {
            swRegistration.waiting.postMessage({ type: 'SGC_SKIP_WAITING' });
        }

        const reloadPage = () => {
            if (manual) {
                window.location.replace(buildCacheBustUrl(window.location.href, targetBuild));
            } else {
                window.location.reload();
            }
        };
        window.setTimeout(reloadPage, 160);
    }

    function showManualBanner(titleText, descText) {
        const el = ensureBanner();
        el.classList.remove('is-counting');
        const progress = el.querySelector('[data-sgc-update-progress]');
        if (progress) progress.hidden = true;
        const title = el.querySelector('[data-sgc-update-title]');
        const desc = el.querySelector('[data-sgc-update-desc]');
        const later = el.querySelector('[data-sgc-update-later]');
        if (title) title.textContent = titleText;
        if (desc) desc.textContent = descText;
        if (later) later.textContent = 'Adiar';
    }

    function scheduleAutoReload(targetBuild) {
        if (applying || postponed || countdownTimer) return;
        if (isLoopGuarded(readReloadRecord(), targetBuild)) {
            showManualBanner('Nova versão pronta', 'Clique em Atualizar para concluir.');
            return;
        }

        const el = ensureBanner();
        el.classList.add('is-counting');
        const title = el.querySelector('[data-sgc-update-title]');
        const desc = el.querySelector('[data-sgc-update-desc]');
        const progress = el.querySelector('[data-sgc-update-progress]');
        const fill = progress?.querySelector('span');
        if (title) title.textContent = 'Nova versão disponível';
        if (desc) desc.textContent = `Atualizando automaticamente em ${Math.round(UPDATE_COUNTDOWN_MS / 1000)}s…`;
        if (progress && fill) {
            progress.hidden = false;
            fill.style.transitionDuration = '0ms';
            fill.style.transform = 'scaleX(1)';
            void fill.offsetWidth;
            fill.style.transitionDuration = `${UPDATE_COUNTDOWN_MS}ms`;
            fill.style.transform = 'scaleX(0)';
        }

        countdownTimer = window.setTimeout(() => {
            countdownTimer = null;
            if (postponed) return;
            if (isUserBusy()) {
                showManualBanner('Atualização pronta', 'Aguardando você finalizar sua tarefa.');
                watchUntilIdle();
                return;
            }
            applyUpdate({ manual: false });
        }, UPDATE_COUNTDOWN_MS);
    }

    function handleUpdateDetected(newBuild, newSwHash = '') {
        if (!newBuild && !newSwHash) return;
        if (newBuild) pendingBuild = newBuild;
        if (newSwHash) pendingSwHash = newSwHash;

        // Solicita atualização do Service Worker quando houver novo SW.
        if (swRegistration && (!currentSwHash || (pendingSwHash && pendingSwHash !== currentSwHash))) {
            swRegistration.update().catch(() => {});
        }
        sendSwMessage({ type: 'SGC_PURGE_STATIC_CACHES' });

        if (postponed) {
            showManualBanner('Atualização pronta', 'Clique em Atualizar quando terminar.');
            return;
        }

        if (isUserBusy()) {
            showManualBanner('Atualização pronta', 'Será aplicada assim que você finalizar.');
            watchUntilIdle();
            return;
        }

        scheduleAutoReload(pendingBuild || `sw-${pendingSwHash}`);
    }

    async function checkNow({ force = false } = {}) {
        if (!force && !shouldCheckNow({
            online: navigator.onLine,
            hidden: document.hidden,
            lastCheckedAt,
            now: Date.now(),
            minIntervalMs: UPDATE_FOCUS_MIN_INTERVAL_MS,
        })) {
            return { checked: false, updated: Boolean(pendingBuild) };
        }
        if (checkingPromise) return checkingPromise;

        lastCheckedAt = Date.now();
        checkingPromise = (async () => {
            try {
                const sep = versionUrl.includes('?') ? '&' : '?';
                const response = await window.fetch(`${versionUrl}${sep}_=${Date.now()}`, {
                    method: 'GET',
                    cache: 'no-store',
                    credentials: 'same-origin',
                    globalLoader: false,
                    headers: { Accept: 'application/json' },
                });
                if (!response.ok) return { checked: true, updated: false };
                const data = await response.json();
                const remoteBuild = String(data?.build || '').trim();
                const remoteSwHash = String(data?.sw_hash || '').trim();
                if (!currentSwHash && remoteSwHash) currentSwHash = remoteSwHash;

                if (currentBuild && hasNewBuild(currentBuild, remoteBuild)) {
                    handleUpdateDetected(remoteBuild, remoteSwHash);
                    return { checked: true, updated: true, remoteBuild };
                }

                // Ainda assim checa o SW em segundo plano se já passou tempo.
                swRegistration?.update().catch(() => {});
                return { checked: true, updated: false, remoteBuild };
            } catch {
                return { checked: false, updated: false };
            } finally {
                checkingPromise = null;
            }
        })();

        return checkingPromise;
    }

    function bindServiceWorker() {
        if (isNativeAndroid || !('serviceWorker' in navigator)) return;

        navigator.serviceWorker.ready
            .then(reg => {
                swRegistration = reg;
                if (reg.waiting && navigator.serviceWorker.controller) {
                    handleUpdateDetected(pendingBuild || `sw-wait-${Date.now()}`, pendingSwHash);
                }
                reg.addEventListener('updatefound', () => {
                    const installing = reg.installing;
                    if (!installing) return;
                    installing.addEventListener('statechange', () => {
                        if (installing.state === 'installed' && navigator.serviceWorker.controller) {
                            handleUpdateDetected(pendingBuild || `sw-inst-${Date.now()}`, pendingSwHash);
                        }
                    });
                });
            })
            .catch(() => {});

        navigator.serviceWorker.addEventListener('message', event => {
            if (event.data?.type === 'SGC_SW_ACTIVATED' && pendingBuild && !applying && !postponed && !isUserBusy()) {
                scheduleAutoReload(pendingBuild);
            }
        });
    }

    channel?.addEventListener('message', event => {
        if (event.data?.type === 'SGC_UPDATE_READY' && event.data?.build && hasNewBuild(currentBuild, event.data.build)) {
            handleUpdateDetected(String(event.data.build));
        }
    });

    // Recupera automaticamente se um chunk JS antigo do Vite deixar de existir após deploy.
    window.addEventListener('vite:preloadError', () => {
        handleUpdateDetected(`preload-${Date.now()}`);
    });

    const inAuthFlow = isAuthFlowPath(window.location.pathname);
    if (!inAuthFlow) {
        bindServiceWorker();
        window.setTimeout(() => checkNow({ force: true }), 3000);
        window.setInterval(() => checkNow({ force: false }), UPDATE_CHECK_INTERVAL_MS);
        window.addEventListener('online', () => checkNow({ force: true }));
        window.addEventListener('focus', () => checkNow({ force: false }));
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) checkNow({ force: false });
        });
    }

    const api = Object.freeze({
        checkNow,
        applyUpdate,
        getState: () => ({
            currentBuild,
            pendingBuild,
            postponed,
            applying,
            busy: isUserBusy(),
        }),
    });
    window.SgcAppUpdater = api;
    return api;
}

if (typeof window !== 'undefined' && typeof document !== 'undefined') {
    installPwaAutoUpdater();
}
