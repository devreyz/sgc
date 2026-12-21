<style>
#gd-open{display:flex;align-items:center;justify-content:center;gap:.55rem;margin:12px auto;width:calc(100% - 28px);background:var(--r-green-soft);color:var(--r-text);border:1px solid var(--r-border-2);border-radius:14px;min-height:46px;font-weight:700}
#gd{margin:auto;padding:0;border:0;width:min(94vw,640px);max-width:100%;max-height:92dvh;background:var(--r-surface);color:var(--r-text);border-radius:24px;font-size:15px;box-shadow:0 18px 60px #061b1733}
#gd[open]{display:flex;flex-direction:column}
#gd::backdrop{background:#061b17a6;backdrop-filter:blur(3px)}
body:has(#gd[open]){overflow:hidden}
#gd header,#gd footer{padding:14px 18px;flex:none}
#gd header{display:flex;align-items:center;justify-content:space-between;gap:10px;background:#12392f;color:#fff}
#gd footer{border-top:1px solid var(--r-border);padding-bottom:max(14px,env(safe-area-inset-bottom))}
#gd h2{font-size:18px;font-weight:750;color:inherit}
#gd small{display:block;font-size:13px;line-height:1.45}
#gd .gd-body{overflow-y:auto;overscroll-behavior:contain;padding:16px;min-height:0}
#gd :is(select,input,button){min-height:44px;max-width:100%;font:inherit;border-radius:12px;border:1px solid var(--r-border-2);padding:8px 12px;background:var(--r-surface);color:var(--r-text)}
#gd button{font-weight:650}
#gd :is(select,input){display:block;width:100%;margin-top:5px;font-size:16px}
#gd label,#gd legend{display:block;font-weight:650}
#gd :is(select,input,button):focus-visible,#gd-open:focus-visible{outline:3px solid var(--r-green);outline-offset:2px}
#gd .gd-tabs{display:grid;grid-template-columns:1fr 1fr;padding:4px;background:var(--r-soft);border-radius:15px;gap:4px}
#gd .gd-tabs button{background:transparent;border-color:transparent}
#gd .gd-tabs button[aria-pressed=true],#gd #gd-send{background:#cfeb68;color:#12392f}
#gd button:disabled{opacity:.55;cursor:default}
#gd [hidden]{display:none!important}
#gd .gd-row{display:flex;align-items:center;justify-content:space-between;gap:10px;width:100%;text-align:left;font-variant-numeric:tabular-nums}
#gd .gd-row span:first-child{flex:1;min-width:0;overflow-wrap:anywhere;border-left:5px solid var(--producer);padding-left:10px}
#gd .gd-row[aria-pressed=true]{background:var(--r-green-soft);border-color:var(--r-green)}
#gd .gd-track{display:flex;overflow:hidden;background:var(--r-soft);border-radius:8px;height:10px;margin:10px 0}
#gd .gd-track span{height:100%}
#gd #gd-send{width:100%}
#gd #gd-note{font-size:14px;line-height:1.4;margin-bottom:8px;max-height:15dvh;overflow:auto}
#gd #gd-close{color:white;background:transparent;border-color:#ffffff55;min-width:44px}
#gd .gd-sub{color:var(--r-text-2);font-size:13px}
@media(max-width:640px){#gd{margin:auto 0 0;width:100%;max-height:96dvh;border-radius:22px 22px 0 0}}
</style>
<button id="gd-open" type="button" aria-haspopup="dialog"><i class="ph-bold ph-arrows-split" aria-hidden="true"></i> Distribuição agrupada</button>
<dialog id="gd" aria-labelledby="gd-title">
    <header>
        <div class="min-w-0"><h2 id="gd-title">Distribuição agrupada</h2><small class="truncate" id="gd-project"></small></div>
        <button type="button" id="gd-close" aria-label="Fechar distribuição">✕</button>
    </header>
    <div class="gd-body">
        <p id="gd-loading" role="status"></p>
        <fieldset id="gd-form" class="grid gap-4 min-w-0" hidden>
            <div class="gd-tabs" role="group" aria-label="Começar por">
                <button type="button" id="gd-by-product" aria-pressed="true">Por produto</button>
                <button type="button" id="gd-by-member" aria-pressed="false">Por produtor</button>
            </div>
            <label id="gd-first-wrap" hidden>Produtor prioritário<select id="gd-first"></select></label>
            <label>Produto disponível<select id="gd-product"></select></label>
            <div>
                <strong>Ordem de prioridade</strong>
                <p class="gd-sub">Toque nos produtores na ordem desejada. O restante vem das entregas mais antigas dos demais.</p>
                <input id="gd-search" type="search" placeholder="Buscar produtor" aria-label="Buscar produtor" hidden>
                <div id="gd-members" class="grid gap-2 mt-2 max-h-48 overflow-y-auto"></div>
            </div>
            <label>Destino<select id="gd-customer"></select></label>
            <label><span id="gd-label">Quantidade</span>
                <input id="gd-qty" type="text" inputmode="decimal" autocomplete="off" placeholder="0,000" maxlength="16">
            </label>
            <div class="flex flex-wrap gap-2">
                <button type="button" data-increment="1">+1</button>
                <button type="button" data-increment="5">+5</button>
                <button type="button" data-increment="10">+10</button>
                <button type="button" id="gd-all">Todo o saldo</button>
            </div>
        </fieldset>
        <section id="gd-preview" hidden tabindex="-1">
            <h3 class="font-bold mt-3" id="gd-summary"></h3>
            <div id="gd-track" class="gd-track" aria-hidden="true"></div>
            <div id="gd-lines" class="grid gap-3"></div>
        </section>
    </div>
    <footer>
        <div id="gd-note" role="status" aria-live="polite"></div>
        <div class="flex gap-2">
            <button id="gd-back" type="button" hidden>Editar</button>
            <button id="gd-send" type="button" disabled>Revisar divisão</button>
        </div>
    </footer>
</dialog>