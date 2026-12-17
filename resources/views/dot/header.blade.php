@if($authenticatedUser || $memberCard)
    <div class="headDot" id="dotStage">
        <button type="button" id="dotVoice" aria-controls="dotPanel" aria-expanded="false" aria-label="Abrir assistente DOT">
            <span class="dot-signal" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></span>
            <b>DOT</b><span id="dotStatus">Pronto</span>
        </button>
        <button type="button" id="dotSpeak" aria-label="Falar com o DOT" title="Falar com o DOT"><i class="ph ph-microphone"></i></button>
    </div>
@endif
