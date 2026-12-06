const types = new Set(['notification', 'message', 'payment', 'reminder', 'update', 'warning', 'delivery', 'announcement', 'scan', 'error', 'sync']);
const preferenceKey = 'sgc.notification-sounds.v1';
const nativeAndroid = () => window.Capacitor?.isNativePlatform?.() && window.Capacitor?.getPlatform?.() === 'android';
let enabled;
let context;
let lastPlayback = -Infinity;
const buffers = new Map();

function soundsEnabled() {
    if (enabled !== undefined) return enabled;
    try {
        const preference = localStorage.getItem(preferenceKey);
        if (preference !== null) return preference === 'on';
    } catch {}
    return Boolean(nativeAndroid());
}

function unlock() {
    const AudioContext = window.AudioContext || window.webkitAudioContext;
    if (!soundsEnabled() || nativeAndroid() || !AudioContext) return;
    context ??= new AudioContext();
    if (context.state === 'suspended') return context.resume();
}

export async function playSound(type) {
    if (!types.has(type) || !soundsEnabled() || document.hidden || performance.now() - lastPlayback < 1250) return;
    const native = nativeAndroid();
    if (!native && context?.state !== 'running') return;
    lastPlayback = performance.now();
    try {
        if (native) {
            await window.Capacitor?.Plugins?.NotificationSounds?.play?.({ type });
            return;
        }
        if (!buffers.has(type)) {
            buffers.set(type, fetch(`/sounds/sinorb_${type}.ogg`)
                .then(response => {
                    if (!response.ok) throw new Error('sound_unavailable');
                    return response.arrayBuffer();
                }).then(bytes => context.decodeAudioData(bytes)).catch(error => {
                    buffers.delete(type);
                    throw error;
                }));
        }
        const buffer = await buffers.get(type);
        if (document.hidden || !soundsEnabled() || context.state !== 'running') return;
        const sound = context.createBufferSource();
        const gain = context.createGain();
        gain.gain.value = .55;
        sound.buffer = buffer;
        sound.connect(gain).connect(context.destination);
        sound.start();
    } catch {
        // Unsupported audio or media policies leave the visual notification available.
    }
}

for (const event of ['pointerdown', 'keydown']) {
    document.addEventListener(event, () => Promise.resolve(unlock()).catch(() => {}), { passive: true });
}

const control = document.querySelector('[data-notification-sounds]');
if (control && (nativeAndroid() || window.AudioContext || window.webkitAudioContext)) {
    control.hidden = false;
    function paint() {
        const active = soundsEnabled();
        control.setAttribute('aria-pressed', String(active));
        control.textContent = active ? 'Silenciar sons no SGC' : 'Ativar sons no SGC';
    }
    control.addEventListener('click', async () => {
        enabled = !soundsEnabled();
        try { localStorage.setItem(preferenceKey, enabled ? 'on' : 'off'); } catch {}
        paint();
        if (enabled) {
            await Promise.resolve(unlock()).catch(() => {});
            playSound('notification');
        }
    });
    paint();
}

window.SgcSounds = Object.freeze({
    effect(type) {
        if (type === 'scan' || type === 'error' || type === 'sync') void playSound(type);
    },
});
