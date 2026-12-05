(() => {
    const native = window.Capacitor?.isNativePlatform?.() || navigator.userAgent.includes('SGCAndroid/');
    const installed = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    if (!native && !installed) return;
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
        if (elapsed < 120000) return;

        try {
            const response = await fetch('/identity/lock', {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token },
                cache: 'no-store',
                globalLoader: false,
            });
            if (response.ok && response.status !== 204 && (await response.json()).confirmation_required) location.reload();
        } catch {
            // The server still enforces the confirmation window on the next request.
        }
    });
})();
