/**
 * SGC Keyboard — Gadgets Utilitários Compartilhados (Mobile + Desktop)
 * 1. Calculadora   2. Porcentagem   3. Conversor   4. Somatório
 * 5. Regra de três 6. Divisão proporcional   7. Arredondamento   8. Histórico
 *
 * Funções matemáticas puras exportadas para testes automatizados.
 */
import { evaluateExpression, previewExpression, roundDecimal, formatBr, formatForInput } from '../calculator-engine.js';

/* ========================== FUNÇÕES PURAS ========================== */

export function parseLocaleNumber(raw) {
    const clean = String(raw ?? '').trim().replace(/\s/g, '').replace(',', '.');
    if (!clean) return NaN;
    const num = Number(clean);
    return Number.isFinite(num) ? num : NaN;
}

export function calcPercentage(mode, base, pct) {
    if (!Number.isFinite(base) || !Number.isFinite(pct)) return { ok: false, error: 'Informe valores válidos' };
    if (mode === 'discount') return { ok: true, value: roundDecimal(base - (base * pct) / 100, 6), label: `${formatBr(base, 2, { trimZeros: true })} − ${formatBr(pct, 2, { trimZeros: true })}%` };
    if (mode === 'increase') return { ok: true, value: roundDecimal(base + (base * pct) / 100, 6), label: `${formatBr(base, 2, { trimZeros: true })} + ${formatBr(pct, 2, { trimZeros: true })}%` };
    if (mode === 'of') return { ok: true, value: roundDecimal((base * pct) / 100, 6), label: `${formatBr(pct, 2, { trimZeros: true })}% de ${formatBr(base, 2, { trimZeros: true })}` };
    if (mode === 'ratio') {
        if (pct === 0) return { ok: false, error: 'Divisão por zero' };
        return { ok: true, value: roundDecimal((base / pct) * 100, 4), label: `${formatBr(base, 2, { trimZeros: true })} de ${formatBr(pct, 2, { trimZeros: true })} (%)` };
    }
    return { ok: false, error: 'Modo inválido' };
}

export const CONVERSION_GROUPS = {
    massa: {
        label: 'Massa',
        units: { g: { label: 'Gramas (g)', factor: 0.001 }, kg: { label: 'Quilos (kg)', factor: 1 }, t: { label: 'Toneladas (t)', factor: 1000 } },
    },
    volume: {
        label: 'Volume',
        units: { mL: { label: 'Mililitros (mL)', factor: 0.001 }, L: { label: 'Litros (L)', factor: 1 } },
    },
    unidades: {
        label: 'Unidades',
        units: { un: { label: 'Unidade (un)', factor: 1 }, dz: { label: 'Dúzia (12 un)', factor: 12 }, cx12: { label: 'Caixa (12 un)', factor: 12 }, cx24: { label: 'Caixa (24 un)', factor: 24 } },
    },
    tempo: {
        label: 'Tempo',
        units: { min: { label: 'Minutos (min)', factor: 1 / 60 }, h: { label: 'Horas (h)', factor: 1 } },
    },
    area: {
        label: 'Área',
        units: { m2: { label: 'm²', factor: 1 }, ha: { label: 'Hectare (ha)', factor: 10000 } },
    },
};

export function convertUnit(groupKey, value, fromUnit, toUnit) {
    const group = CONVERSION_GROUPS[groupKey];
    if (!group) return { ok: false, error: 'Categoria inválida' };
    const from = group.units[fromUnit];
    const to = group.units[toUnit];
    if (!from || !to || !Number.isFinite(value)) return { ok: false, error: 'Conversão inválida' };
    const baseVal = value * from.factor;
    const converted = roundDecimal(baseVal / to.factor, 6);
    return { ok: true, value: converted };
}

export function calcRuleOfThree(a, b, c) {
    if (!Number.isFinite(a) || !Number.isFinite(b) || !Number.isFinite(c)) return { ok: false, error: 'Preencha os 3 valores' };
    if (a === 0) return { ok: false, error: 'O primeiro valor não pode ser zero' };
    return { ok: true, value: roundDecimal((b * c) / a, 6) };
}

/**
 * Divide `total` proporcionalmente aos `weights`, distribuindo o resíduo
 * de arredondamento no último item positivo para garantir SOMA EXATA.
 */
export function calcProportionalSplit(total, weights, decimals = 2) {
    if (!Number.isFinite(total) || !Array.isArray(weights) || weights.length === 0) {
        return { ok: false, error: 'Informe o total e ao menos um destino' };
    }
    const cleanWeights = weights.map((w) => (Number.isFinite(w) && w > 0 ? w : 0));
    const sumWeights = cleanWeights.reduce((acc, w) => acc + w, 0);
    if (sumWeights <= 0) return { ok: false, error: 'Os pesos devem somar mais que zero' };

    const roundedTotal = roundDecimal(total, decimals);
    const shares = cleanWeights.map((w) => roundDecimal((roundedTotal * w) / sumWeights, decimals));
    const sumShares = shares.reduce((acc, s) => roundDecimal(acc + s, decimals), 0);
    const diff = roundDecimal(roundedTotal - sumShares, decimals);

    if (diff !== 0) {
        let lastIdx = -1;
        for (let i = shares.length - 1; i >= 0; i--) {
            if (cleanWeights[i] > 0) { lastIdx = i; break; }
        }
        if (lastIdx >= 0) shares[lastIdx] = roundDecimal(shares[lastIdx] + diff, decimals);
    }

    return { ok: true, shares, total: roundedTotal };
}

export function calcSummation(values) {
    const valid = values.filter((v) => Number.isFinite(v));
    const total = valid.reduce((acc, v) => roundDecimal(acc + v, 6), 0);
    return { count: valid.length, total };
}

/* ========================== INTERFACE COMPARTILHADA ========================== */

export const GADGET_TABS = [
    { id: 'calculator', label: 'Calc', icon: 'ph-calculator', title: 'Calculadora' },
    { id: 'percentage', label: '%', icon: 'ph-percent', title: 'Porcentagem' },
    { id: 'converter', label: 'Conv', icon: 'ph-arrows-left-right', title: 'Conversor' },
    { id: 'summation', label: 'Soma', icon: 'ph-sigma', title: 'Somatório' },
    { id: 'rule-of-three', label: 'R3', icon: 'ph-equals', title: 'Regra de três' },
    { id: 'split', label: 'Divisão', icon: 'ph-chart-pie-slice', title: 'Divisão proporcional' },
    { id: 'rounding', label: 'Arred.', icon: 'ph-sliders', title: 'Arredondamento' },
    { id: 'history', label: 'Hist.', icon: 'ph-clock-counter-clockwise', title: 'Histórico' },
];

export class GadgetsSuite {
    constructor({ storage, onInsert, getContext, onClose }) {
        this.storage = storage;
        this.onInsert = onInsert;
        this.getContext = getContext;
        this.onClose = onClose;

        this.activeTab = 'calculator';
        this.toolsMenuOpen = false;
        this.expression = '';
        this.lastResult = null;
        this.sumItems = [];
        this.splitMode = 'equal';
        this.splitCount = 2;
        this.splitWeights = ['1', '1'];

        this.el = document.createElement('div');
        this.el.className = 'sgc-kb-gadgets';
        this._build();
    }

    _ctx() {
        return this.getContext?.() || null;
    }

    _decimals() {
        const ctx = this._ctx();
        return ctx?.isNumeric ? ctx.decimals : (this.storage?.getPrefs()?.decimals ?? 2);
    }

    _insertValue(value) {
        if (!Number.isFinite(value)) return;
        const decimals = this._decimals();
        const formatted = formatForInput(value, decimals, { useComma: false });
        this.onInsert?.(formatted, value);
    }

    _build() {
        this.contextBanner = document.createElement('div');
        this.contextBanner.className = 'sgc-kb-ctx-banner';
        this.contextBanner.hidden = true;

        this.header = document.createElement('div');
        this.header.className = 'sgc-kb-gadget-header';

        this.headerLeft = document.createElement('div');
        this.headerLeft.className = 'sgc-kb-gadget-header-left';

        this.backBtn = document.createElement('button');
        this.backBtn.type = 'button';
        this.backBtn.className = 'sgc-kb-gadget-back';
        this.backBtn.innerHTML = '<i class="ph ph-arrow-left" aria-hidden="true"></i><span>Calculadora</span>';
        this.backBtn.hidden = true;
        this.backBtn.addEventListener('pointerdown', (e) => e.preventDefault());
        this.backBtn.addEventListener('click', () => this.setTab('calculator'));

        this.headerTitle = document.createElement('strong');
        this.headerTitle.className = 'sgc-kb-gadget-title';
        this.headerTitle.textContent = 'Calculadora';

        this.headerLeft.append(this.backBtn, this.headerTitle);

        this.toolsToggle = document.createElement('button');
        this.toolsToggle.type = 'button';
        this.toolsToggle.className = 'sgc-kb-tools-toggle';
        this.toolsToggle.setAttribute('aria-expanded', 'false');
        this.toolsToggle.innerHTML = '<span>Ferramentas</span><i class="ph ph-caret-down" aria-hidden="true"></i>';
        this.toolsToggle.addEventListener('pointerdown', (e) => e.preventDefault());
        this.toolsToggle.addEventListener('click', () => this.toggleToolsMenu());

        this.header.append(this.headerLeft, this.toolsToggle);

        this.toolsMenu = document.createElement('div');
        this.toolsMenu.className = 'sgc-kb-tools-menu';
        this.toolsMenu.hidden = true;
        this.toolsMenu.setAttribute('role', 'menu');

        GADGET_TABS.filter((tab) => tab.id !== 'calculator').forEach((tab) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'sgc-kb-tools-item';
            btn.dataset.tab = tab.id;
            btn.setAttribute('role', 'menuitem');
            btn.innerHTML = `<i class="ph-fill ${tab.icon}" aria-hidden="true"></i><span>${tab.title}</span>`;
            btn.addEventListener('pointerdown', (e) => e.preventDefault());
            btn.addEventListener('click', () => this.setTab(tab.id));
            this.toolsMenu.append(btn);
        });

        this.panel = document.createElement('div');
        this.panel.className = 'sgc-kb-gadget-panel';

        this.el.append(this.contextBanner, this.header, this.toolsMenu, this.panel);
        this.render();
    }

    toggleToolsMenu(force = null) {
        this.toolsMenuOpen = force === null ? !this.toolsMenuOpen : Boolean(force);
        this.toolsMenu.hidden = !this.toolsMenuOpen;
        this.toolsToggle.classList.toggle('is-open', this.toolsMenuOpen);
        this.toolsToggle.setAttribute('aria-expanded', String(this.toolsMenuOpen));
        const icon = this.toolsToggle.querySelector('i');
        if (icon) icon.className = this.toolsMenuOpen ? 'ph ph-caret-up' : 'ph ph-caret-down';
    }

    closeToolsMenu() {
        if (!this.toolsMenuOpen) return false;
        this.toggleToolsMenu(false);
        return true;
    }

    syncContext() {
        const ctx = this._ctx();
        const op = ctx?.operationalMeta;
        if (op && (op.product || op.balance !== null)) {
            const parts = [];
            if (op.product) parts.push(`<strong>${escapeHtml(op.product)}</strong>`);
            if (op.received !== null) parts.push(`Rec: ${formatBr(op.received, ctx.decimals, { trimZeros: true })}${op.unit ? ' ' + escapeHtml(op.unit) : ''}`);
            if (op.distributed !== null) parts.push(`Dist: ${formatBr(op.distributed, ctx.decimals, { trimZeros: true })}`);
            if (op.balance !== null) parts.push(`<span>Saldo: <b>${formatBr(op.balance, ctx.decimals, { trimZeros: true })}${op.unit ? ' ' + escapeHtml(op.unit) : ''}</b></span>`);
            this.contextBanner.innerHTML = `<i class="ph-fill ph-info" aria-hidden="true"></i><div>${parts.join(' · ')}</div>`;
            this.contextBanner.hidden = false;
        } else if (ctx?.label) {
            const meta = [ctx.unit, ctx.decimals >= 0 && ctx.isNumeric ? `${ctx.decimals} dec.` : ''].filter(Boolean).join(' · ');
            this.contextBanner.innerHTML = `<i class="ph-fill ph-crosshair" aria-hidden="true"></i><div>Campo: <strong>${escapeHtml(ctx.label)}</strong>${meta ? ` · ${escapeHtml(meta)}` : ''}</div>`;
            this.contextBanner.hidden = false;
        } else {
            this.contextBanner.hidden = true;
        }
    }

    setTab(tabId) {
        this.activeTab = tabId;
        this.toggleToolsMenu(false);
        this.render();
    }

    seedFromContext() {
        const ctx = this._ctx();
        if (!ctx) return;
        const val = String(ctx.element?.value ?? '').trim();
        if (!this.expression && val && /^[0-9.,\-]+$/.test(val)) {
            this.expression = val.replace('.', ',');
            this._updateCalcDisplay();
        }
        this.syncContext();
    }

    /**
     * Recebe teclas físicas do desktop (ou toques) quando na aba Calculadora.
     */
    handleKey(key) {
        if (key === 'Escape') {
            this.onClose?.();
            return true;
        }
        if (this.activeTab !== 'calculator') return false;

        if (/^[0-9]$/.test(key)) {
            this.expression += key;
        } else if (key === ',' || key === '.') {
            this.expression += ',';
        } else if (key === '+' || key === '-' || key === '*' || key === '/' || key === '%' || key === '(' || key === ')') {
            const mapped = key === '*' ? '×' : key === '/' ? '÷' : key;
            this.expression += mapped;
        } else if (key === 'Backspace') {
            this.expression = this.expression.slice(0, -1);
        } else if (key === 'Delete' || key === 'C') {
            this.expression = '';
            this.lastResult = null;
        } else if (key === 'Enter' || key === '=') {
            this._evaluateAndSave();
            return true;
        } else {
            return false;
        }

        this._updateCalcDisplay();
        return true;
    }

    _evaluateAndSave() {
        const res = evaluateExpression(this.expression);
        if (!res.ok) {
            if (this._calcPreview) {
                this._calcPreview.textContent = res.error;
                this._calcPreview.classList.add('is-error');
            }
            return;
        }
        const decimals = this._decimals();
        const formatted = formatBr(res.value, Math.max(decimals, 2), { trimZeros: true });
        this.storage?.pushCalcHistory({ expr: this.expression, result: res.value, formatted });
        this.lastResult = res.value;
        this.expression = formatForInput(res.value, Math.max(decimals, 4), { useComma: true });
        this._updateCalcDisplay();
    }

    _updateCalcDisplay() {
        if (!this._calcExpr || !this._calcPreview) return;
        this._calcExpr.textContent = this.expression || '0';
        this._calcPreview.classList.remove('is-error');
        const preview = previewExpression(this.expression);
        if (preview !== null) {
            this.lastResult = preview;
            this._calcPreview.textContent = `= ${formatBr(preview, Math.max(this._decimals(), 2), { trimZeros: true })}`;
        } else if (!this.expression) {
            this.lastResult = null;
            this._calcPreview.textContent = '';
        } else {
            this._calcPreview.textContent = '…';
        }
        if (this._insertBtn) {
            this._insertBtn.disabled = this.lastResult === null;
        }
    }

    render() {
        this.syncContext();
        const currentTab = GADGET_TABS.find((t) => t.id === this.activeTab) || GADGET_TABS[0];
        const isCalc = currentTab.id === 'calculator';
        this.backBtn.hidden = isCalc;
        this.headerTitle.textContent = currentTab.title;
        this.toolsMenu.querySelectorAll('.sgc-kb-tools-item').forEach((btn) => {
            const active = btn.dataset.tab === this.activeTab;
            btn.classList.toggle('is-active', active);
        });

        this._calcExpr = null;
        this._calcPreview = null;
        this._insertBtn = null;

        switch (this.activeTab) {
            case 'percentage': return this._renderPercentage();
            case 'converter': return this._renderConverter();
            case 'summation': return this._renderSummation();
            case 'rule-of-three': return this._renderRuleOfThree();
            case 'split': return this._renderSplit();
            case 'rounding': return this._renderRounding();
            case 'history': return this._renderHistory();
            case 'calculator':
            default:
                return this._renderCalculator();
        }
    }

    _renderCalculator() {
        const wrap = document.createElement('div');
        wrap.className = 'sgc-kb-calc';

        const display = document.createElement('div');
        display.className = 'sgc-kb-calc-display';
        this._calcExpr = document.createElement('div');
        this._calcExpr.className = 'sgc-kb-calc-expr';
        this._calcPreview = document.createElement('div');
        this._calcPreview.className = 'sgc-kb-calc-preview';
        display.append(this._calcExpr, this._calcPreview);

        const pad = document.createElement('div');
        pad.className = 'sgc-kb-calc-pad';
        const keys = [
            { t: 'C', c: 'fn', k: 'C' },
            { t: '(', c: 'fn', k: '(' },
            { t: ')', c: 'fn', k: ')' },
            { t: '÷', c: 'op', k: '÷' },
            { t: '7', k: '7' },
            { t: '8', k: '8' },
            { t: '9', k: '9' },
            { t: '×', c: 'op', k: '×' },
            { t: '4', k: '4' },
            { t: '5', k: '5' },
            { t: '6', k: '6' },
            { t: '−', c: 'op', k: '-' },
            { t: '1', k: '1' },
            { t: '2', k: '2' },
            { t: '3', k: '3' },
            { t: '+', c: 'op', k: '+' },
            { t: '%', c: 'fn', k: '%' },
            { t: '0', k: '0' },
            { t: ',', k: ',' },
            { t: '⌫', c: 'fn', k: 'Backspace', aria: 'Apagar' },
        ];

        keys.forEach((def) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = `sgc-kb-calc-key ${def.c ? 'is-' + def.c : ''}`;
            btn.textContent = def.t;
            if (def.aria) btn.setAttribute('aria-label', def.aria);
            btn.addEventListener('pointerdown', (e) => e.preventDefault());
            btn.addEventListener('click', () => this.handleKey(def.k));
            pad.append(btn);
        });

        const actions = document.createElement('div');
        actions.className = 'sgc-kb-calc-actions';

        const eqBtn = document.createElement('button');
        eqBtn.type = 'button';
        eqBtn.className = 'sgc-kb-btn is-secondary';
        eqBtn.innerHTML = '<i class="ph-fill ph-equals" aria-hidden="true"></i> Calcular';
        eqBtn.addEventListener('pointerdown', (e) => e.preventDefault());
        eqBtn.addEventListener('click', () => this._evaluateAndSave());

        this._insertBtn = document.createElement('button');
        this._insertBtn.type = 'button';
        this._insertBtn.className = 'sgc-kb-btn is-primary';
        this._insertBtn.innerHTML = '<i class="ph-fill ph-arrow-bend-down-left" aria-hidden="true"></i> Inserir no campo';
        this._insertBtn.addEventListener('pointerdown', (e) => e.preventDefault());
        this._insertBtn.addEventListener('click', () => {
            if (this.lastResult !== null) this._insertValue(this.lastResult);
        });

        actions.append(eqBtn, this._insertBtn);
        wrap.append(display, pad, actions);
        this.panel.replaceChildren(wrap);
        this._updateCalcDisplay();
    }

    _renderPercentage() {
        const wrap = document.createElement('div');
        wrap.className = 'sgc-kb-gadget-form';
        wrap.innerHTML = `
            <div class="sgc-kb-gadget-row">
                <label class="sgc-kb-field"><span>Operação</span>
                    <select class="sgc-kb-gadget-input" data-native-select data-pct-mode>
                        <option value="discount">Desconto (−X%)</option>
                        <option value="increase">Acréscimo (+X%)</option>
                        <option value="of">X% de um valor</option>
                        <option value="ratio">Proporção (X de Y em %)</option>
                    </select>
                </label>
            </div>
            <div class="sgc-kb-gadget-row is-2">
                <label class="sgc-kb-field"><span data-pct-a-label>Valor base</span><input class="sgc-kb-gadget-input" inputmode="decimal" data-pct-a placeholder="0,00" data-sgc-keyboard-ignore></label>
                <label class="sgc-kb-field"><span data-pct-b-label>Percentual (%)</span><input class="sgc-kb-gadget-input" inputmode="decimal" data-pct-b placeholder="10" data-sgc-keyboard-ignore></label>
            </div>
            <div class="sgc-kb-gadget-result"><span data-pct-out>—</span><button type="button" class="sgc-kb-btn is-primary" data-pct-insert disabled>Inserir</button></div>
        `;
        const modeEl = wrap.querySelector('[data-pct-mode]');
        const aEl = wrap.querySelector('[data-pct-a]');
        const bEl = wrap.querySelector('[data-pct-b]');
        const aLbl = wrap.querySelector('[data-pct-a-label]');
        const bLbl = wrap.querySelector('[data-pct-b-label]');
        const out = wrap.querySelector('[data-pct-out]');
        const ins = wrap.querySelector('[data-pct-insert]');
        let currentVal = null;

        const compute = () => {
            const mode = modeEl.value;
            aLbl.textContent = mode === 'ratio' ? 'Parte (X)' : 'Valor base';
            bLbl.textContent = mode === 'ratio' ? 'Total (Y)' : 'Percentual (%)';
            const res = calcPercentage(mode, parseLocaleNumber(aEl.value), parseLocaleNumber(bEl.value));
            if (res.ok) {
                currentVal = res.value;
                out.textContent = `${formatBr(res.value, mode === 'ratio' ? 2 : Math.max(this._decimals(), 2), { trimZeros: true })}${mode === 'ratio' ? '%' : ''}`;
                ins.disabled = false;
            } else {
                currentVal = null;
                out.textContent = '—';
                ins.disabled = true;
            }
        };
        [modeEl, aEl, bEl].forEach((el) => el.addEventListener('input', compute));
        modeEl.addEventListener('change', compute);
        ins.addEventListener('click', () => this._insertValue(currentVal));
        this.panel.replaceChildren(wrap);
    }

    _renderConverter() {
        const wrap = document.createElement('div');
        wrap.className = 'sgc-kb-gadget-form';
        const groupOpts = Object.entries(CONVERSION_GROUPS).map(([k, g]) => `<option value="${k}">${g.label}</option>`).join('');
        wrap.innerHTML = `
            <div class="sgc-kb-gadget-row is-2">
                <label class="sgc-kb-field"><span>Grandeza</span><select class="sgc-kb-gadget-input" data-native-select data-conv-group>${groupOpts}</select></label>
                <label class="sgc-kb-field"><span>Valor</span><input class="sgc-kb-gadget-input" inputmode="decimal" data-conv-val placeholder="0" data-sgc-keyboard-ignore></label>
            </div>
            <div class="sgc-kb-gadget-row is-2">
                <label class="sgc-kb-field"><span>De</span><select class="sgc-kb-gadget-input" data-native-select data-conv-from></select></label>
                <label class="sgc-kb-field"><span>Para</span><select class="sgc-kb-gadget-input" data-native-select data-conv-to></select></label>
            </div>
            <div class="sgc-kb-gadget-result"><span data-conv-out>—</span><button type="button" class="sgc-kb-btn is-primary" data-conv-insert disabled>Inserir</button></div>
        `;
        const groupEl = wrap.querySelector('[data-conv-group]');
        const valEl = wrap.querySelector('[data-conv-val]');
        const fromEl = wrap.querySelector('[data-conv-from]');
        const toEl = wrap.querySelector('[data-conv-to]');
        const out = wrap.querySelector('[data-conv-out]');
        const ins = wrap.querySelector('[data-conv-insert]');
        let currentVal = null;

        const fillUnits = () => {
            const units = CONVERSION_GROUPS[groupEl.value].units;
            const opts = Object.entries(units).map(([k, u]) => `<option value="${k}">${u.label}</option>`).join('');
            fromEl.innerHTML = opts;
            toEl.innerHTML = opts;
            if (toEl.options.length > 1) toEl.selectedIndex = 1;
            compute();
        };
        const compute = () => {
            const res = convertUnit(groupEl.value, parseLocaleNumber(valEl.value), fromEl.value, toEl.value);
            if (res.ok) {
                currentVal = res.value;
                out.textContent = `${formatBr(res.value, 4, { trimZeros: true })} ${toEl.value.replace(/12|24/, '')}`;
                ins.disabled = false;
            } else {
                currentVal = null;
                out.textContent = '—';
                ins.disabled = true;
            }
        };
        groupEl.addEventListener('change', fillUnits);
        [valEl, fromEl, toEl].forEach((el) => { el.addEventListener('input', compute); el.addEventListener('change', compute); });
        ins.addEventListener('click', () => this._insertValue(currentVal));
        fillUnits();
        this.panel.replaceChildren(wrap);
    }

    _renderSummation() {
        const wrap = document.createElement('div');
        wrap.className = 'sgc-kb-gadget-form';
        wrap.innerHTML = `
            <div class="sgc-kb-gadget-row is-inline">
                <input class="sgc-kb-gadget-input" inputmode="decimal" data-sum-input placeholder="Digite um valor e pressione +" data-sgc-keyboard-ignore>
                <button type="button" class="sgc-kb-btn is-secondary" data-sum-add>Adicionar</button>
            </div>
            <div class="sgc-kb-sum-list" data-sum-list></div>
            <div class="sgc-kb-gadget-result"><span data-sum-out>Total: 0</span><div class="sgc-kb-gadget-actions"><button type="button" class="sgc-kb-btn is-secondary" data-sum-clear>Limpar</button><button type="button" class="sgc-kb-btn is-primary" data-sum-insert>Inserir total</button></div></div>
        `;
        const input = wrap.querySelector('[data-sum-input]');
        const list = wrap.querySelector('[data-sum-list]');
        const out = wrap.querySelector('[data-sum-out]');
        const ins = wrap.querySelector('[data-sum-insert]');

        const sync = () => {
            const { count, total } = calcSummation(this.sumItems);
            out.textContent = `${count} ite${count === 1 ? 'm' : 'ns'} · Total: ${formatBr(total, Math.max(this._decimals(), 2), { trimZeros: true })}`;
            ins.disabled = count === 0;
            list.innerHTML = this.sumItems.map((v, i) => `
                <span class="sgc-kb-sum-chip">${formatBr(v, 3, { trimZeros: true })} <button type="button" data-sum-rm="${i}" aria-label="Remover">×</button></span>
            `).join('') || '<small class="sgc-kb-muted">Nenhum valor adicionado.</small>';
            list.querySelectorAll('[data-sum-rm]').forEach((b) => {
                b.addEventListener('click', () => {
                    this.sumItems.splice(Number(b.dataset.sumRm), 1);
                    sync();
                });
            });
        };

        const add = () => {
            const num = parseLocaleNumber(input.value);
            if (!Number.isFinite(num)) return;
            this.sumItems.push(num);
            input.value = '';
            sync();
            input.focus();
        };

        wrap.querySelector('[data-sum-add]').addEventListener('click', add);
        input.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); add(); } });
        wrap.querySelector('[data-sum-clear]').addEventListener('click', () => { this.sumItems = []; sync(); });
        ins.addEventListener('click', () => this._insertValue(calcSummation(this.sumItems).total));
        sync();
        this.panel.replaceChildren(wrap);
    }

    _renderRuleOfThree() {
        const wrap = document.createElement('div');
        wrap.className = 'sgc-kb-gadget-form';
        wrap.innerHTML = `
            <div class="sgc-kb-gadget-row is-2">
                <label class="sgc-kb-field"><span>Se (A)</span><input class="sgc-kb-gadget-input" inputmode="decimal" data-r3-a placeholder="10" data-sgc-keyboard-ignore></label>
                <label class="sgc-kb-field"><span>Está para (B)</span><input class="sgc-kb-gadget-input" inputmode="decimal" data-r3-b placeholder="50" data-sgc-keyboard-ignore></label>
            </div>
            <div class="sgc-kb-gadget-row is-2">
                <label class="sgc-kb-field"><span>Então (C)</span><input class="sgc-kb-gadget-input" inputmode="decimal" data-r3-c placeholder="25" data-sgc-keyboard-ignore></label>
                <label class="sgc-kb-field"><span>Resultado (X)</span><div class="sgc-kb-r3-result" data-r3-out>—</div></label>
            </div>
            <div class="sgc-kb-gadget-result"><small class="sgc-kb-muted">Fórmula: (B × C) ÷ A</small><button type="button" class="sgc-kb-btn is-primary" data-r3-insert disabled>Inserir X</button></div>
        `;
        const aEl = wrap.querySelector('[data-r3-a]');
        const bEl = wrap.querySelector('[data-r3-b]');
        const cEl = wrap.querySelector('[data-r3-c]');
        const out = wrap.querySelector('[data-r3-out]');
        const ins = wrap.querySelector('[data-r3-insert]');
        let val = null;

        const compute = () => {
            const res = calcRuleOfThree(parseLocaleNumber(aEl.value), parseLocaleNumber(bEl.value), parseLocaleNumber(cEl.value));
            if (res.ok) {
                val = res.value;
                out.textContent = formatBr(res.value, Math.max(this._decimals(), 3), { trimZeros: true });
                ins.disabled = false;
            } else {
                val = null;
                out.textContent = '—';
                ins.disabled = true;
            }
        };
        [aEl, bEl, cEl].forEach((el) => el.addEventListener('input', compute));
        ins.addEventListener('click', () => this._insertValue(val));
        this.panel.replaceChildren(wrap);
    }

    _renderSplit() {
        const wrap = document.createElement('div');
        wrap.className = 'sgc-kb-gadget-form';
        wrap.innerHTML = `
            <div class="sgc-kb-gadget-row is-2">
                <label class="sgc-kb-field"><span>Total a dividir</span><input class="sgc-kb-gadget-input" inputmode="decimal" data-sp-total placeholder="100,00" data-sgc-keyboard-ignore></label>
                <label class="sgc-kb-field"><span>Partes iguais</span><input class="sgc-kb-gadget-input" type="number" min="2" max="20" value="${this.splitCount}" data-sp-count data-sgc-keyboard-ignore></label>
            </div>
            <label class="sgc-kb-field"><span>Pesos opcionais (ex.: 2, 1, 1)</span><input class="sgc-kb-gadget-input" data-sp-weights placeholder="Deixe vazio para dividir igual" data-sgc-keyboard-ignore></label>
            <div class="sgc-kb-split-results" data-sp-out></div>
        `;
        const totalEl = wrap.querySelector('[data-sp-total]');
        const countEl = wrap.querySelector('[data-sp-count]');
        const weightsEl = wrap.querySelector('[data-sp-weights]');
        const out = wrap.querySelector('[data-sp-out]');

        const compute = () => {
            const total = parseLocaleNumber(totalEl.value);
            const rawWeights = weightsEl.value.trim();
            const weights = rawWeights
                ? rawWeights.split(/[;\s,]+/).map(parseLocaleNumber).filter((n) => Number.isFinite(n))
                : Array(Math.max(2, Math.min(20, Number(countEl.value) || 2))).fill(1);
            const decimals = this._decimals();
            const res = calcProportionalSplit(total, weights, decimals);
            if (!res.ok) {
                out.innerHTML = '<small class="sgc-kb-muted">Informe o total para calcular as cotas exatas.</small>';
                return;
            }
            out.innerHTML = res.shares.map((share, idx) => `
                <button type="button" class="sgc-kb-sum-chip is-clickable" data-sp-ins="${share}" title="Inserir cota ${idx + 1}">
                    #${idx + 1}: <b>${formatBr(share, decimals, { trimZeros: false })}</b>
                </button>
            `).join('');
            out.querySelectorAll('[data-sp-ins]').forEach((b) => {
                b.addEventListener('click', () => this._insertValue(Number(b.dataset.spIns)));
            });
        };
        [totalEl, countEl, weightsEl].forEach((el) => el.addEventListener('input', compute));
        compute();
        this.panel.replaceChildren(wrap);
    }

    _renderRounding() {
        const wrap = document.createElement('div');
        wrap.className = 'sgc-kb-gadget-form';
        wrap.innerHTML = `
            <div class="sgc-kb-gadget-row is-2">
                <label class="sgc-kb-field"><span>Valor</span><input class="sgc-kb-gadget-input" inputmode="decimal" data-rnd-val placeholder="12,3456" data-sgc-keyboard-ignore></label>
                <label class="sgc-kb-field"><span>Regra</span>
                    <select class="sgc-kb-gadget-input" data-native-select data-rnd-mode>
                        <option value="half-up">Padrão</option>
                        <option value="ceil">Para cima</option>
                        <option value="floor">Para baixo</option>
                        <option value="trunc">Truncar</option>
                    </select>
                </label>
            </div>
            <div class="sgc-kb-rnd-grid" data-rnd-out></div>
        `;
        const valEl = wrap.querySelector('[data-rnd-val]');
        const modeEl = wrap.querySelector('[data-rnd-mode]');
        const out = wrap.querySelector('[data-rnd-out]');

        const ctxVal = String(this._ctx()?.element?.value ?? '').trim();
        if (ctxVal && /^[0-9.,\-]+$/.test(ctxVal)) valEl.value = ctxVal.replace('.', ',');

        const compute = () => {
            const num = parseLocaleNumber(valEl.value);
            if (!Number.isFinite(num)) {
                out.innerHTML = '<small class="sgc-kb-muted">Digite um valor para visualizar os arredondamentos.</small>';
                return;
            }
            out.innerHTML = [0, 1, 2, 3, 4].map((d) => {
                const r = roundDecimal(num, d, modeEl.value);
                return `<button type="button" class="sgc-kb-rnd-btn" data-rnd-ins="${r}"><span>${d} casa${d === 1 ? '' : 's'}</span><strong>${formatBr(r, d)}</strong></button>`;
            }).join('');
            out.querySelectorAll('[data-rnd-ins]').forEach((b) => {
                b.addEventListener('click', () => this._insertValue(Number(b.dataset.rndIns)));
            });
        };
        valEl.addEventListener('input', compute);
        modeEl.addEventListener('change', compute);
        compute();
        this.panel.replaceChildren(wrap);
    }

    _renderHistory() {
        const wrap = document.createElement('div');
        wrap.className = 'sgc-kb-gadget-form';
        const history = this.storage?.getCalcHistory() || [];
        if (!history.length) {
            wrap.innerHTML = '<div class="sgc-kb-history-empty">Nenhum cálculo recente nesta organização.</div>';
            this.panel.replaceChildren(wrap);
            return;
        }

        const list = document.createElement('div');
        list.className = 'sgc-kb-history-list';
        history.forEach((item) => {
            const row = document.createElement('div');
            row.className = 'sgc-kb-history-row';
            row.innerHTML = `
                <button type="button" class="sgc-kb-history-expr" data-load-expr><span>${escapeHtml(item.expr)}</span><strong>= ${escapeHtml(item.formatted)}</strong></button>
                <button type="button" class="sgc-kb-btn is-secondary" data-ins-hist>Inserir</button>
            `;
            row.querySelector('[data-load-expr]').addEventListener('click', () => {
                this.expression = item.expr;
                this.lastResult = item.result;
                this.setTab('calculator');
            });
            row.querySelector('[data-ins-hist]').addEventListener('click', () => this._insertValue(item.result));
            list.append(row);
        });

        const clearBtn = document.createElement('button');
        clearBtn.type = 'button';
        clearBtn.className = 'sgc-kb-btn is-secondary';
        clearBtn.textContent = 'Limpar histórico';
        clearBtn.addEventListener('click', () => {
            this.storage?.clearCalcHistory();
            this._renderHistory();
        });

        wrap.append(list, clearBtn);
        this.panel.replaceChildren(wrap);
    }
}

function escapeHtml(text) {
    return String(text ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}
