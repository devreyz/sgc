import test from 'node:test';
import assert from 'node:assert/strict';

import {
    computeBackdropFade,
    computeSheetDragOffset,
    evaluateSheetDragDismiss,
} from '../../resources/js/campo-sheet-gestures.js';

test('evaluateSheetDragDismiss closes by distance threshold or fast downward flick', () => {
    // 24% de 400 = 96px
    assert.equal(evaluateSheetDragDismiss({ deltaY: 96, velocityY: 0.1, sheetHeight: 400 }), true);
    assert.equal(evaluateSheetDragDismiss({ deltaY: 60, velocityY: 0.1, sheetHeight: 400 }), false);

    // Sheet muito baixo usa piso mínimo de 68px
    assert.equal(evaluateSheetDragDismiss({ deltaY: 67, velocityY: 0.1, sheetHeight: 200 }), false);
    assert.equal(evaluateSheetDragDismiss({ deltaY: 68, velocityY: 0.1, sheetHeight: 200 }), true);

    // Sheet muito alto usa teto máximo de 120px
    assert.equal(evaluateSheetDragDismiss({ deltaY: 119, velocityY: 0.1, sheetHeight: 900 }), false);
    assert.equal(evaluateSheetDragDismiss({ deltaY: 120, velocityY: 0.1, sheetHeight: 900 }), true);

    // Flick rápido fecha mesmo com distância curta (>= 28px e >= 0.55 px/ms)
    assert.equal(evaluateSheetDragDismiss({ deltaY: 32, velocityY: 0.7, sheetHeight: 500 }), true);
    assert.equal(evaluateSheetDragDismiss({ deltaY: 20, velocityY: 1.2, sheetHeight: 500 }), false);

    // Arraste para cima nunca fecha
    assert.equal(evaluateSheetDragDismiss({ deltaY: -40, velocityY: -0.8, sheetHeight: 400 }), false);
});

test('computeSheetDragOffset tracks 1:1 downward and applies capped rubber-band upward', () => {
    assert.equal(computeSheetDragOffset(0), 0);
    assert.equal(computeSheetDragOffset(84), 84);
    const upSmall = computeSheetDragOffset(-16);
    const upLarge = computeSheetDragOffset(-400);
    assert.ok(upSmall < 0 && upSmall > -18);
    assert.equal(upLarge, -18);
});

test('computeBackdropFade smoothly fades between 1 and 0.25', () => {
    assert.equal(computeBackdropFade(0, 400), 1);
    assert.equal(computeBackdropFade(-30, 400), 1);
    const mid = computeBackdropFade(180, 400);
    assert.ok(mid > 0.25 && mid < 1);
    assert.equal(computeBackdropFade(999, 400), 0.25);
});
