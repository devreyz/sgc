import test from 'node:test';
import assert from 'node:assert/strict';

import {
    ACCENT_HOLD_MS,
    ABORT_DRAG_DIST,
    KeyInputController,
    SPURIOUS_CANCEL_MS,
    shouldCommitSpuriousCancel,
} from '../../resources/js/sgc-keyboard/key-input-controller.js';

function makeFakeButton() {
    const classes = new Set();
    return {
        classList: {
            add: (c) => classes.add(c),
            remove: (c) => classes.delete(c),
            contains: (c) => classes.has(c),
        },
        setPointerCapture: () => {},
        addEventListener: () => {},
    };
}

function makeFakeClock() {
    let time = 1000;
    let nextId = 1;
    const timers = new Map();
    const intervals = new Map();

    return {
        now: () => time,
        setTimer: (fn, ms) => {
            const id = nextId++;
            timers.set(id, { fn, at: time + ms });
            return id;
        },
        clearTimer: (id) => timers.delete(id),
        setRepeat: (fn, ms) => {
            const id = nextId++;
            intervals.set(id, { fn, every: ms, at: time + ms });
            return id;
        },
        clearRepeat: (id) => intervals.delete(id),
        advance(ms) {
            const target = time + ms;
            while (true) {
                let earliest = null;
                let earliestKind = null;
                let earliestId = null;

                for (const [id, entry] of timers.entries()) {
                    if (entry.at <= target && (!earliest || entry.at < earliest.at)) {
                        earliest = entry;
                        earliestKind = 'timer';
                        earliestId = id;
                    }
                }
                for (const [id, entry] of intervals.entries()) {
                    if (entry.at <= target && (!earliest || entry.at < earliest.at)) {
                        earliest = entry;
                        earliestKind = 'interval';
                        earliestId = id;
                    }
                }
                if (!earliest) break;

                time = earliest.at;
                if (earliestKind === 'timer') {
                    timers.delete(earliestId);
                    earliest.fn();
                } else {
                    earliest.at = time + earliest.every;
                    earliest.fn();
                }
            }
            time = target;
        },
    };
}

test('KeyInputController preserves exact chronological order during overlapping multi-touch rollover ("casa")', () => {
    const clock = makeFakeClock();
    const out = [];
    const ctrl = new KeyInputController({
        now: clock.now,
        setTimer: clock.setTimer,
        clearTimer: clock.clearTimer,
        setRepeat: clock.setRepeat,
        clearRepeat: clock.clearRepeat,
    });

    const btnC = makeFakeButton();
    const btnA1 = makeFakeButton();
    const btnS = makeFakeButton();
    const btnA2 = makeFakeButton();

    // Usuário toca c -> a -> s -> a sobrepondo dedos rapidamente antes de soltar
    ctrl.handlePointerDown(1, btnC, { label: 'c', mode: 'accent', accents: ['ç'], onPress: () => out.push('c') }, { clientX: 10, clientY: 10 });
    clock.advance(25);
    ctrl.handlePointerDown(2, btnA1, { label: 'a', mode: 'accent', accents: ['á', 'ã'], onPress: () => out.push('a') }, { clientX: 40, clientY: 10 });
    assert.deepEqual(out, ['c'], 'Rollover deve confirmar "c" antes de "a"');

    clock.advance(20);
    ctrl.handlePointerDown(3, btnS, { label: 's', mode: 'immediate', onPress: () => out.push('s') }, { clientX: 70, clientY: 10 });
    assert.deepEqual(out, ['c', 'a', 's'], 'Rollover deve confirmar "a" antes do imediato "s"');

    clock.advance(20);
    ctrl.handlePointerDown(4, btnA2, { label: 'a', mode: 'accent', accents: ['á', 'ã'], onPress: () => out.push('a') }, { clientX: 40, clientY: 10 });

    // Solta em ordem fora de sequência (ex.: polegar esquerdo sai depois)
    ctrl.handlePointerUp(3, { clientX: 70, clientY: 10 });
    ctrl.handlePointerUp(1, { clientX: 10, clientY: 10 });
    ctrl.handlePointerUp(2, { clientX: 40, clientY: 10 });
    ctrl.handlePointerUp(4, { clientX: 40, clientY: 10 });

    assert.equal(out.join(''), 'casa');
    assert.equal(ctrl.activePresses.size, 0);
    assert.equal(btnC.classList.contains('is-pressed'), false);
    assert.equal(btnA2.classList.contains('is-pressed'), false);
});

test('KeyInputController supports fast Shift -> letter -> digit ("S2") without dropping characters', () => {
    const clock = makeFakeClock();
    let shift = false;
    let output = '';

    const ctrl = new KeyInputController({
        now: clock.now,
        setTimer: clock.setTimer,
        clearTimer: clock.clearTimer,
        setRepeat: clock.setRepeat,
        clearRepeat: clock.clearRepeat,
    });

    const shiftBtn = makeFakeButton();
    const sBtn = makeFakeButton();
    const twoBtn = makeFakeButton();

    const sSpec = {
        label: 's',
        mode: 'immediate',
        onPress: () => {
            output += sSpec.label;
            if (shift) {
                shift = false;
                sSpec.label = 's';
            }
        },
    };

    ctrl.handlePointerDown(1, shiftBtn, {
        mode: 'immediate',
        onPress: () => {
            shift = true;
            sSpec.label = 'S';
        },
    });
    // Digita 's' e '2' enquanto Shift ainda está pressionado
    ctrl.handlePointerDown(2, sBtn, sSpec);
    ctrl.handlePointerDown(3, twoBtn, { label: '2', mode: 'immediate', onPress: () => { output += '2'; } });

    ctrl.handlePointerUp(1);
    ctrl.handlePointerUp(2);
    ctrl.handlePointerUp(3);

    assert.equal(output, 'S2');
    assert.equal(shift, false);
});

test('KeyInputController commits spurious Android pointercancel on accent key and aborts long drag', () => {
    assert.equal(shouldCommitSpuriousCancel({ elapsed: SPURIOUS_CANCEL_MS - 20, distance: 12, longPressTriggered: false }), true);
    assert.equal(shouldCommitSpuriousCancel({ elapsed: SPURIOUS_CANCEL_MS + 10, distance: 12, longPressTriggered: false }), false);
    assert.equal(shouldCommitSpuriousCancel({ elapsed: 50, distance: 60, longPressTriggered: false }), false);
    assert.equal(shouldCommitSpuriousCancel({ elapsed: 50, distance: 5, longPressTriggered: true }), false);

    const clock = makeFakeClock();
    const out = [];
    const ctrl = new KeyInputController({
        now: clock.now,
        setTimer: clock.setTimer,
        clearTimer: clock.clearTimer,
        setRepeat: clock.setRepeat,
        clearRepeat: clock.clearRepeat,
    });

    const btnE = makeFakeButton();
    // Cancelamento espúrio rápido e com pequeno movimento (< 48px) -> confirma "e"
    ctrl.handlePointerDown(1, btnE, { label: 'e', mode: 'accent', accents: ['é', 'ê'], onPress: () => out.push('e') }, { clientX: 50, clientY: 50 });
    clock.advance(80);
    ctrl.handlePointerCancel(1, { clientX: 60, clientY: 58 });
    assert.deepEqual(out, ['e']);

    // Arraste longo (> ABORT_DRAG_DIST) -> aborta sem inserir
    ctrl.handlePointerDown(2, btnE, { label: 'e', mode: 'accent', accents: ['é', 'ê'], onPress: () => out.push('e') }, { clientX: 50, clientY: 50 });
    ctrl.handlePointerMove(2, { clientX: 50 + ABORT_DRAG_DIST + 10, clientY: 50 });
    ctrl.handlePointerUp(2, { clientX: 50 + ABORT_DRAG_DIST + 10, clientY: 50 });
    assert.deepEqual(out, ['e']);
});

test('KeyInputController opens accent popup on long-press and commits selected accent', () => {
    const clock = makeFakeClock();
    const out = [];
    let opened = null;
    let movedTo = null;
    let committed = false;

    const ctrl = new KeyInputController({
        now: clock.now,
        setTimer: clock.setTimer,
        clearTimer: clock.clearTimer,
        setRepeat: clock.setRepeat,
        clearRepeat: clock.clearRepeat,
        onOpenAccents: (_btn, accents) => { opened = accents; },
        onMoveAccents: (x) => { movedTo = x; },
        onCommitAccent: () => { committed = true; out.push('ã'); },
    });

    const btnA = makeFakeButton();
    ctrl.handlePointerDown(1, btnA, { label: 'a', mode: 'accent', accents: ['á', 'à', 'â', 'ã'], onPress: () => out.push('a') }, { clientX: 100, clientY: 200 });
    clock.advance(ACCENT_HOLD_MS);
    assert.deepEqual(opened, ['á', 'à', 'â', 'ã']);

    ctrl.handlePointerMove(1, { clientX: 180, clientY: 160 });
    assert.equal(movedTo, 180);

    ctrl.handlePointerUp(1, { clientX: 180, clientY: 160 });
    assert.equal(committed, true);
    assert.deepEqual(out, ['ã']);
});

test('KeyInputController repeats Backspace while held and stops cleanly on pointerup', () => {
    const clock = makeFakeClock();
    let count = 0;
    const ctrl = new KeyInputController({
        now: clock.now,
        setTimer: clock.setTimer,
        clearTimer: clock.clearTimer,
        setRepeat: clock.setRepeat,
        clearRepeat: clock.clearRepeat,
    });

    const backBtn = makeFakeButton();
    ctrl.handlePointerDown(1, backBtn, { mode: 'repeat', onPress: () => { count += 1; } });
    assert.equal(count, 1);

    clock.advance(360 + 65 * 3);
    assert.equal(count, 4);

    ctrl.handlePointerUp(1);
    clock.advance(500);
    assert.equal(count, 4);
    assert.equal(backBtn.classList.contains('is-pressed'), false);
});
