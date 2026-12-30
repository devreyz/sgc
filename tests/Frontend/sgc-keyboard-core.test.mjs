import test from 'node:test';
import assert from 'node:assert/strict';

import {
    evaluateExpression,
    previewExpression,
    roundDecimal,
    formatBr,
    formatForInput,
} from '../../resources/js/sgc-keyboard/calculator-engine.js';

import {
    calcPercentage,
    convertUnit,
    calcRuleOfThree,
    calcProportionalSplit,
    calcSummation,
    parseLocaleNumber,
} from '../../resources/js/sgc-keyboard/gadgets/index.js';

import {
    StorageManager,
    isSensitiveValue,
} from '../../resources/js/sgc-keyboard/storage-manager.js';

import {
    suggestDictionary,
} from '../../resources/js/sgc-keyboard/suggestions/dictionary-ptbr.js';

import {
    applySuggestion,
} from '../../resources/js/sgc-keyboard/autocomplete-engine.js';

import { InputAdapter, computeKeyboardTargetScroll } from '../../resources/js/sgc-keyboard/input-adapter.js';
import { shouldCloseKeyboardOnNavigate } from '../../resources/js/sgc-keyboard/keyboard-manager.js';
import { ContextManager } from '../../resources/js/sgc-keyboard/context-manager.js';
import { SuggestionEngine } from '../../resources/js/sgc-keyboard/suggestion-engine.js';
import { ShortcutManager } from '../../resources/js/sgc-keyboard/shortcut-manager.js';
import { FeedbackEngine } from '../../resources/js/sgc-keyboard/feedback-engine.js';
import { allowedModesForContext } from '../../resources/js/sgc-keyboard/layouts/mobile-keyboard.js';

/* ===================== CALCULADORA SEGURA (ZERO EVAL) ===================== */

test('calculator handles basic arithmetic and avoids IEEE-754 float artifacts', () => {
    assert.deepEqual(evaluateExpression('0.1 + 0.2'), { ok: true, value: 0.3 });
    assert.deepEqual(evaluateExpression('10,5 + 2,25'), { ok: true, value: 12.75 });
    assert.deepEqual(evaluateExpression('2(3 + 4)'), { ok: true, value: 14 });
    assert.deepEqual(evaluateExpression('100 ÷ 4 × 2'), { ok: true, value: 50 });
    assert.deepEqual(evaluateExpression('-5 + 12'), { ok: true, value: 7 });
});

test('calculator handles financial percentages intuitively', () => {
    assert.deepEqual(evaluateExpression('200 - 10%'), { ok: true, value: 180 });
    assert.deepEqual(evaluateExpression('200 + 15%'), { ok: true, value: 230 });
    assert.deepEqual(evaluateExpression('200 * 10%'), { ok: true, value: 20 });
    assert.deepEqual(evaluateExpression('50%'), { ok: true, value: 0.5 });
});

test('calculator blocks division by zero and arbitrary code injection', () => {
    assert.equal(evaluateExpression('10 / 0').ok, false);
    assert.equal(evaluateExpression('alert(1)').ok, false);
    assert.equal(evaluateExpression('constructor.constructor("return 1")()').ok, false);
    assert.equal(evaluateExpression('2 + (3').ok, false);
    assert.equal(evaluateExpression('').ok, false);
    assert.equal(previewExpression('2 * (3 + 4'), 14);
});

test('rounding and BR formatting work accurately', () => {
    assert.equal(roundDecimal(12.345, 2, 'half-up'), 12.35);
    assert.equal(roundDecimal(12.341, 2, 'ceil'), 12.35);
    assert.equal(roundDecimal(12.349, 2, 'floor'), 12.34);
    assert.equal(roundDecimal(12.349, 2, 'trunc'), 12.34);
    assert.equal(formatBr(1234.5, 2), '1.234,50');
    assert.equal(formatForInput(12.5, 3, { useComma: true }), '12,5');
    assert.equal(formatForInput(12.5, 3, { useComma: false }), '12.5');
});

/* ===================== GADGETS UTILITÁRIOS ===================== */

test('gadgets calculate percentage, unit conversion, rule of three, and summation', () => {
    assert.equal(parseLocaleNumber('12,75'), 12.75);
    assert.equal(calcPercentage('discount', 100, 12.5).value, 87.5);
    assert.equal(calcPercentage('increase', 200, 10).value, 220);
    assert.equal(calcPercentage('of', 500, 20).value, 100);
    assert.equal(calcPercentage('ratio', 25, 200).value, 12.5);
    assert.equal(calcPercentage('ratio', 10, 0).ok, false);

    assert.equal(convertUnit('massa', 2.5, 't', 'kg').value, 2500);
    assert.equal(convertUnit('massa', 500, 'g', 'kg').value, 0.5);
    assert.equal(convertUnit('volume', 1500, 'mL', 'L').value, 1.5);
    assert.equal(convertUnit('unidades', 3, 'dz', 'un').value, 36);
    assert.equal(convertUnit('tempo', 90, 'min', 'h').value, 1.5);
    assert.equal(convertUnit('area', 2, 'ha', 'm2').value, 20000);

    assert.equal(calcRuleOfThree(10, 50, 25).value, 125);
    assert.equal(calcRuleOfThree(0, 50, 25).ok, false);

    assert.deepEqual(calcSummation([10.5, 20.25, 0.25, NaN]), { count: 3, total: 31 });
});

test('proportional split guarantees exact total with residual adjustment', () => {
    const equal3 = calcProportionalSplit(100, [1, 1, 1], 2);
    assert.equal(equal3.ok, true);
    assert.deepEqual(equal3.shares, [33.33, 33.33, 33.34]);
    assert.equal(roundDecimal(equal3.shares.reduce((a, b) => a + b, 0), 2), 100);

    const weighted = calcProportionalSplit(10, [2, 1, 1], 3);
    assert.deepEqual(weighted.shares, [5, 2.5, 2.5]);
    assert.equal(calcProportionalSplit(100, [0, 0], 2).ok, false);
});

/* ===================== PRIVACIDADE & MULTI-TENANT STORAGE ===================== */

function memoryStorage() {
    const map = new Map();
    return {
        getItem: (k) => (map.has(k) ? map.get(k) : null),
        setItem: (k, v) => map.set(k, String(v)),
        removeItem: (k) => map.delete(k),
    };
}

test('storage isolates tenant+user and strictly rejects PII', () => {
    const backing = memoryStorage();
    const tenantA = new StorageManager({ tenantSlug: 'org-a', userKey: '1', storage: backing });
    const tenantB = new StorageManager({ tenantSlug: 'org-b', userKey: '1', storage: backing });

    assert.equal(isSensitiveValue('123.456.789-00'), true);
    assert.equal(isSensitiveValue('12.345.678/0001-99'), true);
    assert.equal(isSensitiveValue('joao@sinorb.com.br'), true);
    assert.equal(isSensitiveValue('Banana Prata'), false);

    assert.equal(tenantA.learn('123.456.789-00', 'associate'), false);
    assert.equal(tenantA.learn('12.345.678/0001-99', 'customer'), false);
    assert.equal(tenantA.learn('contato@exemplo.com', 'general'), false);
    assert.equal(tenantA.learn('secreto', 'general', { sensitive: true }), false);
    assert.equal(tenantA.learn('Entrega realizada conforme romaneio', 'observation'), true);

    assert.equal(tenantA.getLearned().length, 1);
    assert.equal(tenantB.getLearned().length, 0);

    tenantA.pushCalcHistory({ expr: '100+20', result: 120, formatted: '120' });
    assert.equal(tenantA.getCalcHistory().length, 1);
    assert.equal(tenantB.getCalcHistory().length, 0);

    tenantA.dismiss('Entrega realizada conforme romaneio');
    assert.equal(tenantA.getLearned().length, 0);
    assert.equal(tenantA.isDismissed('Entrega realizada conforme romaneio'), true);
});

/* ===================== DICIONÁRIO PT-BR & AUTOCOMPLETAR ===================== */

test('PT-BR dictionary suggests words and spelling/accent corrections', () => {
    const byPrefix = suggestDictionary('entr');
    assert.ok(byPrefix.some((item) => /entrega/i.test(item.value)));

    const correction = suggestDictionary('associado');
    assert.ok(correction.length >= 1);
});

test('autocomplete replaces current word or entity cleanly preserving cursor', () => {
    const wordResult = applySuggestion('Entrega de ban', 14, { value: 'banana', isWord: true }, { appendSpace: true });
    assert.equal(wordResult.text, 'Entrega de banana ');
    assert.equal(wordResult.cursor, wordResult.text.length);

    const entityResult = applySuggestion('João', 4, { value: 'João da Silva', category: 'Associado' }, { appendSpace: false });
    assert.equal(entityResult.text, 'João da Silva');
});

/* ===================== INPUT ADAPTER (<input type="number">) ===================== */

function createFakeNumberInput(initial = '') {
    let raw = initial;
    return {
        tagName: 'INPUT',
        type: 'number',
        isConnected: true,
        dispatched: [],
        get value() { return raw; },
        set value(next) {
            const s = String(next);
            // Simula comportamento real do HTML5 <input type="number">: descarta ponto final / "-" isolado
            raw = /^-?\d+(\.\d+)?$/.test(s) ? s : '';
        },
        dispatchEvent(ev) {
            this.dispatched.push(ev.type);
            return true;
        },
    };
}

test('InputAdapter handles pending decimal, maxDecimals, backspace and toggleSign on number inputs', () => {
    const adapter = new InputAdapter();
    const input = createFakeNumberInput('');

    adapter.insertText(input, '1', { maxDecimals: 2 });
    adapter.insertText(input, '2', { maxDecimals: 2 });
    assert.equal(input.value, '12');

    // Vírgula pendente NÃO deve limpar o valor para ""
    adapter.insertText(input, ',', { maxDecimals: 2 });
    assert.equal(input.value, '12');
    assert.equal(adapter.hasPendingDecimal(input), true);

    // Backspace cancela apenas a vírgula pendente
    adapter.backspace(input);
    assert.equal(adapter.hasPendingDecimal(input), false);
    assert.equal(input.value, '12');

    // Digitar vírgula + dígitos respeita maxDecimals
    adapter.insertText(input, ',', { maxDecimals: 2 });
    adapter.insertText(input, '5', { maxDecimals: 2 });
    adapter.insertText(input, '7', { maxDecimals: 2 });
    adapter.insertText(input, '9', { maxDecimals: 2 }); // ignorado (>2 casas)
    assert.equal(input.value, '12.57');

    // Toggle de sinal positivo ↔ negativo
    adapter.toggleSign(input);
    assert.equal(input.value, '-12.57');
    adapter.toggleSign(input);
    assert.equal(input.value, '12.57');

    // maxDecimals = 0 impede vírgula
    const intInput = createFakeNumberInput('5');
    adapter.insertText(intInput, ',', { maxDecimals: 0 });
    assert.equal(adapter.hasPendingDecimal(intInput), false);
});

/* ===================== SHORTCUT MANAGER ===================== */

test('ShortcutManager captures = when calculator is active and leaves outside inputs untouched', () => {
    const prevDocument = globalThis.document;
    const listeners = new Map();
    globalThis.document = {
        addEventListener: (type, fn) => listeners.set(type, fn),
        removeEventListener: (type) => listeners.delete(type),
    };

    try {
        const keys = [];
        let toggled = 0;
        let calcActive = true;
        const manager = new ShortcutManager({
            onToggleCalc: () => { toggled += 1; },
            isCalcActive: () => calcActive,
            onCalcKey: (k) => keys.push(k),
        });

        const dispatchKey = (key, target, mods = {}) => {
            let prevented = false;
            let stopped = false;
            listeners.get('keydown')({
                key,
                target,
                defaultPrevented: false,
                altKey: Boolean(mods.altKey),
                ctrlKey: Boolean(mods.ctrlKey),
                metaKey: Boolean(mods.metaKey),
                preventDefault: () => { prevented = true; },
                stopPropagation: () => { stopped = true; },
            });
            return { prevented, stopped };
        };

        const calcEl = { tagName: 'ASIDE', closest: (sel) => (sel === '.sgc-kb-desktop-calc' ? {} : null) };
        const resEq = dispatchKey('=', calcEl);
        assert.equal(resEq.prevented, true);
        assert.deepEqual(keys, ['=']);

        // Campo <input> fora da calculadora não deve ser sequestrado
        const outsideInput = { tagName: 'INPUT', closest: () => null };
        const resOutside = dispatchKey('5', outsideInput);
        assert.equal(resOutside.prevented, false);
        assert.deepEqual(keys, ['=']);

        // Atalho global Alt+K funciona em qualquer contexto
        const resAltK = dispatchKey('k', outsideInput, { altKey: true });
        assert.equal(resAltK.prevented, true);
        assert.equal(toggled, 1);

        manager.destroy();
    } finally {
        globalThis.document = prevDocument;
    }
});

/* ===================== MODOS CONTEXTUAIS & FEEDBACK ===================== */

test('allowedModesForContext separates text and numeric inputs strictly', () => {
    assert.deepEqual(allowedModesForContext({ isNumeric: false }), ['text']);
    assert.deepEqual(allowedModesForContext({ isNumeric: true }), ['numeric', 'calc']);
    assert.deepEqual(allowedModesForContext(null), ['text']);
});

test('FeedbackEngine respects preferences and degrades safely without browser audio', () => {
    const patterns = [];
    const storage = {
        getPrefs: () => ({ haptics: true, sound: false }),
    };
    const fakeNav = { vibrate: (p) => patterns.push(p) };
    const engine = new FeedbackEngine({ storage, navigatorRef: fakeNav, windowRef: {} });

    engine.trigger('key');
    engine.trigger('fn');
    engine.trigger('accent');
    assert.equal(patterns.length, 3);
    assert.equal(patterns[0], 10);
    assert.equal(patterns[1], 16);
    assert.deepEqual(patterns[2], [8, 18, 8]);

    // Quando haptics desativado, não vibra; sound ativo sem AudioContext não lança exceção
    const mutedStorage = { getPrefs: () => ({ haptics: false, sound: true }) };
    const mutedEngine = new FeedbackEngine({ storage: mutedStorage, navigatorRef: fakeNav, windowRef: {} });
    assert.doesNotThrow(() => mutedEngine.trigger('key'));
    assert.equal(patterns.length, 3);
    engine.destroy();
    mutedEngine.destroy();
});

/* ===================== ARMAMENTO PROATIVO DE IME & CONTEXTO POR PÁGINA ===================== */

function createAttrElement(tagName = 'INPUT', type = 'text', initialAttrs = {}, dataset = {}) {
    const attrs = new Map(Object.entries(initialAttrs));
    return {
        tagName,
        type,
        id: '',
        name: dataset.name || '',
        placeholder: dataset.placeholder || '',
        disabled: false,
        readOnly: false,
        dataset: { ...dataset },
        classList: { contains: () => false },
        hasAttribute: (k) => attrs.has(k),
        getAttribute: (k) => (attrs.has(k) ? attrs.get(k) : null),
        setAttribute: (k, v) => attrs.set(k, String(v)),
        removeAttribute: (k) => attrs.delete(k),
        closest: () => null,
    };
}

test('InputAdapter armElement sets inputmode=none + virtualkeyboardpolicy=manual + managed readonly and restores originals', () => {
    const adapter = new InputAdapter();
    const decimalInput = createAttrElement('INPUT', 'text', { inputmode: 'decimal' });
    const plainInput = createAttrElement('INPUT', 'text', {});
    const nativeReadonly = createAttrElement('INPUT', 'text', {});
    nativeReadonly.readOnly = true;

    adapter.armElement(decimalInput);
    adapter.armElement(plainInput);
    adapter.armElement(nativeReadonly);

    assert.equal(decimalInput.getAttribute('inputmode'), 'none');
    assert.equal(decimalInput.getAttribute('virtualkeyboardpolicy'), 'manual');
    assert.equal(decimalInput.getAttribute('data-sgc-orig-inputmode'), 'decimal');
    assert.equal(decimalInput.getAttribute('data-sgc-kb-readonly'), '1');
    assert.equal(decimalInput.readOnly, true);
    assert.equal(plainInput.getAttribute('inputmode'), 'none');
    assert.equal(plainInput.getAttribute('data-sgc-orig-inputmode'), '__none__');
    assert.equal(plainInput.getAttribute('data-sgc-kb-readonly'), '1');
    assert.equal(plainInput.readOnly, true);
    // Campo nativamente readonly não deve receber marcador de readonly gerenciado
    assert.equal(nativeReadonly.hasAttribute('data-sgc-kb-readonly'), false);

    // Re-armar não deve sobrescrever o atributo original salvo
    adapter.armElement(decimalInput);
    assert.equal(decimalInput.getAttribute('data-sgc-orig-inputmode'), 'decimal');

    // ContextManager aceita campo armado pelo teclado, mas rejeita readonly nativo
    const ctxMgr = new ContextManager({ pathname: '/org-alfa/delivery/register' });
    assert.equal(ctxMgr.isSupported(decimalInput), true);
    assert.equal(ctxMgr.isSupported(nativeReadonly), false);

    // Destaque ativo limpo no campo
    adapter.setActiveField(decimalInput);
    assert.equal(decimalInput.getAttribute('data-sgc-kb-active'), '1');
    adapter.setActiveField(plainInput);
    assert.equal(decimalInput.hasAttribute('data-sgc-kb-active'), false);
    assert.equal(plainInput.getAttribute('data-sgc-kb-active'), '1');

    adapter.disarmAll();
    assert.equal(decimalInput.getAttribute('inputmode'), 'decimal');
    assert.equal(decimalInput.hasAttribute('virtualkeyboardpolicy'), false);
    assert.equal(decimalInput.hasAttribute('data-sgc-orig-inputmode'), false);
    assert.equal(decimalInput.hasAttribute('data-sgc-kb-readonly'), false);
    assert.equal(decimalInput.readOnly, false);
    assert.equal(plainInput.hasAttribute('inputmode'), false);
    assert.equal(plainInput.hasAttribute('data-sgc-orig-vkp'), false);
    assert.equal(plainInput.hasAttribute('data-sgc-kb-active'), false);
    assert.equal(plainInput.readOnly, false);
    // Readonly nativo permanece readonly após disarmAll
    assert.equal(nativeReadonly.readOnly, true);
});

test('ContextManager preserves armed inputmode, blocks email suggestions and adapts to page module', () => {
    const limitsCtx = new ContextManager({ pathname: '/org-alfa/delivery/associate-limits' });
    const armedDecimal = createAttrElement('INPUT', 'text', {
        inputmode: 'none',
        'data-sgc-orig-inputmode': 'decimal',
        virtualkeyboardpolicy: 'manual',
    });
    const numResult = limitsCtx.analyze(armedDecimal);
    assert.equal(numResult.isNumeric, true);
    assert.equal(numResult.inputKind, 'quantity');

    const emailEl = createAttrElement('INPUT', 'email', {});
    assert.equal(limitsCtx.analyze(emailEl).entityContext, 'none');

    const limitsSearch = createAttrElement('INPUT', 'search', {}, { placeholder: 'Buscar...' });
    assert.equal(limitsCtx.analyze(limitsSearch).entityContext, 'associate');

    const accountingCtx = new ContextManager({ pathname: '/org-alfa/accounting/billing' });
    assert.equal(accountingCtx.analyze(limitsSearch).entityContext, 'project');

    const servicesCtx = new ContextManager({ pathname: '/org-alfa/services/orders' });
    assert.equal(servicesCtx.analyze(limitsSearch).entityContext, 'service');

    const deliveryCtx = new ContextManager({ pathname: '/org-alfa/delivery/register' });
    assert.equal(deliveryCtx.analyze(limitsSearch).entityContext, 'product');
});

test('SuggestionEngine returns module-specific offline phrases and blocks none/email/sensitive', () => {
    const storage = new StorageManager({ tenantSlug: 'org-test', userKey: '1', storage: memoryStorage() });
    const engine = new SuggestionEngine({ storage });

    const accPhrases = engine.getLocalSuggestions({
        query: '',
        word: '',
        context: 'observation',
        moduleName: 'accounting',
        limit: 4,
    });
    assert.ok(accPhrases.some((i) => /fiscal|romaneio|faturamento/i.test(i.value)));

    const expPhrases = engine.getLocalSuggestions({
        query: 'óleo',
        word: 'óleo',
        context: 'description',
        moduleName: 'services-expenses',
        limit: 4,
    });
    assert.ok(expPhrases.some((i) => /óleo diesel/i.test(i.value)));

    const delPhrases = engine.getLocalSuggestions({
        query: '',
        word: '',
        context: 'observation',
        moduleName: 'delivery',
        limit: 4,
    });
    assert.ok(delPhrases.some((i) => /entrega|romaneio|cota/i.test(i.value)));

    assert.deepEqual(engine.getLocalSuggestions({ query: 'a', word: 'a', context: 'none' }), []);
    assert.deepEqual(engine.getLocalSuggestions({ query: 'joao', word: 'joao', context: 'general', inputKind: 'email' }), []);
    assert.deepEqual(engine.getLocalSuggestions({ query: '123', word: '123', context: 'general', sensitive: true }), []);
});

test('ContextManager resolves associate inside modal with search-assoc or title Selecionar Associado', () => {
    const deliveryCtx = new ContextManager({ pathname: '/org-alfa/delivery/register' });

    const byId = createAttrElement('INPUT', 'search', {}, { placeholder: 'Buscar por nome ou registro...' });
    byId.id = 'search-assoc';
    assert.equal(deliveryCtx.analyze(byId).entityContext, 'associate');

    const byModalTitle = createAttrElement('INPUT', 'search', {}, { placeholder: 'Buscar...' });
    const fakeModal = {
        querySelector: (sel) => (sel.includes('.modal-title') ? { textContent: 'Selecionar Associado' } : null),
    };
    byModalTitle.closest = (sel) => (sel.includes('.modal-overlay') || sel.includes('.modal-box') ? fakeModal : null);
    assert.equal(deliveryCtx.analyze(byModalTitle).entityContext, 'associate');
});

test('InputAdapter attachOverlayContext and clearOverlayContext manage data-sgc-kb-overlay and sheet', () => {
    const adapter = new InputAdapter();
    const sheetAttrs = new Map();
    const overlayAttrs = new Map();

    const fakeSheet = {
        tagName: 'DIV',
        contains: (child) => child === fakeInput,
        setAttribute: (k, v) => sheetAttrs.set(k, v),
        removeAttribute: (k) => sheetAttrs.delete(k),
    };
    const fakeOverlay = {
        tagName: 'DIV',
        children: [fakeSheet],
        setAttribute: (k, v) => overlayAttrs.set(k, v),
        removeAttribute: (k) => overlayAttrs.delete(k),
    };
    const fakeInput = {
        tagName: 'INPUT',
        closest: (sel) => {
            if (sel.includes('.modal-overlay')) return fakeOverlay;
            if (sel.includes('.modal-box')) return fakeSheet;
            return null;
        },
    };

    const res = adapter.attachOverlayContext(fakeInput);
    assert.equal(res.inOverlay, true);
    assert.equal(overlayAttrs.get('data-sgc-kb-overlay'), '1');
    assert.equal(sheetAttrs.get('data-sgc-kb-sheet'), '1');

    adapter.clearOverlayContext();
    assert.equal(overlayAttrs.has('data-sgc-kb-overlay'), false);
    assert.equal(sheetAttrs.has('data-sgc-kb-sheet'), false);
});

test('ContextManager blocks entity suggestions for tool, organization and passkey searches', () => {
    const hubCtx = new ContextManager({ pathname: '/org-alfa/hub' });

    const toolSearch = createAttrElement('INPUT', 'search', { 'data-home-search': '' }, { placeholder: 'Buscar ferramenta, módulo ou área...' });
    toolSearch.id = 'home-tool-search';
    toolSearch.hasAttribute = (k) => k === 'data-home-search';
    assert.equal(hubCtx.analyze(toolSearch).entityContext, 'none');

    const orgSearch = createAttrElement('INPUT', 'search', {}, { placeholder: 'Buscar organização...' });
    assert.equal(hubCtx.analyze(orgSearch).entityContext, 'none');

    const passkeyInput = createAttrElement('INPUT', 'text', {}, { placeholder: 'Ex.: Celular pessoal' });
    passkeyInput.id = 'new-passkey-name';
    assert.equal(hubCtx.analyze(passkeyInput).entityContext, 'none');

    const genericSearch = createAttrElement('INPUT', 'search', {}, { placeholder: 'Buscar...' });
    assert.equal(hubCtx.analyze(genericSearch).entityContext, 'none');
});

test('SuggestionEngine does not leak cached records or fetch remotely for general context', () => {
    const storage = new StorageManager({ tenantSlug: 'org-test', userKey: '1', storage: memoryStorage() });
    storage.cacheRecords('general', [{ value: 'Banana Prata', label: 'Banana Prata', category: 'Produto' }]);

    let fetchCalled = false;
    const prevFetch = globalThis.fetch;
    globalThis.fetch = async () => {
        fetchCalled = true;
        return { ok: true, json: async () => ({ items: [] }) };
    };

    try {
        const engine = new SuggestionEngine({ storage, suggestionsUrl: 'https://sgc.test/org/sgc-keyboard/suggestions' });
        let emitted = [];
        engine.request({ query: 'ban', word: 'ban', context: 'general', moduleName: 'general' }, (items) => {
            emitted = items;
        });
        assert.equal(emitted.some((item) => item.value === 'Banana Prata'), false);
        assert.equal(fetchCalled, false);
        engine.cancelPending();
    } finally {
        globalThis.fetch = prevFetch;
    }
});

test('Keyboard outside tap logic ignores scroll/drag gestures and closes only on clean tap', async () => {
    const { KeyboardManager } = await import('../../resources/js/sgc-keyboard/keyboard-manager.js');
    let closedCount = 0;
    const fakeManager = {
        _outsideTap: null,
        mobile: { visible: true },
        contextManager: { isSupported: () => false },
        _isInteractiveOutsideTarget: () => false,
        _closeMobile: () => { closedCount += 1; },
        _extractEventPoint: KeyboardManager.prototype._extractEventPoint,
        _startOutsideTap: KeyboardManager.prototype._startOutsideTap,
        _trackOutsideMove: KeyboardManager.prototype._trackOutsideMove,
        _finishOutsideTap: KeyboardManager.prototype._finishOutsideTap,
    };

    const nonInteractive = { tagName: 'DIV', closest: () => null };

    // Caso 1: usuário toca e desliza (scroll) -> NÃO fecha
    fakeManager._startOutsideTap({ clientX: 100, clientY: 200, pointerId: 1 });
    fakeManager._trackOutsideMove({ clientX: 100, clientY: 245, pointerId: 1 });
    assert.equal(fakeManager._finishOutsideTap({ clientX: 100, clientY: 245, pointerId: 1, target: nonInteractive }), false);
    assert.equal(closedCount, 0);

    // Caso 2: toque limpo sem deslize -> FECHA
    fakeManager._startOutsideTap({ clientX: 100, clientY: 200, pointerId: 2 });
    assert.equal(fakeManager._finishOutsideTap({ clientX: 102, clientY: 201, pointerId: 2, target: nonInteractive }), true);
    assert.equal(closedCount, 1);

    // Caso 3: evento de scroll ocorreu antes de soltar -> NÃO fecha
    fakeManager._startOutsideTap({ clientX: 100, clientY: 200, pointerId: 3 });
    fakeManager._outsideTap.moved = true;
    assert.equal(fakeManager._finishOutsideTap({ clientX: 100, clientY: 200, pointerId: 3, target: nonInteractive }), false);
    assert.equal(closedCount, 1);
});

test('InputAdapter armTree arms matching inputs, disarms non-matching previously armed ones, and handles invalid roots', () => {
    const adapter = new InputAdapter();
    const textInput = createAttrElement('INPUT', 'text', {});
    const fileInput = createAttrElement('INPUT', 'file', {});
    const textarea = createAttrElement('TEXTAREA', '', {});
    const staleArmed = createAttrElement('INPUT', 'text', { inputmode: 'decimal' });

    // Pre-arm staleArmed so armTree disarms it when predicate returns false
    adapter.armElement(staleArmed);
    assert.equal(staleArmed.getAttribute('inputmode'), 'none');

    const root = {
        matches: (sel) => sel.includes('input'),
        querySelectorAll: (sel) => (sel === 'input, textarea' ? [textInput, fileInput, textarea, staleArmed] : []),
    };
    const rootIsText = false;
    root.matches = () => rootIsText;

    const predicate = (el) => el === textInput || el === textarea;

    assert.doesNotThrow(() => adapter.armTree(null, predicate));
    assert.doesNotThrow(() => adapter.armTree({}, predicate));

    adapter.armTree(root, predicate);
    assert.equal(textInput.getAttribute('inputmode'), 'none');
    assert.equal(textInput.getAttribute('virtualkeyboardpolicy'), 'manual');
    assert.equal(textInput.readOnly, true);
    assert.equal(textarea.getAttribute('inputmode'), 'none');
    assert.equal(textarea.getAttribute('virtualkeyboardpolicy'), 'manual');
    assert.equal(textarea.readOnly, true);
    assert.equal(fileInput.hasAttribute('inputmode'), false);
    assert.equal(staleArmed.getAttribute('inputmode'), 'decimal');
    assert.equal(staleArmed.hasAttribute('data-sgc-orig-inputmode'), false);
    assert.equal(staleArmed.readOnly, false);

    const disarmRoot = {
        matches: () => false,
        querySelectorAll: () => [textInput, textarea],
    };
    adapter.disarmTree(disarmRoot);
    assert.equal(textInput.hasAttribute('inputmode'), false);
    assert.equal(textInput.readOnly, false);
    assert.equal(textarea.hasAttribute('inputmode'), false);
    assert.equal(textarea.readOnly, false);
});

test('KeyboardManager uses CloseWatcher without history API to close transient UI then keyboard', async () => {
    const { KeyboardManager } = await import('../../resources/js/sgc-keyboard/keyboard-manager.js');
    const prevWindow = globalThis.window;
    const watchers = [];

    class FakeCloseWatcher {
        constructor() {
            this.listeners = new Map();
            this.destroyed = false;
            watchers.push(this);
        }
        addEventListener(type, fn) {
            this.listeners.set(type, fn);
        }
        emitClose() {
            this.listeners.get('close')?.();
        }
        destroy() {
            this.destroyed = true;
        }
    }

    globalThis.window = { CloseWatcher: FakeCloseWatcher };

    try {
        let transientOpen = true;
        let closedBlur = [];
        const manager = {
            _closeWatcher: null,
            mobile: {
                visible: true,
                closeTransientUi: () => {
                    if (!transientOpen) return false;
                    transientOpen = false;
                    return true;
                },
            },
            _attachCloseWatcher: KeyboardManager.prototype._attachCloseWatcher,
            _onCloseWatcherClose: KeyboardManager.prototype._onCloseWatcherClose,
            _destroyCloseWatcher: KeyboardManager.prototype._destroyCloseWatcher,
            _closeMobile: (blur) => {
                manager._destroyCloseWatcher();
                manager.mobile.visible = false;
                closedBlur.push(blur);
            },
        };

        manager._attachCloseWatcher();
        manager._attachCloseWatcher(); // idempotente: reutiliza o mesmo watcher
        assert.equal(watchers.length, 1);

        // 1º Back fecha UI transitória (ex.: acentos/ferramentas) e re-arma CloseWatcher
        watchers[0].emitClose();
        assert.equal(transientOpen, false);
        assert.equal(manager.mobile.visible, true);
        assert.equal(watchers.length, 2);
        assert.equal(closedBlur.length, 0);

        // 2º Back fecha o teclado com blur=true
        watchers[1].emitClose();
        assert.equal(manager.mobile.visible, false);
        assert.deepEqual(closedBlur, [true]);
        assert.equal(manager._closeWatcher, null);

        // Fechamento manual destrói watcher ativo sem vazar
        manager.mobile.visible = true;
        manager._attachCloseWatcher();
        assert.equal(watchers.length, 3);
        manager._closeMobile(false);
        assert.equal(watchers[2].destroyed, true);
        assert.equal(manager._closeWatcher, null);
    } finally {
        globalThis.window = prevWindow;
    }
});

test('KeyboardManager _handleEnter dispatches Enter, disarms form, and respects preventDefault', async () => {
    const { KeyboardManager } = await import('../../resources/js/sgc-keyboard/keyboard-manager.js');

    const runScenario = ({ preventDefault = false, method = 'get', enterHint = 'search' } = {}) => {
        const prevKeyboardEvent = globalThis.KeyboardEvent;
        globalThis.KeyboardEvent = class FakeKeyboardEvent {
            constructor(type, init = {}) {
                this.type = type;
                this.key = init.key || '';
                this.code = init.code || '';
                this.keyCode = init.keyCode || 0;
                this.which = init.which || 0;
                this.bubbles = Boolean(init.bubbles);
                this.cancelable = Boolean(init.cancelable);
                this.defaultPrevented = false;
            }
            preventDefault() {
                if (this.cancelable) this.defaultPrevented = true;
            }
        };
        try {
            const events = [];
            let disarmed = false;
            let closed = false;
            let closedOpts = null;
            let submitted = false;
            const form = {
                method,
                getAttribute: (name) => (name === 'method' ? method : null),
                requestSubmit: () => { submitted = true; },
            };
            const el = {
                form,
                getAttribute: (name) => (name === 'enterkeyhint' ? enterHint : null),
                dispatchEvent: (ev) => {
                    events.push(ev.type);
                    if (preventDefault && ev.type === 'keydown' && typeof ev.preventDefault === 'function') {
                        ev.preventDefault();
                    }
                    return true;
                },
                closest: () => form,
            };
            const fakeManager = {
                activeContext: { tag: 'INPUT', type: 'search', element: el },
                adapter: {
                    insertText: () => {},
                    disarmTree: (f) => { if (f === form) disarmed = true; },
                },
                _closeMobile: (blur, opts) => { closed = blur; closedOpts = opts; },
            };
            KeyboardManager.prototype._handleEnter.call(fakeManager);
            return { events, disarmed, closed, closedOpts, submitted };
        } finally {
            globalThis.KeyboardEvent = prevKeyboardEvent;
        }
    };

    const allowed = runScenario({ preventDefault: false });
    assert.deepEqual(allowed.events, ['keydown', 'keyup']);
    assert.equal(allowed.disarmed, true);
    assert.equal(allowed.closed, true);
    assert.equal(allowed.closedOpts?.suppressGhostClick, true);
    assert.equal(allowed.submitted, true);

    const prevented = runScenario({ preventDefault: true });
    assert.deepEqual(prevented.events, ['keydown', 'keyup']);
    assert.equal(prevented.disarmed, true);
    assert.equal(prevented.closed, true);
    assert.equal(prevented.submitted, false);

    // Search input inside an unrelated POST form (without explicit enterkeyhint="search") must NOT submit POST
    const postForm = runScenario({ method: 'post', enterHint: '' });
    assert.equal(postForm.disarmed, false);
    assert.equal(postForm.closed, true);
    assert.equal(postForm.closedOpts?.suppressGhostClick, true);
    assert.equal(postForm.submitted, false);
});

test('KeyboardManager suppresses delayed ghost click after closing from inside keyboard', async () => {
    const { KeyboardManager } = await import('../../resources/js/sgc-keyboard/keyboard-manager.js');
    const manager = {
        _suppressGhostClickUntil: 0,
        _destroyCloseWatcher: () => {},
        _syncKeyboardViewportState: () => {},
        mobile: { visible: true, close: () => { manager.mobile.visible = false; } },
        adapter: { clearActiveField: () => {}, clearPadding: () => {}, restoreNativeIme: () => {} },
        device: { shouldUseVirtualKeyboard: () => true },
        activeContext: { element: null },
    };

    // Closing from outside tap (suppressGhostClick = false) must NOT arm ghost-click guard
    KeyboardManager.prototype._closeMobile.call(manager, false);
    assert.equal(manager._suppressGhostClickUntil, 0);

    // Closing from inside keyboard (Buscar / ✓ / grip) MUST arm ghost-click guard
    manager.mobile.visible = true;
    KeyboardManager.prototype._closeMobile.call(manager, true, { suppressGhostClick: true });
    assert.ok(manager._suppressGhostClickUntil > Date.now());
});

test('MobileKeyboard ensureMountHost re-parents layers into open dialog and restores them to body on close', async () => {
    const { MobileKeyboard } = await import('../../resources/js/sgc-keyboard/layouts/mobile-keyboard.js');
    const prevDocument = globalThis.document;

    const makeNode = (tagName) => ({
        tagName,
        isConnected: true,
        parentElement: null,
        children: [],
        listeners: new Map(),
        hiddenPopoverCalls: 0,
        popoverOpen: false,
        append(...nodes) {
            nodes.forEach((node) => {
                if (node.parentElement) {
                    node.parentElement.children = node.parentElement.children.filter((c) => c !== node);
                }
                node.parentElement = this;
                this.children.push(node);
            });
        },
        matches(sel) { return sel === ':popover-open' && this.popoverOpen; },
        hidePopover() { this.popoverOpen = false; this.hiddenPopoverCalls += 1; },
        addEventListener(type, fn) { this.listeners.set(type, fn); },
        removeEventListener(type, fn) {
            if (this.listeners.get(type) === fn) this.listeners.delete(type);
        },
    });

    const body = makeNode('BODY');
    const dialog = makeNode('DIALOG');
    globalThis.document = { body, querySelectorAll: () => [dialog] };

    try {
        const root = makeNode('SECTION');
        const keyPopup = makeNode('DIV');
        const accentPopup = makeNode('DIV');
        body.append(root, keyPopup, accentPopup);
        root.popoverOpen = true;

        let closedCount = 0;
        const fakeKb = {
            root,
            keyPopup,
            accentPopup,
            visible: true,
            _mountHost: body,
            _boundHostDialog: null,
            _onHostDialogClose: null,
            onClose: () => { closedCount += 1; },
            ensureMountHost: MobileKeyboard.prototype.ensureMountHost,
        };

        fakeKb.ensureMountHost(dialog);
        assert.equal(root.parentElement, dialog);
        assert.equal(keyPopup.parentElement, dialog);
        assert.equal(accentPopup.parentElement, dialog);
        assert.equal(root.hiddenPopoverCalls, 1);
        assert.equal(fakeKb._boundHostDialog, dialog);

        // When host dialog closes externally, keyboard rescues layers back to body and closes
        dialog.listeners.get('close')();
        assert.equal(root.parentElement, body);
        assert.equal(keyPopup.parentElement, body);
        assert.equal(accentPopup.parentElement, body);
        assert.equal(closedCount, 1);
        assert.equal(fakeKb._boundHostDialog, null);
    } finally {
        globalThis.document = prevDocument;
    }
});

test('KeyboardManager _onFocusOut does not close keyboard right after a keyboard interaction', async () => {
    const { KeyboardManager } = await import('../../resources/js/sgc-keyboard/keyboard-manager.js');
    const prevDocument = globalThis.document;
    const prevSetTimeout = globalThis.setTimeout;
    let refocusCalls = 0;
    let closedCalls = 0;

    globalThis.document = { activeElement: null };
    globalThis.setTimeout = (fn) => { fn(); return 1; };

    try {
        const el = {
            isConnected: true,
            focus: () => { refocusCalls += 1; },
        };
        const fakeManager = {
            activeContext: { element: el, sensitive: false, isNumeric: true, entityContext: 'none' },
            mobile: { visible: true },
            _interactiveTapUntil: 0,
            _lastKeyboardInteractAt: Date.now(),
            contextManager: { isSupported: () => false },
            device: { shouldUseVirtualKeyboard: () => true },
            adapter: { restoreNativeIme: () => {} },
            suggestions: { cancelPending: () => {} },
            desktop: { hideSuggestions: () => {} },
            _hideReturnPill: () => {},
            _closeMobile: () => { closedCalls += 1; },
        };

        KeyboardManager.prototype._onFocusOut.call(fakeManager, { target: el });
        assert.equal(closedCalls, 0);
        assert.equal(refocusCalls, 1);
    } finally {
        globalThis.document = prevDocument;
        globalThis.setTimeout = prevSetTimeout;
    }
});

test('computeKeyboardTargetScroll aligns input ~80px below header without jitter', () => {
    // Ao abrir com input abaixo na tela: deve rolar para deixá-lo em headerBottom (64) + 80 = 144px
    const onOpen = computeKeyboardTargetScroll({
        currentScrollTop: 200,
        elementTop: 520,
        elementBottom: 568,
        viewportHeight: 844,
        keyboardHeight: 320,
        headerBottom: 64,
        offsetBelowHeader: 80,
        forceAlign: true,
    });
    assert.equal(onOpen, 576); // 200 + (520 - 144)

    // Já na faixa ideal durante digitação: retorna null para evitar jitter
    const alreadyGood = computeKeyboardTargetScroll({
        currentScrollTop: 576,
        elementTop: 150,
        elementBottom: 198,
        viewportHeight: 844,
        keyboardHeight: 320,
        headerBottom: 64,
        offsetBelowHeader: 80,
        forceAlign: false,
    });
    assert.equal(alreadyGood, null);

    // Usuário rolou para longe e voltou a digitar: re-alinha para ~80px abaixo do header
    const afterDrift = computeKeyboardTargetScroll({
        currentScrollTop: 300,
        elementTop: 420,
        elementBottom: 468,
        viewportHeight: 844,
        keyboardHeight: 320,
        headerBottom: 64,
        offsetBelowHeader: 80,
        forceAlign: false,
    });
    assert.equal(afterDrift, 576);

    // Tela baixa / landscape: faz clamp para não deixar o input atrás do teclado
    const shortViewport = computeKeyboardTargetScroll({
        currentScrollTop: 100,
        elementTop: 310,
        elementBottom: 358,
        viewportHeight: 412,
        keyboardHeight: 220,
        headerBottom: 56,
        offsetBelowHeader: 80,
        forceAlign: true,
    });
    // visibleBottom = 412 - 220 - 16 = 176 -> desiredTop = max(68, 176 - 48) = 128
    assert.equal(shortViewport, 282); // 100 + (310 - 128)
});

test('shouldCloseKeyboardOnNavigate keeps keyboard open on same-path replaceState and hashChange', () => {
    const current = 'https://sgc.test/org/associate/projects?status=active';

    assert.equal(shouldCloseKeyboardOnNavigate({
        navigationType: 'replace',
        hashChange: false,
        destination: { url: 'https://sgc.test/org/associate/projects?status=active&search=tomate' },
    }, current, true), false);

    assert.equal(shouldCloseKeyboardOnNavigate({
        navigationType: 'push',
        hashChange: true,
        destination: { url: 'https://sgc.test/org/associate/projects?status=active#deliveries' },
    }, current, true), false);

    assert.equal(shouldCloseKeyboardOnNavigate({
        navigationType: 'push',
        hashChange: false,
        destination: { url: 'https://sgc.test/org/associate/deliveries' },
    }, current, true), true);
});
