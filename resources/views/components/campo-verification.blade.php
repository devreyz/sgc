@props(['valid', 'title', 'message'])

@once
    @push('head')
        <style>
            .campo-verification { display: grid; justify-items: start; gap: .55rem; padding: 1rem 1.1rem; color: #f6faef; border-radius: 19px; background: repeating-radial-gradient(circle at 100% 112%, transparent 0 23px, #d9f17230 24px, transparent 25px), #173c2e; }
            .campo-verification .campo-verification-mark { display: grid; place-items: center; width: 42px; height: 42px; border-radius: 50%; background: #d9f172; color: #173c2e; font-size: 1.45rem; font-weight: 800; }
            .campo-verification[data-valid="0"] .campo-verification-mark { background: #ffeddb; color: #824323; }
            .campo-verification h1, .campo-verification p { margin: 0; color: inherit; }
            .campo-verification h1 { font-size: clamp(1.3rem, 4.5vw, 1.65rem); line-height: 1.2; }
            .campo-verification p { font-size: .88rem; }
            .campo-verification-details { display: grid; gap: .55rem; margin: 0; }
            .campo-verification-details > div { padding: .7rem .85rem; border: 1px solid var(--ui-color-border); border-radius: 12px; overflow-wrap: anywhere; }
            .campo-verification-details dt { color: var(--ui-color-text-secondary); font-size: .78rem; }
            .campo-verification-details dd { margin: .1rem 0 0; font-weight: 700; }
        </style>
    @endpush
@endonce

<div class="campo-verification" data-valid="{{ $valid ? '1' : '0' }}">
    <span class="campo-verification-mark" aria-hidden="true">{{ $valid ? '✓' : '!' }}</span>
    <h1>{{ $title }}</h1>
    <p>{{ $message }}</p>
</div>
