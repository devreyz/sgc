/**
 * SGC Keyboard — ContextManager
 * Analisa o campo ativo e identifica tipo de entrada, módulo, entidade, unidade,
 * precisão decimal, limites, sensibilidade e contexto operacional (ex.: saldo de entrega).
 */

const UNSUPPORTED_TYPES = new Set([
    'hidden', 'checkbox', 'radio', 'file', 'date', 'datetime-local',
    'month', 'week', 'time', 'color', 'range', 'submit', 'button', 'reset', 'image',
]);

const SENSITIVE_NAME_RE = /(?:password|passwd|senha|secret|token|csrf|otp|pin\b|cpf|cnpj|rg\b|pix|bank|banco|agencia|agency|conta|account|card|cartao|cvv|iban)/i;

const MONEY_RE = /(?:valor|value|price|preco|preço|amount|cost|custo|fee|taxa|desconto|discount|total|rate|tarifa|saldo|balance|paid|pago|recebid|bruto|liquido|líquido)/i;
const PERCENT_RE = /(?:percent|porcent|aliquota|alíquota|desconto_pct|pct\b|%)/i;
const QTY_RE = /(?:qty|quant|quantidade|peso|weight|kg|ton|litro|volume|hora|hour|horim|meter|medida|area|área)/i;

const PRODUCT_RE = /(?:product|produto|item|alimento|mercadoria|insumo)/i;
const ASSOCIATE_RE = /(?:associate|associad|produtor|producer|membro|member|beneficiar|prestador|provider)/i;
const CUSTOMER_RE = /(?:customer|client|cliente|destin|escola|creche|organiz|org\b|buyer|comprador)/i;
const SERVICE_RE = /(?:service|servi|servico|serviço|atividade|equipament)/i;
const ADDRESS_RE = /(?:address|enderec|endereço|bairro|district|cidade|city|local|location|rota|route)/i;
const DESC_RE = /(?:description|descri|titulo|title|assunto|subject|reason|motivo)/i;
const OBS_RE = /(?:note|notes|obs|observa|comment|coment|memo|anota)/i;

function getLabelText(el) {
    if (!el) return '';
    if (el.id) {
        try {
            const explicit = document.querySelector(`label[for="${CSS.escape(el.id)}"]`);
            if (explicit) return explicit.textContent.trim();
        } catch {}
    }
    const parentLabel = el.closest('label');
    if (parentLabel) {
        const span = parentLabel.querySelector('span');
        return (span ? span.textContent : parentLabel.textContent).trim();
    }
    return '';
}

function decimalsFromStep(stepAttr) {
    if (!stepAttr || stepAttr === 'any') return null;
    const match = /\.(\d+)$/.exec(String(stepAttr));
    return match ? match[1].length : 0;
}

function parseFinite(val) {
    if (val === null || val === undefined || val === '') return null;
    const num = Number(String(val).replace(',', '.'));
    return Number.isFinite(num) ? num : null;
}

export class ContextManager {
    constructor({ routeName = '' } = {}) {
        this.routeName = String(routeName || '');
    }

    isSupported(el) {
        if (!el || !(el instanceof HTMLElement)) return false;
        const tag = el.tagName;
        if (tag !== 'INPUT' && tag !== 'TEXTAREA') return false;
        if (el.disabled || el.readOnly) return false;
        if (el.classList.contains('sgc-native-control-hidden')) return false;
        if (el.hasAttribute('data-sgc-keyboard-ignore')) return false;
        if (el.dataset.sgcKeyboard === 'off') return false;
        if (el.closest('.sgc-kb-root, .sgc-ui-popover, .fi-body, [data-sgc-keyboard-ignore]')) return false;

        if (tag === 'INPUT') {
            const type = (el.type || 'text').toLowerCase();
            if (UNSUPPORTED_TYPES.has(type)) return false;
            // Senhas SEMPRE usam teclado nativo do sistema por segurança
            if (type === 'password') return false;
        }

        return true;
    }

    isSensitive(el) {
        if (!el) return true;
        if ((el.type || '').toLowerCase() === 'password') return true;
        const ac = (el.getAttribute('autocomplete') || '').toLowerCase();
        if (ac.includes('password') || ac.startsWith('cc-') || ac === 'one-time-code') return true;
        if (el.hasAttribute('data-sgc-sensitive')) return true;

        const hint = [
            el.name,
            el.id,
            el.getAttribute('aria-label'),
            el.placeholder,
            getLabelText(el),
        ].filter(Boolean).join(' ');

        return SENSITIVE_NAME_RE.test(hint);
    }

    analyze(el) {
        if (!this.isSupported(el)) return null;

        const tag = el.tagName;
        const type = tag === 'TEXTAREA' ? 'textarea' : (el.type || 'text').toLowerCase();
        const label = getLabelText(el);
        const hint = [
            el.dataset.sgcKeyboard,
            el.dataset.sgcContext,
            el.dataset.sgcSuggestions,
            el.name,
            el.id,
            el.placeholder,
            el.getAttribute('aria-label'),
            label,
        ].filter(Boolean).join(' ');

        const inputMode = (el.getAttribute('inputmode') || '').toLowerCase();
        const explicitKind = (el.dataset.sgcKeyboard || '').toLowerCase();
        const sensitive = this.isSensitive(el);

        // 1. Determinar tipo de teclado / entrada
        let inputKind = 'text';
        if (['money', 'currency', 'monetary'].includes(explicitKind)) {
            inputKind = 'money';
        } else if (['quantity', 'qty', 'weight', 'measure'].includes(explicitKind)) {
            inputKind = 'quantity';
        } else if (['percent', 'percentage'].includes(explicitKind)) {
            inputKind = 'percent';
        } else if (['number', 'numeric', 'decimal'].includes(explicitKind)) {
            inputKind = 'decimal';
        } else if (['integer', 'int'].includes(explicitKind)) {
            inputKind = 'integer';
        } else if (type === 'number') {
            if (PERCENT_RE.test(hint)) inputKind = 'percent';
            else if (MONEY_RE.test(hint)) inputKind = 'money';
            else if (QTY_RE.test(hint)) inputKind = 'quantity';
            else if (el.getAttribute('step') === '1') inputKind = 'integer';
            else inputKind = 'decimal';
        } else if (inputMode === 'decimal') {
            if (PERCENT_RE.test(hint)) inputKind = 'percent';
            else if (MONEY_RE.test(hint)) inputKind = 'money';
            else inputKind = 'quantity';
        } else if (inputMode === 'numeric') {
            inputKind = 'integer';
        } else if (type === 'email') {
            inputKind = 'email';
        } else if (type === 'search') {
            inputKind = 'search';
        } else if (type === 'tel') {
            inputKind = 'integer';
        }

        const isNumeric = ['money', 'quantity', 'percent', 'decimal', 'integer'].includes(inputKind);

        // 2. Unidade e precisão decimal
        const unit = el.dataset.sgcUnit
            || (inputKind === 'money' ? 'R$' : inputKind === 'percent' ? '%' : /\bkg\b/i.test(hint) ? 'kg' : /\blitro|\bl\b/i.test(hint) ? 'L' : /\bhora/i.test(hint) ? 'h' : '');

        const stepDecimals = decimalsFromStep(el.dataset.sgcStep || el.getAttribute('step'));
        const explicitDecimals = parseFinite(el.dataset.sgcDecimals);
        let decimals = 2;
        if (explicitDecimals !== null) {
            decimals = Math.max(0, Math.min(6, Math.trunc(explicitDecimals)));
        } else if (stepDecimals !== null) {
            decimals = stepDecimals;
        } else if (inputKind === 'integer') {
            decimals = 0;
        } else if (inputKind === 'quantity') {
            decimals = 3;
        } else if (inputKind === 'money') {
            decimals = 2;
        }

        const min = parseFinite(el.dataset.sgcMin ?? el.getAttribute('min'));
        const max = parseFinite(el.dataset.sgcMax ?? el.getAttribute('max'));
        const step = parseFinite(el.dataset.sgcStep ?? el.getAttribute('step'))
            || (decimals > 0 ? Number((10 ** -decimals).toFixed(decimals)) : 1);

        // 3. Contexto semântico de sugestões
        let entityContext = (el.dataset.sgcSuggestions || '').toLowerCase();
        if (!['product', 'associate', 'customer', 'service', 'address', 'description', 'observation', 'general'].includes(entityContext)) {
            if (explicitKind && ['product', 'associate', 'customer', 'service', 'address', 'description', 'observation'].includes(explicitKind)) {
                entityContext = explicitKind;
            } else if (PRODUCT_RE.test(hint)) {
                entityContext = 'product';
            } else if (ASSOCIATE_RE.test(hint)) {
                entityContext = 'associate';
            } else if (CUSTOMER_RE.test(hint)) {
                entityContext = 'customer';
            } else if (SERVICE_RE.test(hint)) {
                entityContext = 'service';
            } else if (ADDRESS_RE.test(hint)) {
                entityContext = 'address';
            } else if (OBS_RE.test(hint) || tag === 'TEXTAREA') {
                entityContext = 'observation';
            } else if (DESC_RE.test(hint)) {
                entityContext = 'description';
            } else {
                entityContext = 'general';
            }
        }

        // 4. Módulo de origem
        const moduleName = el.dataset.sgcContext
            || (this.routeName.split('.')[0] || '')
            || (el.closest('[data-accounting-page]') ? 'accounting'
                : el.closest('[data-pre-distributions]') ? 'pre-distributions'
                    : el.closest('.delivery-campo') ? 'delivery'
                        : el.closest('.services-campo, .cm-page, .svc-dashboard') ? 'services'
                            : 'general');

        // 5. Contexto operacional (ex.: Produto, Recebido, Distribuído, Saldo)
        const opContainer = el.closest('[data-sgc-product], [data-sgc-balance], [data-sgc-received]');
        const operationalMeta = opContainer ? {
            product: opContainer.dataset.sgcProduct || '',
            unit: opContainer.dataset.sgcUnit || unit,
            received: parseFinite(opContainer.dataset.sgcReceived),
            distributed: parseFinite(opContainer.dataset.sgcDistributed),
            balance: parseFinite(opContainer.dataset.sgcBalance),
        } : (el.dataset.sgcProduct || el.dataset.sgcBalance ? {
            product: el.dataset.sgcProduct || '',
            unit,
            received: parseFinite(el.dataset.sgcReceived),
            distributed: parseFinite(el.dataset.sgcDistributed),
            balance: parseFinite(el.dataset.sgcBalance),
        } : null);

        return {
            element: el,
            tag,
            type,
            label: label || el.getAttribute('aria-label') || el.placeholder || el.name || 'Campo',
            name: el.name || '',
            inputKind,
            isNumeric,
            allowNegative: min === null || min < 0,
            unit,
            decimals,
            min,
            max,
            step,
            entityContext,
            moduleName,
            sensitive,
            operationalMeta,
            defaultKeyboardMode: isNumeric ? 'numeric' : 'text',
        };
    }
}
