<div id="lumeSafe" class="lume-safe" aria-hidden="true"></div>
<div id="dotStage" class="lume-launcher" data-phase="rest" data-quiet>
    <button type="button" id="dotVoice" aria-controls="dotPanel" aria-expanded="false"
        aria-label="Abrir Lume" aria-describedby="lumePositionHint dotStatus">
        <span id="lumeLauncherAvatar" class="lume-avatar" aria-hidden="true">
            <img src="{{ asset('assets/dot/lume-128.png') }}" width="64" height="64" alt="">
        </span>
    </button>
    <span class="lume-status"><i aria-hidden="true"></i><span id="dotStatus" aria-live="polite" aria-atomic="true"></span></span>
</div>
<span class="sr-only" id="lumePositionHint">Dois toques ativam ou encerram o modo mãos livres. Arraste ou use as setas para mover. Chacoalhe o avatar para minimizar no cabeçalho. Home restaura a posição.</span>
<template id="lumeArtwork">@include('dot.avatar')</template>
