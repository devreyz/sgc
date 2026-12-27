/**
 * SGC Keyboard — StorageManager
 * Isola preferências, termos aprendidos, cache offline e histórico por tenant + usuário.
 * Bloqueia rigorosamente senhas, CPF, CNPJ, cartão, PIX e tokens sensíveis.
 */

const DEFAULT_PREFS = {
    mode: 'auto', // 'auto' | 'virtual' | 'native' | 'off'
    desktopSuggestions: true,
    haptics: true,
    sound: false,
    decimals: 2,
    shortcut: 'Alt+K',
};

const MAX_LEARNED = 200;
const MAX_CALC_HISTORY = 40;
const CACHE_TTL_MS = 24 * 60 * 60 * 1000;

const CPF_RE = /\b\d{3}\.?\d{3}\.?\d{3}-?\d{2}\b/;
const CNPJ_RE = /\b\d{2}\.?\d{3}\.?\d{3}\/?\d{4}-?\d{2}\b/;
const CARD_RE = /\b(?:\d[ -]*?){13,19}\b/;
const LONG_TOKEN_RE = /[A-Za-z0-9+/=_-]{28,}/;
const EMAIL_RE = /\b[^\s@]+@[^\s@]+\.[^\s@]+\b/;

export function isSensitiveValue(value) {
    const text = String(value ?? '').trim();
    if (!text) return true;
    if (text.length < 2 || text.length > 140) return true;
    if (CPF_RE.test(text) || CNPJ_RE.test(text) || CARD_RE.test(text)) return true;
    if (EMAIL_RE.test(text)) return true;
    if (LONG_TOKEN_RE.test(text)) return true;
    return false;
}

function defaultState() {
    return {
        prefs: { ...DEFAULT_PREFS },
        learned: {},
        dismissed: [],
        recordsCache: {},
        calcHistory: [],
    };
}

function createMemoryStorage() {
    const store = new Map();
    return {
        getItem: (k) => (store.has(k) ? store.get(k) : null),
        setItem: (k, v) => { store.set(k, String(v)); },
        removeItem: (k) => { store.delete(k); },
    };
}

export class StorageManager {
    constructor({ tenantSlug = 'global', userKey = 'guest', storage = null } = {}) {
        const safeTenant = String(tenantSlug || 'global').replace(/[^a-zA-Z0-9_-]/g, '_');
        const safeUser = String(userKey || 'guest').replace(/[^a-zA-Z0-9_-]/g, '_');
        this.key = `sgc.kb.v1.${safeTenant}.${safeUser}`;
        this.storage = storage || (typeof window !== 'undefined' && window.localStorage ? window.localStorage : createMemoryStorage());
        this.state = this._load();
    }

    _load() {
        try {
            const raw = this.storage.getItem(this.key);
            if (!raw) return defaultState();
            const parsed = JSON.parse(raw);
            return {
                prefs: { ...DEFAULT_PREFS, ...(parsed.prefs || {}) },
                learned: parsed.learned && typeof parsed.learned === 'object' ? parsed.learned : {},
                dismissed: Array.isArray(parsed.dismissed) ? parsed.dismissed.slice(-150) : [],
                recordsCache: parsed.recordsCache && typeof parsed.recordsCache === 'object' ? parsed.recordsCache : {},
                calcHistory: Array.isArray(parsed.calcHistory) ? parsed.calcHistory.slice(0, MAX_CALC_HISTORY) : [],
            };
        } catch {
            return defaultState();
        }
    }

    _save() {
        try {
            this.storage.setItem(this.key, JSON.stringify(this.state));
        } catch {
            // Ignora cota excedida ou modo privado restrito
        }
    }

    getPrefs() {
        return { ...DEFAULT_PREFS, ...this.state.prefs };
    }

    updatePrefs(patch) {
        const next = { ...this.getPrefs(), ...patch };
        if (!['auto', 'virtual', 'native', 'off'].includes(next.mode)) {
            next.mode = 'auto';
        }
        next.decimals = Math.max(0, Math.min(6, Number(next.decimals) || 2));
        this.state.prefs = next;
        this._save();
        return { ...next };
    }

    learn(term, context = 'general', { sensitive = false } = {}) {
        if (sensitive) return false;
        const clean = String(term ?? '').trim().replace(/\s+/g, ' ');
        if (isSensitiveValue(clean)) return false;

        const key = clean.toLowerCase();
        if (this.state.dismissed.includes(key)) return false;

        const existing = this.state.learned[key];
        this.state.learned[key] = {
            value: clean,
            count: (existing?.count || 0) + 1,
            lastUsed: Date.now(),
            pinned: Boolean(existing?.pinned),
            context: context || existing?.context || 'general',
        };

        const keys = Object.keys(this.state.learned);
        if (keys.length > MAX_LEARNED) {
            keys.sort((a, b) => {
                const ea = this.state.learned[a];
                const eb = this.state.learned[b];
                if (ea.pinned !== eb.pinned) return ea.pinned ? 1 : -1;
                return (ea.count * 1000 + ea.lastUsed / 1e7) - (eb.count * 1000 + eb.lastUsed / 1e7);
            });
            for (const oldKey of keys.slice(0, keys.length - MAX_LEARNED)) {
                delete this.state.learned[oldKey];
            }
        }

        this._save();
        return true;
    }

    getLearned(context = null) {
        return Object.values(this.state.learned).filter((entry) => {
            if (!entry || !entry.value) return false;
            if (!context || context === 'general') return true;
            return entry.context === context || entry.context === 'general' || entry.pinned;
        });
    }

    togglePin(term) {
        const clean = String(term ?? '').trim();
        if (!clean || isSensitiveValue(clean)) return false;
        const key = clean.toLowerCase();
        const existing = this.state.learned[key];
        if (existing) {
            existing.pinned = !existing.pinned;
            existing.lastUsed = Date.now();
        } else {
            this.state.learned[key] = {
                value: clean,
                count: 1,
                lastUsed: Date.now(),
                pinned: true,
                context: 'general',
            };
        }
        this._save();
        return this.state.learned[key].pinned;
    }

    dismiss(term) {
        const key = String(term ?? '').trim().toLowerCase();
        if (!key) return;
        if (!this.state.dismissed.includes(key)) {
            this.state.dismissed.push(key);
            if (this.state.dismissed.length > 150) {
                this.state.dismissed = this.state.dismissed.slice(-150);
            }
        }
        delete this.state.learned[key];
        this._save();
    }

    isDismissed(term) {
        return this.state.dismissed.includes(String(term ?? '').trim().toLowerCase());
    }

    clearLearned() {
        this.state.learned = {};
        this.state.dismissed = [];
        this._save();
    }

    cacheRecords(context, items) {
        if (!context || !Array.isArray(items)) return;
        const existing = this.state.recordsCache[context];
        const map = new Map();
        if (existing && Array.isArray(existing.items)) {
            for (const item of existing.items) {
                if (item?.value && !isSensitiveValue(item.value)) {
                    map.set(String(item.value).toLowerCase(), item);
                }
            }
        }
        for (const item of items) {
            if (item?.value && !isSensitiveValue(item.value)) {
                map.set(String(item.value).toLowerCase(), {
                    value: String(item.value),
                    label: String(item.label || item.value),
                    meta: String(item.meta || ''),
                    category: String(item.category || 'Registro'),
                    unit: item.unit || null,
                });
            }
        }
        this.state.recordsCache[context] = {
            ts: Date.now(),
            items: Array.from(map.values()).slice(0, 80),
        };
        this._save();
    }

    getCachedRecords(context) {
        const entry = this.state.recordsCache[context];
        if (!entry || !Array.isArray(entry.items)) return [];
        if (Date.now() - (entry.ts || 0) > CACHE_TTL_MS * 7) return [];
        return entry.items;
    }

    pushCalcHistory({ expr, result, formatted }) {
        const cleanExpr = String(expr ?? '').trim();
        if (!cleanExpr || !Number.isFinite(result)) return;
        const last = this.state.calcHistory[0];
        if (last && last.expr === cleanExpr && last.result === result) return;
        this.state.calcHistory.unshift({
            expr: cleanExpr,
            result,
            formatted: String(formatted ?? result),
            ts: Date.now(),
        });
        this.state.calcHistory = this.state.calcHistory.slice(0, MAX_CALC_HISTORY);
        this._save();
    }

    getCalcHistory() {
        return [...this.state.calcHistory];
    }

    clearCalcHistory() {
        this.state.calcHistory = [];
        this._save();
    }
}
