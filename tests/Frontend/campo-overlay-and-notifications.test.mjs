import test from 'node:test';
import assert from 'node:assert/strict';

import {
    NOTIFICATION_PROMPT_COOLDOWN_MS,
    clearNotificationPromptSnooze,
    isNotificationPromptCoolingDown,
    notificationSnoozeKey,
    snoozeNotificationPrompt,
} from '../../resources/js/notification-prompt-cooldown.js';

import { KB_ICONS } from '../../resources/js/sgc-keyboard/layouts/mobile-keyboard.js';

function memoryStorage() {
    const map = new Map();
    return {
        getItem: (k) => (map.has(k) ? map.get(k) : null),
        setItem: (k, v) => map.set(k, String(v)),
        removeItem: (k) => map.delete(k),
    };
}

test('notification prompt cooldown stays active for 3 days per account scope', () => {
    const storage = memoryStorage();
    const t0 = 1_700_000_000_000;
    const oneHour = 60 * 60 * 1000;

    assert.equal(NOTIFICATION_PROMPT_COOLDOWN_MS, 3 * 24 * 60 * 60 * 1000);
    assert.equal(isNotificationPromptCoolingDown(storage, 'user-2', t0), false);

    assert.equal(snoozeNotificationPrompt(storage, 'user-2', t0), true);
    assert.equal(storage.getItem(notificationSnoozeKey('user-2')), String(t0 + NOTIFICATION_PROMPT_COOLDOWN_MS));

    // Active within 3 days for user-2, does NOT affect user-3
    assert.equal(isNotificationPromptCoolingDown(storage, 'user-2', t0 + oneHour), true);
    assert.equal(isNotificationPromptCoolingDown(storage, 'user-2', t0 + NOTIFICATION_PROMPT_COOLDOWN_MS - 1), true);
    assert.equal(isNotificationPromptCoolingDown(storage, 'user-3', t0 + oneHour), false);

    // Expires exactly after 3 days
    assert.equal(isNotificationPromptCoolingDown(storage, 'user-2', t0 + NOTIFICATION_PROMPT_COOLDOWN_MS), false);

    // Explicit clear removes cooldown immediately
    snoozeNotificationPrompt(storage, 'user-2', t0);
    clearNotificationPromptSnooze(storage, 'user-2');
    assert.equal(isNotificationPromptCoolingDown(storage, 'user-2', t0 + oneHour), false);
});

test('mobile keyboard provides bold inline SVG icons for all key controls', () => {
    const required = [
        'shift',
        'shiftActive',
        'caps',
        'backspace',
        'cursorLeft',
        'cursorRight',
        'enter',
        'check',
        'search',
        'keyboard',
    ];

    for (const name of required) {
        assert.equal(typeof KB_ICONS[name], 'string', `Missing icon ${name}`);
        assert.match(KB_ICONS[name], /<svg[^>]*class="sgc-kb-svg"/);
        assert.match(KB_ICONS[name], /viewBox="0 0 24 24"/);
    }
});
