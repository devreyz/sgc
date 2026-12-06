(() => {
    const native = window.Capacitor?.isNativePlatform?.() || navigator.userAgent.includes('SGCAndroid/');
    const installed = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    if (!token) return;

    let hiddenAt = null;
    document.addEventListener('visibilitychange', async () => {
        if (document.hidden) {
            hiddenAt = Date.now();
            return;
        }
        const elapsed = hiddenAt === null ? 0 : Date.now() - hiddenAt;
        hiddenAt = null;
        const lock = native || installed;
        if (elapsed < (lock ? 120000 : 900000)) return;

        try {
            const response = await fetch(lock ? '/identity/lock' : '/identity/status', {
                method: lock ? 'POST' : 'GET',
                headers: lock ? { Accept: 'application/json', 'X-CSRF-TOKEN': token } : { Accept: 'application/json' },
                cache: 'no-store',
                globalLoader: false,
            });
            if (response.ok && response.status !== 204 && (await response.json()).confirmation_required) location.reload();
        } catch {
            // The server still enforces the confirmation window on the next request.
        }
    });
})();
