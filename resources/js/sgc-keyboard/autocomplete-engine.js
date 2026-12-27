/**
 * SGC Keyboard — AutocompleteEngine
 * Aplica uma sugestão sem perder o contexto nem destruir o restante do texto.
 */

export function getWordBounds(text, cursorPos) {
    const str = String(text ?? '');
    const pos = Math.max(0, Math.min(str.length, Number.isFinite(cursorPos) ? cursorPos : str.length));

    const isWordChar = (ch) => /[A-Za-zÀ-ÖØ-öø-ÿ0-9_-]/.test(ch);

    let start = pos;
    while (start > 0 && isWordChar(str[start - 1])) start -= 1;

    let end = pos;
    while (end < str.length && isWordChar(str[end])) end += 1;

    return {
        start,
        end,
        word: str.slice(start, end),
    };
}

export function applySuggestion(currentText, cursorPos, suggestion, { appendSpace = false } = {}) {
    const text = String(currentText ?? '');
    const value = String(suggestion?.value ?? '');
    if (!value) {
        return { text, cursor: cursorPos };
    }

    const mode = suggestion?.replaceMode || 'word';

    if (mode === 'field' || mode === 'phrase') {
        return {
            text: value,
            cursor: value.length,
        };
    }

    const { start, end } = getWordBounds(text, cursorPos);
    const before = text.slice(0, start);
    const after = text.slice(end);
    const needsSpace = appendSpace && (after.length === 0 || !/^\s|[.,;:!?)]/.test(after));
    const inserted = needsSpace ? `${value} ` : value;

    return {
        text: before + inserted + after,
        cursor: before.length + inserted.length,
    };
}
