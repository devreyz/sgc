/** Receives trusted SVG bundled with the app. The CSS is loaded once by the layout. */
const phases = new Set(['rest', 'listen', 'think', 'answer', 'voice', 'drag', 'success', 'error', 'offline']);
let sequence = 0;

export function createLumeAvatar(source, namespace = 'lume') {
    const parsed = new DOMParser().parseFromString(source, 'image/svg+xml');
    if (parsed.querySelector('parsererror') || parsed.documentElement.localName !== 'svg') {
        throw new Error('Invalid Lume SVG');
    }
    const root = document.importNode(parsed.documentElement, true);
    const prefix = namespace.replace(/[^A-Za-z0-9_-]/g, '-') + '-' + (++sequence) + '-';
    const map = new Map();
    root.querySelectorAll('style').forEach(node => node.remove());
    root.querySelectorAll('[id]').forEach(node => {
        map.set(node.id, prefix + node.id);
        node.id = prefix + node.id;
    });
    [root, ...root.querySelectorAll('*')].forEach(node => {
        [...node.attributes].forEach(attr => {
            if (attr.localName === 'id') return;
            let value = attr.value.replace(/url\(#([^)]*)\)/g, (full, id) => map.has(id) ? 'url(#' + map.get(id) + ')' : full);
            if (attr.localName === 'href' && value.startsWith('#') && map.has(value.slice(1))) {
                value = '#' + map.get(value.slice(1));
            }
            if (value !== attr.value) node.setAttributeNS(attr.namespaceURI, attr.name, value);
        });
    });
    root.removeAttribute('role');
    root.removeAttribute('aria-label');
    root.setAttribute('aria-hidden', 'true');
    root.setAttribute('focusable', 'false');
    return root;
}

export function setLumePhase(root, phase) {
    if (!phases.has(phase)) throw new Error('Unknown Lume phase: ' + phase);
    root.dataset.phase = phase;
}

export function pauseLume(root, paused) {
    root.toggleAttribute('data-paused', paused);
}
