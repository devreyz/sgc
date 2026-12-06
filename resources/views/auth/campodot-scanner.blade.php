            <p>{{ $identifier ? 'Alinhe a foto e os pontos verdes com o guia.' : 'Mostre o verso da carteirinha para identificar seu acesso.' }}</p>
        </div>
        <span class="cd-side-tag">{{ $identifier ? 'Frente' : 'Verso' }}</span>
    </div>

    <div class="scanner" id="videoWrap">
        <video id="video" playsinline muted autoplay aria-label="Imagem da câmera em tempo real"></video>

        <div class="standby" id="standby">
            <svg class="cd-rings" viewBox="0 0 300 300" fill="none" aria-hidden="true">
                <circle cx="300" cy="300" r="88"/><circle cx="300" cy="300" r="130"/><circle cx="300" cy="300" r="172"/><circle cx="300" cy="300" r="214"/>
                <circle class="cd-ring-dot" cx="218" cy="199" r="3"/><circle class="cd-ring-dot" cx="151" cy="214" r="4"/><circle class="cd-ring-dot" cx="260" cy="217" r="3"/>
            </svg>
            <span class="cd-standby-label"><span></span> Câmera desligada</span>
            <svg class="cd-card-example" viewBox="0 0 170 108" fill="none" aria-hidden="true">
                <rect x="1" y="1" width="168" height="106" rx="8" fill="#214536" stroke="#8ea994" stroke-width="1.1"/>
                <path d="M9 1h152a8 8 0 0 1 8 8v15H1V9a8 8 0 0 1 8-8Z" fill="#345b46"/>
                <path d="M13 10h49M13 15h31" stroke="#abc3ab" stroke-width="2" stroke-linecap="round"/>
                <g fill="none" stroke="#d6f477" stroke-opacity=".24"><path d="M143 1a26 26 0 0 0 26 26M132 1a37 37 0 0 0 37 37"/></g>
                @if($identifier)
                    <rect x="8" y="30" width="35.5" height="47.33" rx="3" fill="#284d3a" stroke="#d6f477" stroke-opacity=".7" stroke-dasharray="3 2"/>
                    <circle cx="25.75" cy="45" r="7" fill="#a9c696" fill-opacity=".6"/>
                    <path d="M14 69q0-15 11.75-15T37.5 69Z" fill="#a9c696" fill-opacity=".6"/>
                    <g stroke="#a9c696" stroke-opacity=".65" stroke-width="2" stroke-linecap="round"><path d="M52 36h88M52 42h68M52 54h36M52 60h44M52 73h48M10 95h95"/></g>
                    <g stroke="#a9c696" stroke-opacity=".32" stroke-width=".8"><path d="M117 107a52 52 0 0 1 52-52M131 107a38 38 0 0 1 38-38M145 107a24 24 0 0 1 24-24"/></g>
                    <g fill="#d6f477"><circle cx="117" cy="100" r="2.7"/><circle cx="162" cy="55" r="2.7"/><circle cx="162" cy="100" r="2.7"/><circle cx="137" cy="75" r="2.7"/><circle cx="136" cy="99" r="1.6"/><circle cx="142" cy="87" r="2"/><circle cx="153" cy="79" r="1.3"/><circle cx="148" cy="100" r="2"/><circle cx="159" cy="90" r="1.5"/></g>
                @else
                    <g stroke="#a9c696" stroke-opacity=".7" stroke-width="2" stroke-linecap="round"><path d="M10 33h77M10 40h65M10 53h35M10 60h68M10 76h66M10 83h48M10 95h79"/></g>
                    <rect x="109" y="28" width="53" height="53" rx="3" fill="#d6f477" fill-opacity=".07" stroke="#d6f477" stroke-dasharray="3 2"/>
                    <g stroke="#d6f477" stroke-width="2" fill="none"><rect x="116" y="35" width="13" height="13"/><rect x="142" y="35" width="13" height="13"/><rect x="116" y="61" width="13" height="13"/></g>
                    <g fill="#d6f477"><rect x="120" y="39" width="5" height="5"/><rect x="146" y="39" width="5" height="5"/><rect x="120" y="65" width="5" height="5"/><path d="M134 35h4v14h-4zm-18 18h13v4h-13zm18 0h8v5h-4v8h-4zm13 0h8v8h-4v-4h-4zm-5 12h5v5h8v4h-13z"/></g>
                @endif
            </svg>
            <div class="cd-standby-copy">
                <strong>{{ $identifier ? 'Frente da carteirinha' : 'Verso da carteirinha' }}</strong>
                <p>Ative a câmera para iniciar a leitura.</p>
            </div>
        </div>

        <div class="frame" id="guide" hidden aria-hidden="true">
            <i class="corner tl"></i><i class="corner tr"></i><i class="corner bl"></i><i class="corner br"></i>
            <div class="photo-guide"><span class="head"></span><span class="body"></span></div>
            <div class="marker-guide" id="markerGuide">
                <svg viewBox="0 0 100 100" fill="none" stroke="currentColor" stroke-width="1">
                    <path d="M8 100A92 92 0 0 1 100 8M26 100A74 74 0 0 1 100 26M44 100A56 56 0 0 1 100 44M62 100A38 38 0 0 1 100 62"/>
                    <g fill="currentColor" stroke="none"><circle cx="10" cy="91" r="2.5"/><circle cx="91" cy="10" r="2.5"/><circle cx="91" cy="91" r="2.5"/><circle cx="34" cy="34" r="2.5"/></g>
                </svg>
            </div>
            <div class="qr-guide">
                <svg viewBox="0 0 100 100" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path d="M7 29V7h22M71 7h22v22M93 71v22H71M29 93H7V71"/><path d="M38 50h24M50 38v24" stroke-width="1.5" opacity=".6"/></svg>
            </div>
            <div class="scanline"></div>
        </div>

        <div class="top-tools" id="cameraTools" hidden>
            <div class="camera-tag"><span class="live-dot"></span> Ao vivo</div>
            <button type="button" class="icon-btn" id="torch" hidden aria-pressed="false" aria-label="Lanterna">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M8 3h8l2 4-4 5v9h-4v-9L6 7l2-4ZM6 7h12"/></svg>
                <span>Lanterna</span>
            </button>
        </div>
        <div class="bottom-hint" id="cameraHint" hidden>{{ $identifier ? 'Mantenha os pontos no canto inferior direito visíveis' : 'Mantenha o QR Code visível' }}</div>
    </div>

    <div class="status-area" aria-live="polite" aria-atomic="true">
        <div class="status-row">
            <div class="status-icon" aria-hidden="true">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 9V4h5m6 0h5v5m0 6v5h-5M9 20H4v-5M3 12h18"/></svg>
            </div>
            <div class="cd-status-copy">
                <strong id="statusTitle">{{ $identifier ? 'Pronto para escanear' : 'Identifique sua carteirinha' }}</strong>
                <p id="statusText">{{ $identifier ? 'A leitura começa automaticamente ao abrir a câmera.' : 'Depois do QR, você escaneará a frente.' }}</p>
            </div>
        </div>
        <div class="progress" id="progress" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
        <div class="metrics" id="metrics" hidden></div>
    </div>

    <div class="actions">
        <button type="button" class="primary cd-primary" id="camera">
            <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="6" width="18" height="14" rx="3"/><path d="m8 6 2-3h4l2 3"/><circle cx="12" cy="13" r="3"/></svg>
            <span id="cameraText">Abrir câmera</span>
        </button>
    </div>

    <details class="settings" id="settings" hidden>
        <summary>
            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M4 7h16M4 17h16"/><circle cx="9" cy="7" r="2.5" fill="var(--paper)"/><circle cx="15" cy="17" r="2.5" fill="var(--paper)"/></svg>
            <span>Ajustes da câmera</span>
            <svg class="cd-chevron" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
        </summary>
        <div class="cd-settings-body">
            <label for="cameraSelect">Lente</label>
            <select id="cameraSelect"></select>
            <div id="zoomWrap" hidden>
                <label for="zoom">Zoom</label>
                <input id="zoom" type="range">
            </div>
            <p id="camInfo"></p>
            <p>Se a imagem estiver desfocada, escolha outra lente traseira ou afaste um pouco o cartão.</p>
        </div>
    </details>

    <div class="privacy">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
        <span>Leitura local, em tempo real. Nenhuma foto é salva ou enviada.</span>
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
