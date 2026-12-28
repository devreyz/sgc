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

const PRODUCT_RE = /(?:product|produto|alimento|mercadoria|insumo)/i;
const ASSOCIATE_RE = /(?:associate|associad|assoc\b|produtor|producer|membro|member|beneficiar|prestador|provider)/i;
const CUSTOMER_RE = /(?:customer|client|cliente|destin|escola|creche|buyer|comprador)/i;
const PROJECT_RE = /(?:project|projeto|edital|contrato|pnae|paa|faturamento)/i;
const SERVICE_RE = /(?:service|servi|servico|serviço|atividade|equipament)/i;
const ADDRESS_RE = /(?:address|enderec|endereço|bairro|district|cidade|city|\blocal\b|location|\brota\b|\broute\b)/i;
const DESC_RE = /(?:description|descri|titulo|title|assunto|subject|reason|motivo)/i;
const OBS_RE = /(?:note|notes|obs|observa|comment|coment|memo|anota)/i;
const NON_ENTITY_HINT_RE = /(?:ferramenta|\btool\b|m[oó]dulo|\bmodule\b|[aá]rea|\bmenu\b|atalho|shortcut|\bportal\b|organiza[çc][aã]o|\btenant\b|passkey|biometr|dispositivo|device|chave|op[çc][aã]o|configura[çc]|\btema\b|\btheme\b)/i;

const VALID_ENTITY_CONTEXTS = new Set([
    'product', 'associate', 'customer', 'service', 'project',
    'address', 'description', 'observation', 'general', 'none',
]);

function getLabelText(el) {
    if (!el) return '';
    if (el.id && typeof document !== 'undefined' && typeof document.querySelector === 'function') {
        try {
            const explicit = document.querySelector(`label[for="${CSS.escape(el.id)}"]`);
            if (explicit) return explicit.textContent.trim();
        } catch {}
    }
    const parentLabel = typeof el.closest === 'function' ? el.closest('label') : null;
    if (parentLabel) {
        const span = parentLabel.querySelector('span');
        return (span ? span.textContent : parentLabel.textContent).trim();
    }
    return '';
}

function getModalTitleText(el) {
    if (!el || typeof el.closest !== 'function') return '';
    const container = el.closest('dialog, [role="dialog"], .modal-box, .modal-overlay, .pr-sheet, .pam-modal-card, .dm-box, .em-box, .dr-panel, .acc-dialog, .billing-dialog');
    if (!container || typeof container.querySelector !== 'function') return '';
    const titleEl = container.querySelector('.modal-title, .pr-sheet-title, .acc-dialog-head strong, .billing-dialog-head h3, h1, h2, h3, h4');
    return titleEl ? String(titleEl.textContent || '').trim() : '';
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
    constructor({ routeName = '', pathname = null } = {}) {
        this.routeName = String(routeName || '');
        this.pathnameOverride = pathname !== null ? String(pathname) : null;
    }

    _getPathname() {
        if (this.pathnameOverride !== null) return this.pathnameOverride;
        if (typeof window !== 'undefined' && window.location) {
            return String(window.location.pathname || '');
        }
        return '';
    }

    resolveModule(el, pathname = this._getPathname()) {
        const explicit = String(el?.dataset?.sgcContext || '').trim().toLowerCase();
        if (explicit && explicit !== 'general') {
            return explicit;
        }

        const route = this.routeName.toLowerCase();
        const path = String(pathname || '').toLowerCase();
        const combined = `${route} ${path}`;

        if (/pre[-_]?distribui/.test(combined) || el?.closest?.('[data-pre-distributions]')) {
            return 'pre-distributions';
        }
        if (/services?\/expenses|service[-_]?expense|despes/.test(combined)) {
            return 'services-expenses';
        }
        if (/\/provider|prestador/.test(combined)) {
            return 'provider';
        }
        if (/\/services?\b|gestao[-_]?servicos|service[-_]?order|\bos\b/.test(combined)
            || el?.closest?.('.services-campo, .cm-page, .svc-dashboard')) {
            return 'services';
        }
        if (/accounting|contabil|billing|faturament|invoice|fiscal|origem/.test(combined)
            || el?.closest?.('[data-accounting-page]')) {
            return 'accounting';
        }
        if (/delivery|entreg|producer-receipt|associate-limit|limites/.test(combined)
            || el?.closest?.('.delivery-campo')) {
            return 'delivery';
        }
        if (/\bpdv\b|cashier|caixa/.test(combined)) {
            return 'pdv';
        }
        if (/\/associate\b|carteirinha|associado/.test(combined)) {
            return 'associate';
        }
        if (/\/buyer\b|comprador/.test(combined)) {
            return 'buyer';
        }
        if (/secretary|secretaria/.test(combined)) {
            return 'secretary';
        }

        const prefix = route.split('.')[0];
        if (['delivery', 'accounting', 'services', 'provider', 'pdv', 'associate', 'buyer', 'secretary'].includes(prefix)) {
            return prefix;
        }
        return 'general';
    }

    resolvePageSection(pathname = this._getPathname()) {
        const combined = `${this.routeName} ${pathname || ''}`.toLowerCase();
        if (/limit|cota|quota/.test(combined)) return 'limits';
        if (/receipt|comprovant/.test(combined)) return 'receipts';
        if (/expense|despes/.test(combined)) return 'expenses';
        if (/billing|faturament|invoice/.test(combined)) return 'billing';
        if (/order|ordem/.test(combined)) return 'orders';
        if (/delivery|entreg|register/.test(combined)) return 'deliveries';
        return '';
    }

    isSupported(el) {
        if (!el || !el.tagName) return false;
        if (typeof HTMLElement !== 'undefined' && !(el instanceof HTMLElement)) return false;
        const tag = el.tagName;
        if (tag !== 'INPUT' && tag !== 'TEXTAREA') return false;
        if (el.disabled || (el.readOnly && !el.hasAttribute?.('data-sgc-kb-readonly'))) return false;
        if (el.classList?.contains('sgc-native-control-hidden')) return false;
        if (el.hasAttribute?.('data-sgc-keyboard-ignore')) return false;
        if (el.dataset?.sgcKeyboard === 'off') return false;
        if (el.closest?.('.sgc-kb-root, .sgc-ui-popover, .fi-body, [data-sgc-keyboard-ignore]')) return false;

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
        const modalTitle = getModalTitleText(el);
        const hint = [
            el.dataset?.sgcKeyboard,
            el.dataset?.sgcContext,
            el.dataset?.sgcSuggestions,
            el.name,
            el.id,
            el.placeholder,
            el.getAttribute?.('aria-label'),
            label,
            modalTitle,
        ].filter(Boolean).join(' ');

        const origInputModeAttr = el.getAttribute?.('data-sgc-orig-inputmode');
        const inputMode = origInputModeAttr !== null && origInputModeAttr !== undefined
            ? (origInputModeAttr === '__none__' ? '' : String(origInputModeAttr).toLowerCase())
            : String(el.getAttribute?.('inputmode') || '').toLowerCase();
        const explicitKind = (el.dataset?.sgcKeyboard || '').toLowerCase();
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

        // 3. Módulo e seção da página atual
        const pathname = this._getPathname();
        const moduleName = this.resolveModule(el, pathname);
        const pageSection = this.resolvePageSection(pathname);

        // 4. Contexto semântico de sugestões (input + página atual)
        const explicitSuggestion = (el.dataset?.sgcSuggestions || '').toLowerCase();
        let entityContext = '';

        if (sensitive || inputKind === 'email' || type === 'url' || type === 'tel') {
            entityContext = 'none';
        } else if (VALID_ENTITY_CONTEXTS.has(explicitSuggestion)) {
            entityContext = explicitSuggestion;
        } else if (explicitKind && VALID_ENTITY_CONTEXTS.has(explicitKind)) {
            entityContext = explicitKind;
        } else if (
            NON_ENTITY_HINT_RE.test(hint)
            || el.hasAttribute?.('data-home-search')
            || el.closest?.('.campo-home, .ca-page')
        ) {
            entityContext = 'none';
        } else if (PRODUCT_RE.test(hint)) {
            entityContext = 'product';
        } else if (ASSOCIATE_RE.test(hint)) {
            entityContext = 'associate';
        } else if (CUSTOMER_RE.test(hint)) {
            entityContext = 'customer';
        } else if (PROJECT_RE.test(hint)) {
            entityContext = 'project';
        } else if (SERVICE_RE.test(hint)) {
            entityContext = 'service';
        } else if (ADDRESS_RE.test(hint)) {
            entityContext = 'address';
        } else if (OBS_RE.test(hint) || tag === 'TEXTAREA') {
            entityContext = 'observation';
        } else if (DESC_RE.test(hint)) {
            entityContext = 'description';
        } else {
            // Fallback inteligente baseado na página atual (ex.: campos de busca/filtro genéricos)
            const pathLower = `${this.routeName} ${pathname}`.toLowerCase();
            if (pageSection === 'limits' || pageSection === 'receipts' || /associat|produtor|membro/.test(pathLower)) {
                entityContext = 'associate';
            } else if (moduleName === 'delivery' || moduleName === 'pre-distributions') {
                entityContext = 'product';
            } else if (moduleName === 'accounting') {
                entityContext = CUSTOMER_RE.test(label) ? 'customer' : 'project';
            } else if (moduleName === 'services-expenses') {
                entityContext = 'description';
            } else if (moduleName === 'services' || moduleName === 'provider') {
                entityContext = 'service';
            } else if (moduleName === 'pdv') {
                entityContext = 'product';
            } else if (type === 'search') {
                entityContext = 'none';
            } else {
                entityContext = 'general';
            }
        }

        // 5. Contexto operacional (ex.: Produto, Recebido, Distribuído, Saldo)
        const opContainer = el.closest?.('[data-sgc-product], [data-sgc-balance], [data-sgc-received]');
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
            pageSection,
            sensitive,
            operationalMeta,
            defaultKeyboardMode: isNumeric ? 'numeric' : 'text',
        };
    }
}
