/**
 * SGC Keyboard — CalculatorEngine
 * Interpretador matemático seguro (recursive-descent parser).
 * ZERO eval(), ZERO new Function(), ZERO execução de código arbitrário.
 *
 * Suporta:
 *  - +, -, *, /, %, parênteses aninhados, sinais unários, multiplicação implícita
 *  - Separador decimal brasileiro (,) ou internacional (.)
 *  - Porcentagem intuitiva financeira: 200 - 10% = 180 | 200 + 15% = 230 | 200 * 10% = 20 | 50% = 0.5
 *  - Arredondamento decimal explícito sem artefatos de ponto flutuante (0.1 + 0.2 = 0.3)
 */

const ALLOWED_CHARS_RE = /^[0-9+\-*/×÷%().,\s]+$/;

function normalizeExpression(raw) {
    return String(raw ?? '')
        .replace(/×/g, '*')
        .replace(/÷/g, '/')
        .replace(/−/g, '-')
        .replace(/,/g, '.')
        .replace(/\s+/g, '');
}

function tokenize(expr) {
    const tokens = [];
    let i = 0;

    while (i < expr.length) {
        const ch = expr[i];

        if ((ch >= '0' && ch <= '9') || ch === '.') {
            let numStr = '';
            let seenDot = false;
            while (i < expr.length && ((expr[i] >= '0' && expr[i] <= '9') || expr[i] === '.')) {
                if (expr[i] === '.') {
                    if (seenDot) {
                        throw new Error('Número inválido');
                    }
                    seenDot = true;
                }
                numStr += expr[i];
                i += 1;
            }
            if (numStr === '.') {
                throw new Error('Número inválido');
            }
            const value = Number(numStr);
            if (!Number.isFinite(value)) {
                throw new Error('Número fora do limite');
            }
            tokens.push({ type: 'number', value });
            continue;
        }

        if (ch === '+' || ch === '-' || ch === '*' || ch === '/' || ch === '%' || ch === '(' || ch === ')') {
            // Multiplicação implícita: 2(3) => 2*(3), )( => )*(, 5%(2) => 5%*(2)
            if (ch === '(' && tokens.length > 0) {
                const prev = tokens[tokens.length - 1];
                if (prev.type === 'number' || prev.type === ')' || prev.type === '%') {
                    tokens.push({ type: '*' });
                }
            }
            tokens.push({ type: ch });
            i += 1;
            continue;
        }

        throw new Error('Caractere inválido');
    }

    return tokens;
}

function cleanFloat(value) {
    if (!Number.isFinite(value)) return value;
    // Remove ruídos típicos de IEEE-754 (ex.: 0.1 + 0.2 = 0.30000000000000004)
    const rounded = Number(value.toPrecision(12));
    return Object.is(rounded, -0) ? 0 : rounded;
}

export function roundDecimal(value, decimals = 2, mode = 'half-up') {
    if (!Number.isFinite(value)) return NaN;
    const d = Math.max(0, Math.min(8, Math.trunc(Number(decimals) || 0)));
    const factor = 10 ** d;
    const scaled = cleanFloat(value * factor);
    let result;

    switch (mode) {
        case 'ceil':
            result = Math.ceil(scaled);
            break;
        case 'floor':
            result = Math.floor(scaled);
            break;
        case 'trunc':
            result = Math.trunc(scaled);
            break;
        case 'half-up':
        default:
            result = Math.sign(scaled) * Math.floor(Math.abs(scaled) + 0.5 + 1e-12);
            break;
    }

    const finalVal = cleanFloat(result / factor);
    return Object.is(finalVal, -0) ? 0 : finalVal;
}

export function formatBr(value, decimals = 2, { trimZeros = false } = {}) {
    if (!Number.isFinite(value)) return '';
    const d = Math.max(0, Math.min(8, Math.trunc(Number(decimals) || 0)));
    const rounded = roundDecimal(value, d);
    return new Intl.NumberFormat('pt-BR', {
        minimumFractionDigits: trimZeros ? 0 : d,
        maximumFractionDigits: d,
    }).format(rounded);
}

export function formatForInput(value, decimals = 2, { useComma = false } = {}) {
    if (!Number.isFinite(value)) return '';
    const d = Math.max(0, Math.min(8, Math.trunc(Number(decimals) || 0)));
    const rounded = roundDecimal(value, d);
    const str = rounded.toFixed(d).replace(/(\.\d*?[1-9])0+$/, '$1').replace(/\.0+$/, '');
    return useComma ? str.replace('.', ',') : str;
}

export function evaluateExpression(rawInput, { decimals = null } = {}) {
    const raw = String(rawInput ?? '').trim();
    if (!raw) {
        return { ok: false, error: 'Expressão vazia' };
    }
    if (!ALLOWED_CHARS_RE.test(raw)) {
        return { ok: false, error: 'Expressão contém símbolos não permitidos' };
    }

    const expr = normalizeExpression(raw);
    let tokens;
    try {
        tokens = tokenize(expr);
    } catch (error) {
        return { ok: false, error: error.message };
    }

    if (tokens.length === 0) {
        return { ok: false, error: 'Expressão vazia' };
    }

    let pos = 0;
    const peek = () => tokens[pos] || null;
    const consume = () => tokens[pos++];

    function parseExpression() {
        let left = parseTerm();

        while (peek() && (peek().type === '+' || peek().type === '-')) {
            const op = consume().type;
            const rightNode = parseTermWithMeta();
            let right = rightNode.value;

            // Porcentagem financeira intuitiva: base ± X%
            if (rightNode.isPercent) {
                right = cleanFloat(left * right);
            }

            left = cleanFloat(op === '+' ? left + right : left - right);
        }

        return left;
    }

    function parseTermWithMeta() {
        const startPos = pos;
        const firstFactor = parseFactorWithMeta();
        let value = firstFactor.value;
        let isPercent = firstFactor.isPercent && !['*', '/'].includes(peek()?.type);

        while (peek() && (peek().type === '*' || peek().type === '/')) {
            const op = consume().type;
            const rhs = parseFactorWithMeta().value;
            if (op === '/') {
                if (rhs === 0) {
                    throw new Error('Divisão por zero');
                }
                value = cleanFloat(value / rhs);
            } else {
                value = cleanFloat(value * rhs);
            }
            isPercent = false;
        }

        return { value, isPercent: isPercent && pos > startPos };
    }

    function parseTerm() {
        return parseTermWithMeta().value;
    }

    function parseFactorWithMeta() {
        const tok = peek();
        if (!tok) {
            throw new Error('Expressão incompleta');
        }

        if (tok.type === '+' || tok.type === '-') {
            consume();
            const inner = parseFactorWithMeta();
            return {
                value: tok.type === '-' ? cleanFloat(-inner.value) : inner.value,
                isPercent: inner.isPercent,
            };
        }

        let value;
        if (tok.type === 'number') {
            value = consume().value;
        } else if (tok.type === '(') {
            consume();
            value = parseExpression();
            if (!peek() || peek().type !== ')') {
                throw new Error('Parêntese não fechado');
            }
            consume();
        } else {
            throw new Error('Expressão inválida');
        }

        let isPercent = false;
        while (peek() && peek().type === '%') {
            consume();
            value = cleanFloat(value / 100);
            isPercent = true;
        }

        return { value, isPercent };
    }

    try {
        const result = parseExpression();
        if (pos < tokens.length) {
            return { ok: false, error: 'Expressão inválida' };
        }
        if (!Number.isFinite(result)) {
            return { ok: false, error: 'Resultado inválido' };
        }
        const finalValue = decimals !== null ? roundDecimal(result, decimals) : cleanFloat(result);
        return { ok: true, value: finalValue };
    } catch (error) {
        return { ok: false, error: error.message || 'Expressão inválida' };
    }
}

export function previewExpression(rawInput, decimals = null) {
    const raw = String(rawInput ?? '').trim();
    if (!raw) return null;
    // Fecha parênteses pendentes apenas na prévia para feedback imediato
    const openParens = (raw.match(/\(/g) || []).length - (raw.match(/\)/g) || []).length;
    const candidate = openParens > 0 ? raw + ')'.repeat(openParens) : raw;
    const res = evaluateExpression(candidate, { decimals });
    return res.ok ? res.value : null;
}
