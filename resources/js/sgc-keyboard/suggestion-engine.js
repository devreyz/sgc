/**
 * SGC Keyboard — SuggestionEngine
 * Motor unificado (Mobile + Desktop) combinando:
 *  - Registros autorizados do tenant (com cache offline, debounce e AbortController)
 *  - Termos aprendidos e favoritos do usuário
 *  - Dicionário PT-BR + correção de acentuação e digitação
 */
import { normalizeText, suggestDictionary, suggestContextualPhrases } from './suggestions/dictionary-ptbr.js';
import { isSensitiveValue } from './storage-manager.js';

const ENTITY_CONTEXTS = new Set(['product', 'associate', 'customer', 'service', 'project', 'address']);
const BLOCKED_INPUT_KINDS = new Set(['email', 'tel', 'url']);

export class SuggestionEngine {
    constructor({ storage, suggestionsUrl = null } = {}) {
        this.storage = storage;
        this.suggestionsUrl = suggestionsUrl;
        this.memoryCache = new Map();
        this.controller = null;
        this.debounceTimer = null;
    }

    cancelPending() {
        clearTimeout(this.debounceTimer);
        if (this.controller) {
            this.controller.abort();
            this.controller = null;
        }
    }

    /**
     * Retorna sugestões locais instantâneas (<5ms) — funciona 100% offline.
     */
    getLocalSuggestions({ query = '', word = '', context = 'general', moduleName = 'general', inputKind = 'text', sensitive = false, limit = 6 } = {}) {
        if (sensitive || context === 'none' || BLOCKED_INPUT_KINDS.has(inputKind)) return [];

        const isEntity = ENTITY_CONTEXTS.has(context);
        const searchTerm = (isEntity ? query : word).trim();
        const normSearch = normalizeText(searchTerm);
        const normFull = normalizeText(query.trim());

        const ranked = [];
        const seen = new Set();

        const push = (item, score) => {
            if (!item || !item.value) return;
            if (isSensitiveValue(item.value)) return;
            if (this.storage?.isDismissed(item.value)) return;
            const key = String(item.value).toLowerCase() + '|' + String(item.meta || '').toLowerCase();
            if (seen.has(key)) return;
            seen.add(key);
            ranked.push({ ...item, score });
        };

        // 1. Registros em cache do tenant (apenas para campos de entidade reais)
        const cached = isEntity ? (this.storage?.getCachedRecords(context) || []) : [];
        for (const rec of cached) {
            const labelNorm = normalizeText(rec.label || rec.value);
            const metaNorm = normalizeText(rec.meta || '');
            if (!normSearch) {
                push({ ...rec, replaceMode: isEntity ? 'field' : 'word' }, 72);
            } else if (labelNorm.startsWith(normSearch) && labelNorm !== normSearch) {
                push({ ...rec, replaceMode: isEntity ? 'field' : 'word' }, 110);
            } else if (metaNorm && metaNorm.startsWith(normSearch)) {
                push({ ...rec, replaceMode: isEntity ? 'field' : 'word' }, 104);
            } else if (labelNorm.includes(normSearch) || metaNorm.includes(normSearch)) {
                push({ ...rec, replaceMode: isEntity ? 'field' : 'word' }, 92);
            }
        }

        // 2. Termos aprendidos e favoritos locais
        const learned = this.storage?.getLearned(context) || [];
        for (const entry of learned) {
            const eNorm = normalizeText(entry.value);
            const freqBonus = Math.min(20, (entry.count || 1) * 2);
            const pinBonus = entry.pinned ? 25 : 0;
            const compareTarget = isEntity ? normFull : (normSearch || normFull);
            if (!compareTarget) {
                if (entry.pinned) {
                    push({
                        value: entry.value,
                        label: entry.value,
                        meta: 'Favorito',
                        category: 'Favorito',
                        pinned: true,
                        replaceMode: isEntity ? 'field' : 'phrase',
                    }, 98 + freqBonus);
                }
            } else if (eNorm.startsWith(compareTarget) && eNorm !== compareTarget) {
                push({
                    value: entry.value,
                    label: entry.value,
                    meta: entry.pinned ? 'Favorito' : 'Frequente',
                    category: entry.pinned ? 'Favorito' : 'Aprendido',
                    pinned: Boolean(entry.pinned),
                    replaceMode: isEntity ? 'field' : 'word',
                }, 88 + freqBonus + pinBonus);
            } else if (eNorm.includes(compareTarget) && eNorm !== compareTarget) {
                push({
                    value: entry.value,
                    label: entry.value,
                    meta: entry.pinned ? 'Favorito' : 'Frequente',
                    category: entry.pinned ? 'Favorito' : 'Aprendido',
                    pinned: Boolean(entry.pinned),
                    replaceMode: isEntity ? 'field' : 'phrase',
                }, 74 + freqBonus + pinBonus);
            }
        }

        // 3. Frases operacionais offline para observação/descrição (por página/módulo)
        if (context === 'observation' || context === 'description') {
            for (const phraseItem of suggestContextualPhrases({ query, context, moduleName, limit: 3 })) {
                push(phraseItem, phraseItem.score);
            }
        }

        // 4. Dicionário PT-BR + correções de acentuação/digitação
        if (word && word.length >= 2 && !isEntity) {
            for (const dictItem of suggestDictionary(word, 4)) {
                push(dictItem, dictItem.score);
            }
        } else if (word && word.length >= 2 && isEntity && ranked.length < limit) {
            for (const dictItem of suggestDictionary(word, 2)) {
                push({ ...dictItem, replaceMode: 'word' }, dictItem.score - 20);
            }
        }

        ranked.sort((a, b) => b.score - a.score);
        return ranked.slice(0, limit);
    }

    /**
     * Consulta unificada: entrega sugestões locais imediatamente e, quando online,
     * enriquece com dados reais do tenant (com debounce, cache e cancelamento).
     */
    request({ query = '', word = '', context = 'general', moduleName = 'general', inputKind = 'text', sensitive = false, limit = 6 }, onUpdate) {
        this.cancelPending();

        if (sensitive || context === 'none' || BLOCKED_INPUT_KINDS.has(inputKind)) {
            onUpdate([]);
            return;
        }

        const local = this.getLocalSuggestions({ query, word, context, moduleName, inputKind, sensitive, limit });
        onUpdate(local);

        const isRemoteWorthIt = ENTITY_CONTEXTS.has(context);
        if (!this.suggestionsUrl || !isRemoteWorthIt) return;
        if (typeof navigator !== 'undefined' && navigator.onLine === false) return;

        const q = (ENTITY_CONTEXTS.has(context) ? query : word).trim().slice(0, 60);
        if (!q && !ENTITY_CONTEXTS.has(context)) return;

        const cacheKey = `${context}:${moduleName}:${normalizeText(q)}`;
        if (this.memoryCache.has(cacheKey)) {
            const merged = this._merge(this.memoryCache.get(cacheKey), local, context, limit);
            onUpdate(merged);
            return;
        }

        this.debounceTimer = setTimeout(async () => {
            this.controller = new AbortController();
            const currentController = this.controller;
            try {
                const url = new URL(this.suggestionsUrl, window.location.origin);
                url.searchParams.set('context', context);
                if (moduleName) url.searchParams.set('module', moduleName);
                if (q) url.searchParams.set('q', q);
                url.searchParams.set('limit', String(Math.min(12, limit + 2)));

                const response = await fetch(url.toString(), {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    signal: currentController.signal,
                });

                if (!response.ok) return;
                const payload = await response.json();
                if (currentController.signal.aborted) return;

                const remoteItems = Array.isArray(payload?.items) ? payload.items : [];
                this.memoryCache.set(cacheKey, remoteItems);
                if (this.memoryCache.size > 60) {
                    this.memoryCache.delete(this.memoryCache.keys().next().value);
                }
                if (remoteItems.length) {
                    this.storage?.cacheRecords(context, remoteItems);
                }

                const merged = this._merge(remoteItems, local, context, limit);
                onUpdate(merged);
            } catch {
                // Offline, abort ou falha transitória: mantém sugestões locais
            } finally {
                if (this.controller === currentController) {
                    this.controller = null;
                }
            }
        }, 180);
    }

    _merge(remoteItems, localItems, context, limit) {
        const isEntity = ENTITY_CONTEXTS.has(context);
        const result = [];
        const seen = new Set();

        const add = (item, priority) => {
            if (!item || !item.value || this.storage?.isDismissed(item.value)) return;
            const key = String(item.value).toLowerCase() + '|' + String(item.meta || '').toLowerCase();
            if (seen.has(key)) return;
            seen.add(key);
            result.push({
                ...item,
                replaceMode: item.replaceMode || (isEntity ? 'field' : 'word'),
                score: Math.max(priority, item.score || 0),
            });
        };

        for (const item of remoteItems) add(item, 108);
        for (const item of localItems) add(item, item.score || 70);

        result.sort((a, b) => b.score - a.score);
        return result.slice(0, limit);
    }
}
