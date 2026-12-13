(() => {
    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    if (!token) return;

    let hiddenAt = null;
    let lastActivitySent = 0;
    let activityPending = false;
    const recordActivity = async () => {
        if (document.hidden || activityPending || Date.now() - lastActivitySent < 60000) return;
        activityPending = true;
        lastActivitySent = Date.now();
        try {
            const response = await fetch('/identity/status?activity=1', {
                headers: { Accept: 'application/json' }, cache: 'no-store', globalLoader: false,
            });
            if (response.ok && (await response.json()).confirmation_required) location.reload();
        } catch {
            lastActivitySent = 0;
        } finally {
            activityPending = false;
        }
    };
    ['pointerdown', 'keydown', 'input', 'touchstart'].forEach(event =>
        document.addEventListener(event, recordActivity, { passive: true })
    );
    document.addEventListener('visibilitychange', async () => {
        if (document.hidden) {
            hiddenAt = Date.now();
            return;
        }
        const elapsed = hiddenAt === null ? 0 : Date.now() - hiddenAt;
        hiddenAt = null;
        if (elapsed < 900000) return;

        try {
            const response = await fetch('/identity/status', {
                method: 'GET',
                headers: { Accept: 'application/json' },
                cache: 'no-store',
                globalLoader: false,
            });
            if (response.ok && response.status !== 204 && (await response.json()).confirmation_required) location.reload();
        } catch {
            // The server still enforces the confirmation window on the next request.
        }
    });
})();
