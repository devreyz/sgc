import test from 'node:test';
import assert from 'node:assert/strict';

import { KB_ICONS, NUMBER_ROW } from '../../resources/js/sgc-keyboard/layouts/mobile-keyboard.js';
import {
    PASSKEY_SUGGESTION_COOLDOWN_MS,
    hasDevicePasskeyEnrolled,
    hasDevicePasskeyMissing,
    isPasskeySuggestionSnoozed,
    markDevicePasskeyEnrolled,
    markDevicePasskeyMissing,
    shouldShowHomePasskeySuggestion,
    snoozePasskeySuggestion,
} from '../../resources/js/passkey-client.js';

function memoryStorage() {
    const map = new Map();
    return {
        getItem: (k) => (map.has(k) ? map.get(k) : null),
        setItem: (k, v) => map.set(k, String(v)),
        removeItem: (k) => map.delete(k),
    };
}

test('NUMBER_ROW provides digits 1 through 0 above QWERTY', () => {
    assert.deepEqual(NUMBER_ROW, ['1', '2', '3', '4', '5', '6', '7', '8', '9', '0']);
    assert.ok(KB_ICONS.hideKeyboard && KB_ICONS.hideKeyboard.includes('<svg'));
    assert.ok(KB_ICONS.search && KB_ICONS.search.includes('<svg'));
});

test('shouldShowHomePasskeySuggestion respects support, enrollment, and 3-day snooze', () => {
    const storage = memoryStorage();
    const t0 = 1_700_000_000_000;

    // Unsupported environment -> never show
    assert.equal(shouldShowHomePasskeySuggestion({ storage, userId: '2', hasAccountPasskey: false, supported: false, now: t0 }), false);

    // No passkey on account -> show
    assert.equal(shouldShowHomePasskeySuggestion({ storage, userId: '2', hasAccountPasskey: false, supported: true, now: t0 }), true);

    // Account has passkey on another device, not this device -> show
    assert.equal(shouldShowHomePasskeySuggestion({ storage, userId: '2', hasAccountPasskey: true, supported: true, now: t0 }), true);

    // Snooze hides for 3 days only for that user
    snoozePasskeySuggestion(storage, '2', t0);
    assert.equal(isPasskeySuggestionSnoozed(storage, '2', t0 + 1000), true);
    assert.equal(shouldShowHomePasskeySuggestion({ storage, userId: '2', hasAccountPasskey: false, supported: true, now: t0 + PASSKEY_SUGGESTION_COOLDOWN_MS - 1 }), false);
    assert.equal(shouldShowHomePasskeySuggestion({ storage, userId: '3', hasAccountPasskey: false, supported: true, now: t0 + 1000 }), true);
    assert.equal(shouldShowHomePasskeySuggestion({ storage, userId: '2', hasAccountPasskey: false, supported: true, now: t0 + PASSKEY_SUGGESTION_COOLDOWN_MS }), true);

    // Mark device missing -> still encourages creating one; enrolling clears missing and snooze
    markDevicePasskeyMissing(storage, '2');
    assert.equal(hasDevicePasskeyMissing(storage, '2'), true);
    assert.equal(hasDevicePasskeyEnrolled(storage, '2'), false);

    markDevicePasskeyEnrolled(storage, '2');
    assert.equal(hasDevicePasskeyEnrolled(storage, '2'), true);
    assert.equal(hasDevicePasskeyMissing(storage, '2'), false);
    assert.equal(isPasskeySuggestionSnoozed(storage, '2', t0 + 1000), false);
    assert.equal(shouldShowHomePasskeySuggestion({ storage, userId: '2', hasAccountPasskey: true, supported: true, now: t0 + 1000 }), false);
});
