export const NOTIFICATION_PROMPT_COOLDOWN_MS = 3 * 24 * 60 * 60 * 1000;

export function notificationSnoozeKey(scope) {
    return `sgc.push.permission.snoozed-until.v1:${scope || 'default'}`;
}

export function isNotificationPromptCoolingDown(storage, scope, now = Date.now()) {
    if (!storage || typeof storage.getItem !== 'function') return false;
    try {
        const raw = storage.getItem(notificationSnoozeKey(scope));
        if (!raw) return false;
        const until = Number(raw);
        return Number.isFinite(until) && until > now;
    } catch {
        return false;
    }
}

export function snoozeNotificationPrompt(storage, scope, now = Date.now(), durationMs = NOTIFICATION_PROMPT_COOLDOWN_MS) {
    if (!storage || typeof storage.setItem !== 'function') return false;
    try {
        storage.setItem(notificationSnoozeKey(scope), String(now + durationMs));
        return true;
    } catch {
        return false;
    }
}

export function clearNotificationPromptSnooze(storage, scope) {
    if (!storage || typeof storage.removeItem !== 'function') return false;
    try {
        storage.removeItem(notificationSnoozeKey(scope));
        return true;
    } catch {
        return false;
    }
}
