@if($authenticatedUser || $memberCard)
    @php
        request()->attributes->set('lume_panel_rendered', true);
        $dotTenant = $memberCard?->tenant ?? $currentTenant;
        $dotSlug = $dotTenant?->slug;
        $dotRoute = $memberCard ? 'associate.dot' : 'dot.turn';
        $dotEndpoint = $dotSlug
            ? request()->getBaseUrl().route($dotRoute, ['tenant' => $dotSlug], false)
            : null;
        $dotProject = request()->routeIs('delivery.*') ? request()->route('project') : null;
        $dotData = [
            'endpoint' => $dotEndpoint,
            'audio' => config('lume.audio'),
            'scope' => \App\Services\DotAssistant\DotContext::scope(request(), $dotTenant),
            'organization' => $dotTenant?->name,
            'project' => (int) (is_object($dotProject) ? $dotProject->id : $dotProject),
            'table' => request()->routeIs('product-prices.show') ? (int) (is_object(request()->route('table')) ? request()->route('table')->id : request()->route('table')) : null,
            'page' => request()->route()?->getName(),
            'today' => today($currentTenant?->timezone ?: config('app.timezone'))->toDateString(),
            'positionKey' => 'sgc.lume.position.v1.'.hash_hmac('sha256',
                $memberCard ? 'card:'.$memberCard->getKey() : 'user:'.$authenticatedUser->getKey(), config('app.key')),
        ];
    @endphp
    @include('dot.launcher')
    <aside id="lumeFree" hidden aria-label="Lume em mãos livres">
        <header><strong><i class="ph ph-waveform"></i> <span id="lumeFreeState">Mãos livres</span></strong>
            <button type="button" id="lumeRetry" aria-label="Falar novamente"><i class="ph ph-microphone"></i></button>
            <button type="button" id="lumeDetails" aria-label="Ver conversa"><i class="ph ph-arrows-out-simple"></i></button>
            <button type="button" id="lumeEnd" aria-label="Encerrar mãos livres"><i class="ph ph-x"></i></button>
        </header>
        <div id="lumeTranscript" role="status"></div>
        <div id="lumeOptions"></div>
    </aside>
    <dialog id="dotPanel" aria-labelledby="dotHeading" data-context="{{ json_encode($dotData) }}">
        <div class="dot-shell">
            <section class="dot-scroll">
                <div class="dot-sky">
                    <div class="dot-row">
                        <span id="lumePanelAvatar" class="lume-avatar" aria-hidden="true"></span>
                        <strong id="dotHeading">Lume <span id="lumePanelStatus" role="status">Pronto</span></strong>
                        <button type="button" data-dot="calendar" hidden><i class="ph ph-calendar-blank"></i> <span id="dotDay"></span></button>
                        <button type="button" data-dot="settings" aria-label="Opções do Lume" aria-controls="dotPreferences" aria-expanded="false"><i class="ph ph-sliders-horizontal"></i></button>
                        <button type="button" data-dot="expand" aria-label="Expandir conversa" title="Expandir conversa"><i class="ph ph-arrows-out-simple"></i></button>
                        <button type="button" data-dot="float" aria-label="Voltar à conversa flutuante" title="Voltar à conversa flutuante"><i class="ph ph-arrows-in-simple"></i></button>
                        <button type="button" data-back-close data-dot="close" aria-label="Recolher Lume"><i class="ph ph-x"></i></button>
                    </div>
                    <p id="lumeQuestion" dir="auto"></p>
                    <div id="dotMessage" role="status" aria-live="polite"></div>
                    <p id="dotContext"></p>
                    <button type="button" id="lumeSpeaking" hidden><i class="ph ph-stop-circle"></i> Parar voz</button>
                    <div id="dotStats"></div>
                </div>
                <div id="dotResults"></div>
                <div id="dotChoices"></div>
                <div id="dotCalendar" hidden></div>
                <nav id="lumeLinks" aria-label="Atalhos do Lume"></nav>
                <div id="dotHints" aria-label="Sugestões de comandos"></div>
                <div id="dotPreferences" hidden>
                    <div class="dot-row dot-options">
                        <button type="button" data-dot="dock"><i class="ph ph-arrow-line-up" aria-hidden="true"></i> Minimizar no cabeçalho</button>
                        <button type="button" data-dot="hands">Mãos livres</button>
                        <button type="button" data-dot="examples">Exemplos</button>
                        <button type="button" data-dot="repeat">Repetir</button>
                        <button type="button" data-dot="stop">Parar</button>
                        <button type="button" data-dot="position-reset">Restaurar posição</button>
                        <button type="button" data-dot="clear">Limpar contexto</button>
                    </div>
                    <div class="dot-settings">
                        <label>Voz <select id="dotMode"><option value="tap">Toque para falar</option><option value="free">Mãos livres</option><option value="wake">Ei, Lume</option></select></label>
                        <label><input type="checkbox" id="dotLocal"> Apenas no aparelho</label>
                        <small>O serviço de voz pode usar reconhecimento remoto. O Sinorb recebe apenas o texto final.</small>
                    </div>
                </div>
            </section>
            <footer>
                <div id="lumeProof" hidden>
                    <button type="button" id="lumeIssue">Solicitar código de exclusão</button>
                    <label hidden id="lumeProofLabel">Digite <b id="lumeCode"></b> para excluir
                        <input id="lumeProofInput" maxlength="8" autocomplete="off" spellcheck="false">
                    </label>
                </div>
                <div id="dotReview" hidden>
                    <button type="button" data-dot="cancel">Cancelar</button>
                    <button type="button" data-dot="correct">Corrigir</button>
                    <button type="button" data-dot="confirm">Confirmar</button>
                </div>
                <form id="dotComposer">
                    <button type="button" data-dot="mic" aria-label="Ativar ou interromper a escuta"><i class="ph ph-microphone"></i></button>
                    <input id="dotCommand" aria-label="Comando para o Lume" placeholder="Pergunte ao Lume" autocomplete="off" maxlength="360">
                    <button type="submit" aria-label="Enviar comando"><i class="ph ph-arrow-up"></i></button>
                </form>
            </footer>
        </div>
    </dialog>
    <div class="lume-shade" id="lumeShade" aria-hidden="true"></div>
    <script type="module" src="{{ asset('assets/dot/assistant.js?v=lume14') }}"></script>
@endif
