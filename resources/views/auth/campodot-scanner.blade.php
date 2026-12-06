<div class="cd-scanner" id="cdScanner"
    data-autostart="{{ $identifier && request()->boolean('start') ? '1' : '0' }}"
    data-mode="{{ $identifier ? 'optical' : 'qr' }}"
    data-worker="{{ asset('js/campodot-worker.js').'?v=2' }}"
    data-qr-decoder="{{ Vite::asset('resources/js/campodot-qr.js') }}"
    data-compact="{{ route('member-card.compact', ['compact' => str_repeat('A', 43)]) }}"
    data-access="{{ route('member-card.access') }}">
    <div class="scanner" id="videoWrap">
        <video id="video" playsinline muted autoplay></video>
        <div class="standby" id="standby" aria-hidden="true">
            <svg width="82" height="55" viewBox="0 0 82 55" fill="none" stroke="currentColor" stroke-width="1.5">
                <rect x="2" y="2" width="78" height="51" rx="7"/>
                @if($identifier)
                    <rect x="9" y="11" width="18" height="24" rx="2"/>
                    <path d="M34 14h33M34 21h22M34 32h23M9 43h39"/>
                    <path d="M79 29a24 24 0 0 0-24 24M79 37a16 16 0 0 0-16 16"/>
                    <g fill="currentColor" stroke="none"><circle cx="61" cy="45" r="2"/><circle cx="70" cy="35" r="2"/><circle cx="72" cy="45" r="2"/></g>
                @else
                    <path d="M12 15h28M12 23h22M12 36h26"/>
                    <path d="M51 12h9v9h-9zm16 0h7v9h-7zm-16 15h9v9h-9zm15-1v4h4v-4h4v10h-8v-3"/>
                @endif
            </svg>
        </div>
        <div class="frame" id="guide" hidden aria-hidden="true">
            <i class="corner tl"></i><i class="corner tr"></i><i class="corner bl"></i><i class="corner br"></i>
            <div class="photo-guide"><span class="head"></span><span class="body"></span></div>
            <div class="marker-guide" id="markerGuide">
                <svg viewBox="0 0 100 100" fill="none" stroke="currentColor">
                    <path d="M15 100A85 85 0 0 1 100 15M40 100A60 60 0 0 1 100 40M65 100A35 35 0 0 1 100 65"/>
                </svg>
            </div>
            <div class="qr-guide"></div>
        </div>
        <div class="top-tools" id="cameraTools" hidden>
            <button type="button" class="icon-btn" id="torch" hidden aria-pressed="false">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M8 3h8l2 4-4 5v9h-4v-9L6 7l2-4ZM6 7h12"/></svg>
                Lanterna
            </button>
        </div>
    </div>
    <div class="status-area" id="scanStatus" role="status" aria-atomic="true">
        <div>
            <strong id="statusTitle">{{ $identifier ? 'Mostre a frente com os pontos' : 'Mostre o verso com o QR Code' }}</strong>
            <p id="statusText">Abra a câmera para começar.</p>
        </div>
        <div class="progress" id="progress" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
    </div>
    <div class="actions">
        <button type="button" class="primary" id="camera"><span id="cameraText">Abrir câmera</span></button>
        @unless($identifier)
            <button type="button" class="primary" id="nativeQrFallback" hidden>Usar leitor do aparelho</button>
        @endunless
        <details class="settings" id="settings" hidden>
            <summary aria-label="Ajustes da câmera"><i class="ph ph-sliders-horizontal" aria-hidden="true"></i><span>Ajustes</span></summary>
            <div class="settings-panel">
                <label for="cameraSelect">Lente</label>
                <select id="cameraSelect"></select>
                <div id="zoomWrap" hidden>
                    <label for="zoom">Zoom</label>
                    <input id="zoom" type="range">
                </div>
                <p id="camInfo"></p>
            </div>
        </details>
    </div>
    @if($identifier)
        <form id="cdLogin" method="post" action="{{ route('member-card.login') }}" hidden>
            @csrf
            <input type="hidden" name="identifier" value="{{ $identifier }}">
            <input type="hidden" name="url_hash" value="{{ $urlHash }}">
            <input type="hidden" name="code" id="cdCode" autocomplete="off">
        </form>
    @endif
</div>
