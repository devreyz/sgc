import"../../qr-scanner-core-CTBFOQOA.js";(function(){const S=document.querySelector("[data-accounting-page]");if(!S)return;const O=S.dataset.accountingPage,g=new Intl.NumberFormat("pt-BR",{style:"currency",currency:"BRL"}),T=new Intl.NumberFormat("pt-BR",{minimumFractionDigits:0,maximumFractionDigits:4}),a=e=>String(e??"").replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;").replace(/"/g,"&quot;").replace(/'/g,"&#039;"),la={"circle-check":"ph-check-circle","chevron-left":"ph-caret-left","chevron-right":"ph-caret-right","list-tree":"ph-tree-structure","file-text":"ph-file-text","alert-triangle":"ph-warning","circle-alert":"ph-warning-circle",clock:"ph-clock",wallet:"ph-wallet",receipt:"ph-receipt","receipt-text":"ph-receipt",files:"ph-files","file-clock":"ph-file-dashed",send:"ph-paper-plane-tilt",search:"ph-magnifying-glass","folder-search":"ph-folder-open",settings:"ph-gear",printer:"ph-printer","key-round":"ph-key","external-link":"ph-arrow-square-out","pencil-line":"ph-pencil-line",x:"ph-x"},da=e=>{const s=String(e||"").trim();return s?s.startsWith("ph-")?s:la[s]||`ph-${s}`:"ph-circle"},d=e=>`
        <i
            class="ph-fill ${a(da(e))}"
            aria-hidden="true"
        ></i>
    `;document.querySelector('link[href*="@phosphor-icons"]');const C=(e,s="neutral")=>`
        <span
            class="acc-badge acc-badge-${a(s)}"
        >
            ${a(e)}
        </span>
    `,N=(e=4)=>Array.from({length:e},()=>'<div class="acc-skeleton"></div>').join("");function V(e){return e?`<div class="acc-document-actions" data-document-actions>
            <div class="acc-document-actions-buttons">
                ${e.download_url?`<a class="acc-button" href="${a(e.download_url)}" download>${d("ph-download-simple")} Baixar PDF atualizado</a>`:""}
                ${e.refresh_url?`<button type="button" class="acc-button" data-refresh-document="${a(e.refresh_url)}" data-status-url="${a(e.status_url)}">${d("ph-arrows-clockwise")} Atualizar PDF no Drive</button>`:""}
            </div>
            <p class="acc-document-feedback" data-document-feedback aria-live="polite">${a(e.drive_status_label)}${e.drive_updated_at?` · Última sincronização: ${a(e.drive_updated_at)} (Brasília)`:""}</p>
        </div>`:""}const K=new Set;document.addEventListener("click",async e=>{const s=e.target.closest?.("[data-refresh-document]");if(!s||K.has(s.dataset.refreshDocument))return;const o=s.closest("[data-document-actions]"),t=o.querySelector("[data-document-feedback]"),i=s.dataset.refreshDocument;K.add(i),s.disabled=!0,t.classList.remove("is-error"),t.textContent="Agendando atualização do PDF…";const c=()=>{s.disabled=!1,K.delete(i)};try{const h=await B(i,{});t.textContent=h.message;let l=0;const r=async()=>{if(!o.isConnected){c();return}try{const m=await R(s.dataset.statusUrl);m.drive_status==="synced"?(t.textContent=`PDF atualizado no Drive · ${m.drive_updated_at||""} (Brasília)`,c()):["failed","rejected"].includes(m.drive_status)?(t.textContent="A atualização do Drive não foi concluída. Confira a conexão ou os dados do comprovante. Você pode tentar novamente ou baixar o PDF atualizado.",t.classList.add("is-error"),c()):++l<12?setTimeout(r,5e3):(t.textContent="Atualização ainda pendente. O worker da fila documents precisa estar ativo. O download atualizado pode ser usado sem aguardar o Drive.",c())}catch{t.textContent="Não foi possível consultar a conclusão. Confira o status ao reabrir a página; a solicitação já foi enviada.",c()}};setTimeout(r,5e3)}catch(h){t.textContent=h.message,t.classList.add("is-error"),c()}});async function R(e,s){const o=await fetch(e,{headers:{Accept:"application/json","X-Requested-With":"XMLHttpRequest"},credentials:"same-origin",cache:"no-store",signal:s}),t=await o.json().catch(()=>({}));if(!o.ok)throw new Error(t.message||"Não foi possível carregar os dados.");return t}async function B(e,s){const o=document.querySelector('meta[name="csrf-token"]')?.content||"",t=await fetch(e,{method:"POST",headers:{Accept:"application/json","Content-Type":"application/json","X-Requested-With":"XMLHttpRequest","X-CSRF-TOKEN":o},credentials:"same-origin",cache:"no-store",body:JSON.stringify(s||{})}),i=await t.json().catch(()=>({}));if(!t.ok){const c=Array.isArray(i.issues)?i.issues.map(h=>h.message).join(" "):"";throw new Error(c||i.message||"Não foi possível concluir a ação.")}return i}function H(e,s){e&&(e.innerHTML=`
            <div
                class="acc-error"
                role="alert"
            >
                ${a(s.message||s)}
            </div>
        `)}function U(e,s){const o=new URL(e,window.location.origin);return Object.entries(s||{}).forEach(([t,i])=>{i!==""&&i!==null&&i!==void 0&&o.searchParams.set(t,i)}),o.toString()}const ua=e=>encodeURIComponent(String(e??"")),J=(e,s="Copiar",o="")=>`
        <button
            class="acc-button acc-copy-button ${a(o)}"
            type="button"
            data-copy-text="${a(ua(e))}"
        >
            ${d("ph-copy")}

            <span data-copy-label>
                ${a(s)}
            </span>
        </button>
    `;async function pa(e){const s=String(e??"");if(navigator.clipboard?.writeText){await navigator.clipboard.writeText(s);return}const o=document.createElement("textarea");o.value=s,o.setAttribute("readonly",""),o.style.position="fixed",o.style.opacity="0",o.style.pointerEvents="none",document.body.appendChild(o),o.select();try{document.execCommand("copy")}finally{o.remove()}}function ma(e){const s=e.querySelector("[data-copy-label]"),o=s?.textContent||"Copiar";e.classList.add("is-copied"),s&&(s.textContent="Copiado"),window.clearTimeout(e._copyTimer),e._copyTimer=window.setTimeout(()=>{e.classList.remove("is-copied"),s&&(s.textContent=o)},1400)}document.addEventListener("click",async e=>{const s=e.target.closest("[data-copy-text], [data-copy-value]");if(!s)return;e.preventDefault(),e.stopPropagation();const o=s.dataset.copyText?decodeURIComponent(s.dataset.copyText):s.dataset.copyValue||"";try{await pa(o),ma(s)}catch{const i=s.querySelector("[data-copy-label]");i&&(i.textContent="Falhou",window.setTimeout(()=>{i.textContent="Copiar"},1400))}});async function va(){const e=document.querySelector("[data-queue-list]"),s=document.querySelector("[data-queue-summary]"),o=document.querySelector("[data-queue-total]");if(!e||!s)return;e.innerHTML=N(4);const t=c=>{const h=String(c?.label||"").toLowerCase();if(/erro|integridade|corrigir|falha|inconsist/.test(h))return"ph-warning-circle";if(/rascunho|prepar|completar/.test(h))return"ph-receipt";if(/autoriza|aprova/.test(h))return"ph-check-circle";if(/saldo|receb|pagamento/.test(h))return"ph-clock-countdown";switch(String(c?.tone||"")){case"danger":case"warning":return"ph-warning-circle";case"success":return"ph-check-circle";case"info":case"cyan":return"ph-folder-open";case"violet":case"purple":return"ph-receipt";default:return"ph-folder"}},i=c=>{switch(String(c?.tone||"")){case"danger":return"Corrigir";case"warning":return"Preparar";case"success":return"Pronto";case"info":case"cyan":return"Acompanhar";case"violet":case"purple":return"Revisar";default:return"Pendente"}};try{const c=await R(S.dataset.queueUrl),h=S.dataset.processesUrl,l=Number(c.summary?.open_processes||0),r=Number(c.summary?.open_amount||0),m=c.summary?.workflow_label||"Fluxo contábil",w=c.queue||[],L=w.reduce((v,k)=>v+Number(k.count||0),0);if(o&&(o.innerHTML=`
                    <i
                        class="ph-fill ph-folder"
                        aria-hidden="true"
                    ></i>

                    ${a(L)}
                `),s.innerHTML=`
                <article class="accounting-primary">
                    <div>
                        <div class="accounting-primary-label">
                            <i
                                class="ph-fill ph-clock-countdown"
                                aria-hidden="true"
                            ></i>

                            Saldo a receber
                        </div>

                        <div class="accounting-primary-value">
                            ${g.format(r)}
                        </div>

                        <div class="accounting-primary-helper">
                            Valor que permanece pendente
                            nos faturamentos em andamento.
                        </div>
                    </div>

                    <div class="accounting-primary-foot">
                        <span>
                            Processos em andamento:

                            <strong>
                                ${a(l)}
                            </strong>
                        </span>

                        <span>
                            ${a(m)}
                        </span>
                    </div>
                </article>

                <div class="accounting-secondary">
                    <div class="accounting-kpis">
                        <article class="accounting-kpi">
                            <div class="accounting-kpi-head">
                                <span
                                    class="accounting-kpi-icon"
                                    aria-hidden="true"
                                >
                                    <i
                                        class="ph-fill ph-receipt"
                                    ></i>
                                </span>

                                <span class="accounting-kpi-label">
                                    Faturamentos em andamento
                                </span>
                            </div>

                            <strong>
                                ${a(l)}
                            </strong>
                        </article>

                        <article
                            class="accounting-kpi workflow"
                        >
                            <div class="accounting-kpi-head">
                                <span
                                    class="accounting-kpi-icon"
                                    aria-hidden="true"
                                >
                                    <i
                                        class="ph-fill ph-check-circle"
                                    ></i>
                                </span>

                                <span class="accounting-kpi-label">
                                    Fluxo contábil
                                </span>
                            </div>

                            <strong>
                                5 etapas
                            </strong>
                        </article>
                    </div>

                    <div class="accounting-workflow">
                        <div class="workflow-head">
                            <strong>
                                Situação operacional
                            </strong>

                            <span>
                                ${a(m)}
                            </span>
                        </div>

                        <div class="workflow-steps">
                            <div class="workflow-step">
                                <span
                                    class="workflow-step-icon"
                                    aria-hidden="true"
                                >
                                    <i
                                        class="ph-fill ph-receipt"
                                    ></i>
                                </span>

                                <div class="workflow-step-copy">
                                    <strong>
                                        Processos abertos
                                    </strong>

                                    <span>
                                        ${a(l)}
                                        faturamento(s)
                                        em acompanhamento
                                    </span>
                                </div>
                            </div>

                            <div class="workflow-step">
                                <span
                                    class="workflow-step-icon"
                                    aria-hidden="true"
                                >
                                    <i
                                        class="ph-fill ph-warning-circle"
                                    ></i>
                                </span>

                                <div class="workflow-step-copy">
                                    <strong>
                                        Pendências na fila
                                    </strong>

                                    <span>
                                        ${a(L)}
                                        processo(s)
                                        exigindo atenção
                                    </span>
                                </div>
                            </div>

                            <div class="workflow-step">
                                <span
                                    class="workflow-step-icon"
                                    aria-hidden="true"
                                >
                                    <i
                                        class="ph-fill ph-check-circle"
                                    ></i>
                                </span>

                                <div class="workflow-step-copy">
                                    <strong>
                                        Fluxo
                                    </strong>

                                    <span>
                                        ${a(m)}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            `,c.empty||!w.length){e.innerHTML=`
                    <div class="acc-empty">
                        <div>
                            <span
                                class="empty-icon"
                                aria-hidden="true"
                            >
                                <i
                                    class="ph-fill ph-check-circle"
                                ></i>
                            </span>

                            <strong>
                                Nenhuma ação pendente
                            </strong>

                            <span>
                                A fila contábil está limpa
                                neste momento.
                            </span>
                        </div>
                    </div>
                `;return}e.innerHTML=w.map(v=>{const k=v.url||U(h,v.filters),y=String(v.tone||"neutral"),q=t(v),j=i(v);return`
                                <a
                                    class="acc-queue-row acc-tone-${a(y)}"
                                    href="${a(k)}"
                                >
                                    <span class="queue-main">
                                        <span
                                            class="acc-queue-icon"
                                            aria-hidden="true"
                                        >
                                            <i
                                                class="ph-fill ${a(q)}"
                                            ></i>
                                        </span>

                                        <span class="acc-queue-copy">
                                            <strong>
                                                ${a(v.label)}
                                            </strong>

                                            <span>
                                                Abrir processos relacionados
                                            </span>
                                        </span>
                                    </span>

                                    <span class="queue-status">
                                        ${a(j)}
                                    </span>

                                    <span class="acc-queue-count">
                                        ${a(v.count)}
                                    </span>

                                    <span
                                        class="acc-queue-arrow"
                                        aria-hidden="true"
                                    >
                                        <i
                                            class="ph-fill ph-arrow-right"
                                        ></i>
                                    </span>
                                </a>
                            `}).join("")}catch(c){o&&(o.innerHTML=`
                    <i
                        class="ph-fill ph-warning-circle"
                        aria-hidden="true"
                    ></i>

                    —
                `),H(e,c)}}function ha(e){const s=e.critical_issues?C(`${e.critical_issues} erro(s)`,"danger"):e.preparation_issues?C(`${e.preparation_issues} item(ns)`,"warning"):C("Pronto","success");return`
            <tr>
                <td>
                    <a
                        class="acc-link"
                        href="${a(e.url)}"
                    >
                        ${a(e.number)}
                    </a>

                    <div class="acc-muted">
                        ${a(e.issued_at||"")}
                    </div>
                </td>

                <td>
                    <strong>
                        ${a(e.project)}
                    </strong>

                    <div class="acc-muted">
                        ${a(e.project_code||"")}
                    </div>
                </td>

                <td>
                    ${a(e.recipient)}

                    <div class="acc-muted">
                        ${a(e.recipient_type)}
                    </div>
                </td>

                <td>
                    ${C(e.state.label,e.state.tone)}

                    <div class="acc-muted">
                        ${a(e.state.next_action)}
                    </div>
                </td>

                <td class="acc-money">
                    ${g.format(e.net||0)}

                    <div class="acc-muted">
                        Saldo
                        ${g.format(e.remaining||0)}
                    </div>
                </td>

                <td>
                    ${s}
                </td>

                <td class="process-action-column">
                    <a
                        class="process-open"
                        href="${a(e.url)}"
                        aria-label="Acessar ${a(e.number)}"
                    >
                        Acessar

                        <i
                            class="ph-fill ph-arrow-right"
                            aria-hidden="true"
                        ></i>
                    </a>
                </td>
            </tr>
        `}function ga(e){const s=e.critical_issues?`${a(e.critical_issues)} erro(s)`:e.preparation_issues?`${a(e.preparation_issues)} item(ns) a completar`:"Pronto";return`
            <article
                class="acc-mobile-row"
                data-tone="${a(e.state.tone||"neutral")}"
            >
                <div class="acc-mobile-head">
                    <div class="mobile-process-main">
                        <a
                            class="acc-link"
                            href="${a(e.url)}"
                        >
                            ${a(e.number)}
                        </a>

                        <span class="acc-muted">
                            ${a(e.project)}
                        </span>
                    </div>

                    ${C(e.state.label,e.state.tone)}
                </div>

                <div class="acc-mobile-meta">
                    <span>
                        Destinatário

                        <strong>
                            ${a(e.recipient)}
                        </strong>
                    </span>

                    <span>
                        Valor líquido

                        <strong>
                            ${g.format(e.net||0)}
                        </strong>
                    </span>

                    <span>
                        Próxima ação

                        <strong>
                            ${a(e.state.next_action)}
                        </strong>
                    </span>

                    <span>
                        Conferência

                        <strong>
                            ${s}
                        </strong>
                    </span>
                </div>

                <div class="mobile-process-actions">
                    <a
                        class="process-open"
                        href="${a(e.url)}"
                    >
                        Acessar

                        <i
                            class="ph-fill ph-arrow-right"
                            aria-hidden="true"
                        ></i>
                    </a>
                </div>
            </article>
        `}async function ba(){const e=document.querySelector("[data-process-filters]"),s=document.querySelector("[data-process-table]"),o=document.querySelector("[data-process-mobile]"),t=document.querySelector("[data-process-pagination]");if(!e||!s||!o||!t)return;const i=e.elements.project,c=e.elements.organization,h=e.elements.customer;let l,r=!1;const m=new URLSearchParams(window.location.search);["search","project","organization","customer","from","until","financial_status","authorization_status","fiscal_status","accountability_status","pending"].forEach(v=>{m.has(v)&&e.elements[v]&&(e.elements[v].value=m.get(v))});async function w(v=1){l?.abort(),l=new AbortController,s.innerHTML=`
                <tr>
                    <td colspan="7">
                        ${N(5)}
                    </td>
                </tr>
            `,o.innerHTML=N(5),t.innerHTML="";const k=Object.fromEntries(new FormData(e).entries());k.page=v;try{const y=await R(U(S.dataset.processesDataUrl,k),l.signal),q=y.processes;r||(i&&(i.innerHTML='<option value="">Todos os projetos</option>'+(y.filters?.projects||[]).map(b=>`
                                        <option value="${a(b.id)}">
                                            ${a(b.label)}
                                        </option>
                                    `).join(""),i.value=k.project||""),c&&(c.innerHTML='<option value="">Todas as organizações</option>'+(y.filters?.organizations||[]).map(b=>`
                                        <option value="${a(b.id)}">
                                            ${a(b.label)}
                                        </option>
                                    `).join(""),c.value=k.organization||""),h&&(h.innerHTML='<option value="">Todos os clientes</option>'+(y.filters?.customers||[]).map(b=>`
                                        <option value="${a(b.id)}">
                                            ${a(b.label)}
                                        </option>
                                    `).join(""),h.value=k.customer||""),r=!0),q.data.length?(s.innerHTML=q.data.map(ha).join(""),o.innerHTML=q.data.map(ga).join("")):(s.innerHTML=`
                        <tr>
                            <td colspan="7">
                                <div class="acc-empty">
                                    Nenhum processo encontrado.
                                </div>
                            </td>
                        </tr>
                    `,o.innerHTML=`
                        <div class="acc-empty">
                            Nenhum processo encontrado.
                        </div>
                    `),t.innerHTML=`
                    <span>
                        ${a(q.from||0)}
                        –
                        ${a(q.to||0)}
                        de
                        ${a(q.total||0)}
                    </span>

                    <div class="acc-pagination-actions">
                        <button
                            class="acc-button"
                            type="button"
                            data-page="${q.current_page-1}"
                            ${q.current_page<=1?"disabled":""}
                        >
                            ${d("ph-caret-left")}

                            Anterior
                        </button>

                        <button
                            class="acc-button"
                            type="button"
                            data-page="${q.current_page+1}"
                            ${q.current_page>=q.last_page?"disabled":""}
                        >
                            Próxima

                            ${d("ph-caret-right")}
                        </button>
                    </div>
                `,t.querySelectorAll("[data-page]").forEach(b=>b.addEventListener("click",()=>w(Number(b.dataset.page))));const j=new URL(window.location.href);Object.entries(k).forEach(([b,$])=>$?j.searchParams.set(b,$):j.searchParams.delete(b)),j.searchParams.delete("page"),history.replaceState(history.state||{},"",j)}catch(y){y.name!=="AbortError"&&(s.innerHTML=`
                        <tr>
                            <td colspan="7">
                                <div class="acc-error">
                                    ${a(y.message)}
                                </div>
                            </td>
                        </tr>
                    `,H(o,y))}}let L;e.addEventListener("input",v=>{clearTimeout(L),L=setTimeout(()=>w(1),v.target.name==="search"?320:0)}),e.addEventListener("change",v=>{v.target.matches('select, input[type="date"]')&&w(1)}),e.addEventListener("submit",v=>{v.preventDefault(),w(1)}),e.querySelector("[data-clear-filters]")?.addEventListener("click",()=>{e.reset(),w(1)}),w(Number(m.get("page")||1))}function aa(e){const s=e.data||[];if(!s.length)return`
                <div class="acc-empty">
                    Nenhuma distribuição vinculada.
                </div>
            `;const o=`
            <div class="acc-data-table-block acc-data-table-distributions">
                <div class="acc-table-tools">
                    <div class="acc-table-tools-copy">
                        ${d("ph-arrows-left-right")}

                        <div>
                            <strong>
                                Distribuições
                            </strong>

                            <span>
                                Destinos e valores distribuídos
                                a partir das entregas recebidas.
                            </span>
                        </div>
                    </div>
                </div>

                <div class="acc-table-wrap">
                    <table class="acc-table acc-workspace-table">
                        <thead>
                            <tr>
                                <th>
                                    Origem
                                </th>

                                <th>
                                    Produto e destino
                                </th>

                                <th>
                                    Membro
                                </th>

                                <th>
                                    Quantidade
                                </th>

                                <th>
                                    Valor
                                </th>

                                <th class="acc-copy-column">
                                    Copiar
                                </th>
                            </tr>
                        </thead>

                        <tbody>
                            ${s.map(t=>{const i=[`Data: ${t.parent?.date||"Sem origem"}`,`Entrega: ${t.parent?.id?`#${t.parent.id}`:"—"}`,`Produto: ${t.product||""}`,`Destino: ${t.customer||""}`,`Membro: ${t.member||""}`,`Quantidade: ${T.format(t.quantity||0)} ${t.unit||""}`.trim(),`Valor: ${g.format(t.gross_value||0)}`,`Preço unitário: ${g.format(t.unit_price||0)} / ${t.unit||""}`].join(`
`);return`
                                                <tr>
                                                    <td>
                                                        ${a(t.parent?.date||"Sem origem")}

                                                        <div class="acc-muted">
                                                            Entrega #
                                                            ${a(t.parent?.id||"—")}
                                                        </div>
                                                    </td>

                                                    <td>
                                                        <strong>
                                                            ${a(t.product)}
                                                        </strong>

                                                        <div class="acc-muted">
                                                            ${a(t.customer)}
                                                        </div>
                                                    </td>

                                                    <td>
                                                        ${a(t.member)}
                                                    </td>

                                                    <td>
                                                        ${T.format(t.quantity||0)}

                                                        ${a(t.unit)}
                                                    </td>

                                                    <td class="acc-money">
                                                        ${g.format(t.gross_value||0)}

                                                        <div class="acc-muted">
                                                            ${g.format(t.unit_price||0)}

                                                            /

                                                            ${a(t.unit)}
                                                        </div>
                                                    </td>

                                                    <td class="acc-copy-column">
                                                        ${J(i,"Copiar","acc-button-icon-copy")}
                                                    </td>
                                                </tr>
                                            `}).join("")}
                        </tbody>
                    </table>
                </div>
            </div>
        `;return(e.last_page||1)<=1?o:o+`
            <div class="acc-pagination">
                <span>
                    ${a(e.from||0)}
                    –
                    ${a(e.to||0)}
                    de
                    ${a(e.total||0)}
                </span>

                <div class="acc-pagination-actions">
                    <button
                        class="acc-button"
                        type="button"
                        data-dist-page="${e.current_page-1}"
                        ${e.current_page<=1?"disabled":""}
                    >
                        ${d("ph-caret-left")}

                        Anterior
                    </button>

                    <button
                        class="acc-button"
                        type="button"
                        data-dist-page="${e.current_page+1}"
                        ${e.current_page>=e.last_page?"disabled":""}
                    >
                        Próxima

                        ${d("ph-caret-right")}
                    </button>
                </div>
            </div>
        `}function fa(e){if(!e?.length)return`
                <div class="acc-empty">
                    Este registro legado ainda não possui
                    linhas consolidadas no snapshot.
                </div>
            `;const s=new Map;return e.forEach(o=>{const t=String(o.unit||"un").trim()||"un",i=t.toLocaleLowerCase("pt-BR"),c=s.get(i)||{unit:t,quantity:0};c.quantity+=Math.round(Number(o.quantity||0)*1e8),s.set(i,c)}),`
            <div class="acc-data-table-block acc-data-table-delivered">
                <div class="acc-table-tools">
                    <div class="acc-table-tools-copy">
                        ${d("ph-package")}

                        <div>
                            <strong>
                                Total entregue
                            </strong>

                            <span>
                                Produtos e quantidades
                                consolidados no faturamento.
                            </span>
                        </div>
                    </div>
                </div>

                <div class="acc-table-wrap">
                    <table class="acc-table acc-workspace-table">
                        <thead>
                            <tr>
                                <th>
                                    Produto
                                </th>

                                <th>
                                    Quantidade
                                </th>

                                <th>
                                    Preço unitário
                                </th>

                                <th>
                                    Valor documental
                                </th>

                                <th class="acc-copy-column">
                                    Copiar
                                </th>
                            </tr>
                        </thead>

                        <tbody>
                            ${e.map(o=>{const t=[`Produto: ${o.product||""}`,o.project?`Projeto: ${o.project}`:"",`Quantidade: ${T.format(Number(o.quantity||0))} ${o.unit||""}`.trim(),`Preço unitário: ${g.format(Number(o.unit_price||0))}`,`Valor documental: ${g.format(Number(o.document_amount||0))}`].filter(Boolean).join(`
`);return`
                                                <tr>
                                                    <td>
                                                        <strong>
                                                            ${a(o.product)}
                                                        </strong>

                                                        <div class="acc-muted">
                                                            ${a(o.project||"")}
                                                        </div>
                                                    </td>

                                                    <td>
                                                        ${T.format(Number(o.quantity||0))}

                                                        ${a(o.unit)}
                                                    </td>

                                                    <td class="acc-money">
                                                        ${g.format(Number(o.unit_price||0))}
                                                    </td>

                                                    <td class="acc-money">
                                                        <strong>
                                                            ${g.format(Number(o.document_amount||0))}
                                                        </strong>
                                                    </td>

                                                    <td class="acc-copy-column">
                                                        ${J(t,"Copiar","acc-button-icon-copy")}
                                                    </td>
                                                </tr>
                                            `}).join("")}
                        </tbody>
                    </table>
                </div>
                <section class="acc-delivered-totals" aria-label="Total entregue por unidade">
                    <div>
                        <strong>Total entregue por unidade</strong>
                        <span>Quantidades somadas sem misturar unidades de medida.</span>
                    </div>
                    <dl>
                        ${Array.from(s.values()).map(o=>`
                            <div>
                                <dt>${a(o.unit)}</dt>
                                <dd>${T.format(o.quantity/1e8)} ${a(o.unit)}</dd>
                            </div>
                        `).join("")}
                    </dl>
                </section>
            </div>
        `}function $a(e){return e?.length?`
            <ul class="acc-simple-list">
                ${e.map(s=>`
                                <li class="acc-simple-item">
                                    <strong>
                                        Versão
                                        ${a(s.sequence)}
                                        ·
                                        ${a(s.label)}
                                    </strong>

                                    ${s.organization?`
                                                <span>
                                                    Organização:
                                                    ${a(s.organization)}
                                                </span>
                                            `:""}

                                    <span>
                                        Enviada em
                                        ${a(s.sent_at||"—")}
                                        por
                                        ${a(s.sent_by||"Membro não identificado")}
                                    </span>

                                    ${s.responded_at?`
                                                <span>
                                                    Resposta em
                                                    ${a(s.responded_at)}
                                                    por
                                                    ${a(s.responded_by||"Representante autorizado")}
                                                </span>
                                            `:""}

                                    ${s.validity?`
                                                <span>
                                                    Validade atual:
                                                    ${a(s.validity)}
                                                </span>
                                            `:""}

                                    ${s.message?`
                                                <p class="acc-auth-message">
                                                    ${a(s.message)}
                                                </p>
                                            `:""}

                                    ${s.invalidation_reason?`
                                                <p class="acc-auth-message acc-auth-warning">
                                                    ${a(s.invalidation_reason)}
                                                </p>
                                            `:""}
                                </li>
                            `).join("")}
            </ul>
        `:`
                <div class="acc-empty">
                    Processo anterior ao workflow de autorização.
                </div>
            `}function ya(e){const s=e.access||{};if(s.applicable===!1)return`
                <div class="acc-guidance">
                    <strong>
                        Destinatário individual
                    </strong>

                    <span>
                        Este processo não exige autorização
                        por representante de uma organização compradora.
                    </span>
                </div>
            `;const o=s.recipients||[];return`
            <section class="acc-auth-access">
                <h3 class="acc-section-title">
                    Quem responde pela organização
                </h3>

                ${o.length?`
                            <ul class="acc-simple-list">
                                ${o.map(t=>`
                                                <li class="acc-simple-item">
                                                    <strong>
                                                        ${a(t.name||"Representante autorizado")}
                                                        ·
                                                        ${a(t.email)}
                                                    </strong>

                                                    <span>
                                                        ${t.has_account?"Conta ativa":"Aguardando primeiro acesso"}

                                                        ${t.last_access_at?` · último acesso ${a(t.last_access_at)}`:""}
                                                    </span>
                                                </li>
                                            `).join("")}
                            </ul>
                        `:`
                            <div class="acc-error">
                                Nenhum e-mail foi autorizado para responder
                                por esta organização.

                                O e-mail do cadastro geral, sozinho,
                                não concede poder de aprovação.
                            </div>
                        `}

                ${S.dataset.canSendAuthorization==="1"?`
                            <form
                                class="acc-inline-form"
                                data-access-form
                            >
                                <label class="acc-field">
                                    <span>
                                        E-mail autorizado
                                    </span>

                                    <input
                                        class="acc-input"
                                        type="email"
                                        name="email"
                                        required
                                        maxlength="255"
                                        value="${a(s.organization_email||"")}"
                                        placeholder="representante@organizacao.gov.br"
                                    >
                                </label>

                                <label class="acc-field">
                                    <span>
                                        Nome do responsável
                                    </span>

                                    <input
                                        class="acc-input"
                                        name="name"
                                        maxlength="255"
                                        value="${a(s.organization_contact||"")}"
                                    >
                                </label>

                                <button
                                    class="acc-button"
                                    type="submit"
                                >
                                    ${d("ph-key")}

                                    Autorizar e-mail
                                </button>

                                <div
                                    class="acc-action-feedback"
                                    data-access-feedback
                                ></div>
                            </form>
                        `:""}

                ${e.state==="sent"?`
                            <div class="acc-guidance">
                                <strong>
                                    Solicitação enviada.
                                </strong>

                                <span>
                                    A resposta é feita em
                                    Portal do Comprador → Autorizações.

                                    O processo volta automaticamente
                                    para esta fila quando for autorizado
                                    ou quando houver pedido de correção.
                                </span>

                                ${s.buyer_url?`
                                            <a
                                                class="acc-button"
                                                href="${a(s.buyer_url)}"
                                            >
                                                ${d("ph-arrow-square-out")}

                                                Abrir tela da organização
                                            </a>
                                        `:""}
                            </div>
                        `:""}
            </section>
        `}function ea(e){const s=e.data||[],o=`
            <p
                class="acc-muted acc-panel-inset"
            >
                Documentos de origem e repasse.
                Seus totais não formam o valor deste faturamento.
            </p>

            <div class="acc-receipt-results">
                ${s.length?s.map(t=>`
                                    <article class="acc-receipt-card">
                                        <div class="acc-receipt-card-main">
                                            <div>
                                                <strong>
                                                    ${a(t.number)}
                                                    ·
                                                    ${a(t.member)}
                                                </strong>

                                                <div class="acc-muted">
                                                    ${a(t.included_distributions||0)}
                                                    distribuição(ões)
                                                    incluída(s)
                                                    neste faturamento
                                                </div>
                                            </div>

                                            ${C(t.status_label,t.status==="paid"?"success":"warning")}
                                        </div>

                                        <div class="acc-receipt-actions">
                                            ${V(t.document_actions)}
                                            ${t.detail_url?`
                                                        <button
                                                            class="acc-button"
                                                            type="button"
                                                            data-related-detail="${a(t.detail_url)}"
                                                            data-related-title="${a(t.number)}"
                                                        >
                                                            ${d("ph-list-bullets")}

                                                            Ver distribuições
                                                        </button>
                                                    `:""}

                                            ${t.reprint_url?`
                                                        <a
                                                            class="acc-button"
                                                            href="${a(t.reprint_url)}"
                                                            target="_blank"
                                                            rel="noopener"
                                                        >
                                                            ${d("ph-file-text")}

                                                            Abrir documento
                                                        </a>
                                                    `:""}
                                        </div>
                                    </article>
                                `).join(""):`
                            <div class="acc-empty">
                                Nenhum documento de origem relacionado
                                às distribuições deste faturamento.
                            </div>
                        `}
            </div>
        `;return(e.last_page||1)<=1?o:o+`
            <div class="acc-pagination">
                <span>
                    ${a(e.from||0)}
                    –
                    ${a(e.to||0)}
                    de
                    ${a(e.total||0)}
                </span>

                <div class="acc-pagination-actions">
                    <button
                        class="acc-button"
                        type="button"
                        data-producer-page="${e.current_page-1}"
                        ${e.current_page<=1?"disabled":""}
                    >
                        ${d("ph-caret-left")}

                        Anterior
                    </button>

                    <button
                        class="acc-button"
                        type="button"
                        data-producer-page="${e.current_page+1}"
                        ${e.current_page>=e.last_page?"disabled":""}
                    >
                        Próxima

                        ${d("ph-caret-right")}
                    </button>
                </div>
            </div>
        `}async function _a(e,s){let o=document.querySelector("[data-related-receipt-dialog]");if(!o){o=document.createElement("dialog"),o.className="acc-dialog acc-dialog-wide acc-related-dialog",o.dataset.relatedReceiptDialog="",o.innerHTML=`
                <div class="acc-dialog-head">
                    <div class="acc-dialog-title">
                        <span class="acc-dialog-icon">
                            ${d("ph-arrows-left-right")}
                        </span>

                        <div>
                            <strong
                                data-related-receipt-title
                            ></strong>

                            <span>
                                Distribuições deste documento
                                e faturamentos relacionados
                            </span>
                        </div>
                    </div>

                    <button
                        class="acc-button acc-dialog-close"
                        type="button"
                        data-related-close
                        aria-label="Fechar"
                    >
                        ${d("ph-x")}
                    </button>
                </div>

                <div
                    class="acc-dialog-body"
                    data-related-receipt-content
                ></div>

                <footer class="acc-dialog-footer">
                    <button
                        class="acc-button"
                        type="button"
                        data-related-footer-close
                    >
                        ${d("ph-x-circle")}

                        Fechar
                    </button>
                </footer>
            `,document.body.appendChild(o);const i=()=>o.close();o.querySelector("[data-related-close]").addEventListener("click",i),o.querySelector("[data-related-footer-close]").addEventListener("click",i),o.addEventListener("click",c=>{c.target===o&&i()})}o.querySelector("[data-related-receipt-title]").textContent=s||"Documento de origem";const t=o.querySelector("[data-related-receipt-content]");t.innerHTML=N(4),o.showModal();try{t.innerHTML=sa(await R(e))}catch(i){H(t,i)}}function wa(e){if(!e)return"";const s={members:"Uma seção por cliente, com associados em ordem alfabética, produtos por preço, quantidades, valores e ajustes.",acceptance:"Produtos entregues, unidade de comercialização, quantidades, valores unitários e total. Textos e assinaturas são opcionais no modelo.",documents:"Folha, comprovantes dos associados e anexos relacionados, identificando o titular de cada documento."};return`<section class="acc-report-exports" data-report-exports>
            <header><h3>Relatórios do faturamento</h3><p>Gerados com a captura atual dos dados, sem emitir comprovantes, registrar aceite ou movimentar pagamentos.</p></header>
            <div class="acc-report-filters">
                <label class="acc-field"><span>Escopo das entregas</span><select class="acc-select" data-report-scope>
                    <option value="billing">Somente distribuições desta folha</option>
                    ${e.can_project_period?'<option value="project_period">Destinatário no período e projeto(s) da folha</option>':""}
                </select></label>
                <label class="acc-field"><span>Projeto</span><select class="acc-select" data-report-project><option value="">Todos os projetos desta folha</option>
                    ${e.projects.map(o=>`<option value="${a(o.id)}">${a(o.title)}</option>`).join("")}
                </select></label>
            </div>
            <p class="acc-muted">A relação de documentos sempre se refere à folha completa. Os demais relatórios respeitam o escopo e o projeto selecionados. Para aplicar um modelo de projeto específico em folhas com vários projetos, selecione o projeto acima.</p>
            <div class="acc-report-export-list">${e.documents.map(o=>`<article><h4>${a(o.title)}</h4><p>${a(s[o.type])}</p>
                <div class="acc-document-actions-buttons"><a class="acc-button" data-report-export="${a(o.type)}" data-report-base-url="${a(o.url)}" href="${a(Q(o.url+"?download=1"))}" download>${d("ph-download-simple")} Baixar PDF</a>
                <a class="acc-button" data-report-export="${a(o.type)}" data-report-base-url="${a(o.url)}" data-preview-report data-sgc-pdf href="${a(Q(o.url+"?download=0"))}" target="_blank" rel="noopener">${d("ph-eye")} Visualizar</a></div>
            </article>`).join("")}</div>
            ${e.settings_url?`<a class="acc-button" href="${a(e.settings_url)}">${d("ph-gear")} Personalizar nos PDFs do Sistema</a>`:""}
        </section>`}function ka(e){const s=e.querySelector("[data-report-scope]").value,o=e.querySelector("[data-report-project]").value;e.querySelectorAll("[data-report-export]").forEach(t=>{const i=new URL(t.dataset.reportBaseUrl,location.href);i.searchParams.set("download",t.hasAttribute("data-preview-report")?"0":"1"),t.dataset.reportExport!=="documents"&&(i.searchParams.set("scope",s),o&&i.searchParams.set("project",o)),t.href=Q(i.href)})}function Q(e){const s=new URL(e,location.href);return s.searchParams.set("_sgc_report",globalThis.crypto?.randomUUID?.()||`${Date.now()}-${Math.random().toString(36).slice(2)}`),s.href}function qa(e){const s=e.target.closest?.("[data-report-export]");s&&(s.href=Q(s.href))}function xa(e,s){if(!e)return'<div class="acc-empty">Conferência indisponível.</div>';const o=e.summary,t=c=>T.format(Number(c||0)),i=c=>c==null?"Não disponível":g.format(Number(c));return`
            <div class="acc-reconciliation">
                <header class="acc-reconciliation-head">
                    <div><h3>Conferência de valores e quantidades</h3>
                        <p>Use os alertas para revisar os documentos e conferir as pendências da folha.</p>
                        <small>Conferido em ${a(e.checked_at)} · Dados de toda a folha, sem limite de paginação.</small>
                    </div>
                    <div class="acc-reconciliation-actions">
                        <button type="button" class="acc-button" data-recheck-documents>${d("ph-arrows-clockwise")} Conferir novamente</button>
                        <button type="button" class="acc-button" data-export-reconciliation>${d("ph-download-simple")} Exportar relatório CSV</button>
                    </div>
                </header>
                <div class="acc-reconciliation-cards">
                    <div><span>Distribuições na folha</span><strong>${a(o.distributions)}</strong></div>
                    <div><span>Nos comprovantes dos membros</span><strong>${a(o.covered)} / ${a(o.distributions)}</strong></div>
                    <div><span>Sem comprovante do membro</span><strong>${a(o.uncovered)}</strong></div>
                    <div><span>Comprovantes analisados</span><strong>${a(o.member_documents)}</strong></div>
                </div>
                <section class="acc-reconciliation-section">
                    <h4>${e.warning_count?`${a(e.warning_count)} alerta(s) para revisar`:"Nenhuma divergência detectada nas verificações disponíveis"} · ${a(e.info_count)} aviso(s) de contexto</h4>
                    <ul class="acc-reconciliation-alerts">
                        ${e.alerts.map(c=>`
                            <li class="is-${c.level==="info"?"info":"warning"}">
                                <strong>${d(c.level==="info"?"ph-info":"ph-warning")} ${a(c.message)}</strong>
                                <p><b>Como revisar:</b> ${a(c.solution)}</p>
                                ${c.code==="billing_only_distributions"&&S.dataset.regularizeReceiptsUrl?`
                                    <div class="acc-reconciliation-actions"><a class="acc-button primary" href="${a(S.dataset.regularizeReceiptsUrl)}">${d("ph-receipt")} Regularizar comprovantes pendentes</a></div>
                                `:""}
                                ${["empty_billing","duplicate_billing_selection","billing_links_changed","billing_line_ids_changed","product_totals_changed"].includes(c.code)&&s?`
                                    <div class="acc-reconciliation-actions"><a class="acc-button" href="${a(s)}">Revisar seleção do faturamento</a></div>
                                `:""}
                                ${c.ids.length?`<details><summary>Ver ${a(c.ids.length)} distribuição(ões)</summary><p>${c.ids.map(h=>`#${a(h)}`).join(", ")}</p></details>`:""}
                            </li>
                        `).join("")||'<li class="is-info">Os conjuntos e totais conferidos correspondem. Consulte os limites da análise abaixo.</li>'}
                    </ul>
                </section>
                <section class="acc-reconciliation-section">
                    <h4>Quantidades por unidade de medida</h4>
                    <p>“Coberta” considera cada distribuição uma única vez, pela seleção salva dos comprovantes ativos, usando sua quantidade atual.</p>
                    <div class="acc-table-wrap"><table class="acc-table"><thead><tr><th>Unidade</th><th>Folha documental</th><th>Registros atuais da folha</th><th>Coberta por comprovantes</th><th>Sem comprovante</th></tr></thead><tbody>
                    ${e.units.map(c=>`<tr><td>${a(c.unit)}</td><td>${e.sheet_quantities_available?t(c.sheet_quantity):"Não disponível"}</td><td>${t(c.current_quantity)}</td><td>${t(c.covered_quantity)}</td><td>${t(c.uncovered_quantity)}</td></tr>`).join("")||'<tr><td colspan="5">Nenhuma quantidade disponível.</td></tr>'}
                    </tbody></table></div>
                </section>
                <section class="acc-reconciliation-section">
                    <h4>Comparativo financeiro · mesmo conjunto de distribuições</h4>
                    <div class="acc-reconciliation-cards">
                        <div><span>Bruto salvo na folha</span><strong>${i(o.sheet_gross)}</strong></div>
                        <div><span>Bruto atual dos itens da folha</span><strong>${i(o.current_gross)}</strong></div>
                        <div><span>Bruto coberto por comprovantes</span><strong>${i(o.covered_gross)}</strong></div>
                        <div><span>Líquido salvo na folha</span><strong>${i(o.sheet_net)}</strong></div>
                    </div>
                    <p>O bruto atual é quantidade × preço, antes de taxas. A folha pode arredondar por linha consolidada; os líquidos usam regras de taxas próprias.</p>
                </section>
                <details class="acc-reconciliation-section"><summary>Relatório por produto e projeto</summary>
                    <div class="acc-table-wrap"><table class="acc-table"><thead><tr><th>Produto / projeto</th><th>Unidade</th><th>Qtd. documental</th><th>Qtd. atual</th><th>Qtd. coberta</th><th>Bruto documental¹</th><th>Bruto atual¹</th></tr></thead><tbody>
                    ${e.products.map(c=>`<tr><td><strong>${a(c.product)}</strong><div class="acc-muted">Projeto #${a(c.project_id)}</div></td><td>${a(c.unit)}</td><td>${e.sheet_quantities_available?t(c.sheet_quantity):"—"}</td><td>${t(c.current_quantity)}</td><td>${t(c.covered_quantity)}</td><td>${e.sheet_quantities_available?i(c.sheet_gross):"—"}</td><td>${i(c.current_gross)}</td></tr>`).join("")}
                    </tbody></table></div><p>¹ Antes do arredondamento por linha e das taxas.</p>
                </details>
                <details class="acc-reconciliation-section"><summary>Relatório dos comprovantes dos membros · documentos integrais</summary>
                    <p>Inclui itens de outras folhas/períodos. Quantidades reconstruídas dos registros atuais; valores financeiros salvos nos documentos.</p>
                    <div class="acc-table-wrap"><table class="acc-table"><thead><tr><th>Comprovante / membro</th><th>Situação</th><th>Nesta folha</th><th>Fora desta folha</th><th>Quantidades integrais</th><th>Bruto salvo</th><th>Líquido salvo</th></tr></thead><tbody>
                    ${e.members.map(c=>`<tr><td><strong>${a(c.number)}</strong><div>${a(c.member)}</div></td><td>${a(c.status)}</td><td>${a(c.in_billing)}</td><td>${a(c.outside_billing)}</td><td>${c.quantities.map(h=>`${t(h.quantity)} ${a(h.unit)}`).join(" · ")}</td><td>${i(c.gross)}</td><td>${i(c.net)}</td></tr>`).join("")||'<tr><td colspan="7">Nenhum comprovante ativo relacionado.</td></tr>'}
                    </tbody><tfoot><tr><th colspan="4">Soma integral dos comprovantes</th><td>${o.all_members_quantities.map(c=>`${t(c.quantity)} ${a(c.unit)}`).join(" · ")||"—"}</td><td>${i(o.all_members_gross)}</td><td>${i(o.all_members_net)}</td></tr></tfoot></table></div>
                </details>
                <details class="acc-reconciliation-section" open><summary>Critérios e limites desta conferência</summary><ul>${e.limitations.map(c=>`<li>${a(c)}</li>`).join("")}</ul></details>
            </div>`}function Sa(e,s){const o={distributions:"Distribuições na folha",covered:"Nos comprovantes dos membros",uncovered:"Sem comprovante do membro",member_documents:"Comprovantes analisados",sheet_gross:"Bruto salvo na folha",sheet_net:"Líquido salvo na folha",current_gross:"Bruto atual dos itens da folha",covered_gross:"Bruto coberto por comprovantes",all_members_gross:"Bruto salvo dos comprovantes integrais",all_members_net:"Líquido salvo dos comprovantes integrais"},i=[["Conferência não bloqueante",s,e.checked_at],["Resumo","Valor"],...Object.entries(o).map(([l,r])=>[r,e.summary[l]??"Não disponível"]),[],["Unidade","Quantidade documental","Quantidade atual","Quantidade coberta","Quantidade sem comprovante"],...e.units.map(l=>[l.unit,e.sheet_quantities_available?l.sheet_quantity:"Não disponível",l.current_quantity,l.covered_quantity,l.uncovered_quantity]),[],["Projeto","Produto","Unidade","Quantidade documental","Quantidade atual","Quantidade coberta","Bruto documental","Bruto atual"],...e.products.map(l=>[l.project_id,l.product,l.unit,e.sheet_quantities_available?l.sheet_quantity:"",l.current_quantity,l.covered_quantity,e.sheet_quantities_available?l.sheet_gross:"",l.current_gross]),[],["Comprovante","Membro","Situação","Nesta folha","Fora da folha","Quantidades integrais (atuais)","Bruto salvo","Líquido salvo"],...e.members.map(l=>[l.number,l.member,l.status,l.in_billing,l.outside_billing,l.quantities.map(r=>`${r.quantity} ${r.unit}`).join(" / "),l.gross,l.net]),[],["Tipo","Alerta","Como revisar","Distribuições"],...e.alerts.map(l=>[l.level,l.message,l.solution,l.ids.join(", ")]),[],["Limites da análise"],...e.limitations.map(l=>[l])].map(l=>l.map(r=>{let m=String(r??"");return/^-?\d+\.\d+$/.test(m)?m=m.replace(".",","):/^[\s]*[=+\-@]/.test(m)&&(m="'"+m),`"${m.replaceAll('"','""')}"`}).join(";")).join(`\r
`),c=URL.createObjectURL(new Blob(["\uFEFF",i],{type:"text/csv;charset=utf-8"})),h=document.createElement("a");h.href=c,h.download=`conferencia-${String(s).replace(/[^a-zA-Z0-9-]/g,"-")}.csv`,h.click(),setTimeout(()=>URL.revokeObjectURL(c),1e3)}const G=()=>window.crypto?.randomUUID?.()||"xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx".replace(/[xy]/g,e=>{const s=Math.random()*16|0;return(e==="x"?s:s&3|8).toString(16)}),Z=e=>{const s=document.getElementById(e);return s?(window.SgcOverlayManager?.open?window.SgcOverlayManager.open(s):(s.hidden=!1,s.setAttribute("aria-hidden","false")),s):null},ta=e=>{const s=document.getElementById(e);s&&(window.SgcOverlayManager?.close?window.SgcOverlayManager.close(s):(s.hidden=!0,s.setAttribute("aria-hidden","true")))},La=e=>({pix:"PIX",transfer:"Transferência bancária",cash:"Dinheiro",check:"Cheque",card:"Cartão",other:"Outro"})[String(e||"").toLowerCase()]||e||"Não informado";function Ca(e,s){const o=e.financial.status==="draft",t=e.financial.status==="paid",i=e.financial.status==="partially_paid",c=e.workflow.authorization.state,h=e.workflow.authorization.access?.applicable!==!1,l=c==="authorized"||t,r=["correction_requested","invalidated"].includes(c),m=c==="sent",w=Number(e.financial.net||0),L=Number(e.financial.received||0),v=w>0?Math.min(100,Math.round(L/w*100)):0;return`<div class="acc-lifecycle-stepper" role="list" aria-label="Etapas do faturamento">
            ${[{label:"1. Emissão",sub:o?"Em rascunho":"Valores fechados",state:o?"active":"done",icon:o?"ph-note-pencil":"ph-check"},{label:"2. Notas e anexos",sub:s>0?`${s} arquivo(s)`:"Nenhuma nota anexada",state:s>0?"done":o?"":"active",icon:s>0?"ph-check":"ph-paperclip"},{label:"3. Comprador",sub:h?l?"Autorizado":c==="correction_requested"?"Correção pedida":c==="invalidated"?"Reenvio pendente":m?"Aguardando análise":"Pronto p/ enviar":"Não aplicável",state:h?l?"done":r?"warning":m?"active":"":"done",icon:!h||l?"ph-check":r?"ph-warning":"ph-seal-check"},{label:"4. Recebimento",sub:t?"Total recebido":i?`${v}% recebido`:"Aguardando pagamento",state:t?"done":i?"active":"",icon:t?"ph-check":"ph-wallet"}].map(y=>`<div class="acc-life-step ${y.state?`is-${y.state}`:""}" role="listitem">
                        <div class="acc-life-step-head">
                            <span class="acc-life-dot" aria-hidden="true">${d(y.icon)}</span>
                            <strong>${a(y.label)}</strong>
                        </div>
                        <small>${a(y.sub)}</small>
                    </div>`).join("")}
        </div>`}async function P(e="overview"){const s=document.querySelector("[data-dossier]");if(s){s.innerHTML=N(7);try{const o=await R(S.dataset.processDataUrl),t=o.process,i=t.integrity,c=Number(t.financial.net||0),h=Number(t.financial.received||0),l=Number(t.financial.remaining||0),r=c>0?Math.min(100,Math.round(h/c*100)):0,m=t.workflow.authorization.state,w=S.dataset.canSendAuthorization==="1"&&t.workflow.authorization.can_send,L=t.pdf_url||t.workflow.fiscal.billing_sheet_url||"";s.innerHTML=`
                <section class="acc-panel">
                    ${Ca(t,o.documents.length)}

                    <div class="acc-state-strip">
                        <div class="acc-state-item">
                            <span>
                                Processo
                            </span>

                            <strong>
                                ${a(t.state.label)}
                            </strong>
                        </div>

                        <div class="acc-state-item">
                            <span>
                                Autorização
                            </span>

                            <strong>
                                ${a(t.workflow.authorization.label)}
                            </strong>
                        </div>

                        <div class="acc-state-item">
                            <span>
                                Fiscal
                            </span>

                            <strong>
                                ${a(t.workflow.fiscal.label)}
                            </strong>
                        </div>
                    </div>

                    <div
                        class="acc-tabs"
                        role="tablist"
                        aria-label="Seções do faturamento"
                    >
                        <button
                            class="acc-tab is-active"
                            type="button"
                            data-tab="overview"
                            data-tone="info"
                            role="tab"
                            aria-selected="true"
                        >
                            <i
                                class="ph-fill ph-chart-donut"
                                aria-hidden="true"
                            ></i>

                            <span>
                                Visão geral
                            </span>
                        </button>

                        <button
                            class="acc-tab"
                            type="button"
                            data-tab="delivered"
                            data-tone="warning"
                            role="tab"
                            aria-selected="false"
                        >
                            <i
                                class="ph-fill ph-package"
                                aria-hidden="true"
                            ></i>

                            <span>
                                Total entregue
                            </span>
                        </button>

                        <button
                            class="acc-tab"
                            type="button"
                            data-tab="distributions"
                            data-tone="cyan"
                            role="tab"
                            aria-selected="false"
                        >
                            <i
                                class="ph-fill ph-arrows-left-right"
                                aria-hidden="true"
                            ></i>

                            <span>
                                Distribuições
                            </span>
                        </button>

                        <button
                            class="acc-tab"
                            type="button"
                            data-tab="finance"
                            data-tone="success"
                            role="tab"
                            aria-selected="false"
                        >
                            <i
                                class="ph-fill ph-wallet"
                                aria-hidden="true"
                            ></i>

                            <span>
                                Financeiro
                            </span>
                        </button>

                        <button
                            class="acc-tab"
                            type="button"
                            data-tab="documents"
                            data-tone="violet"
                            role="tab"
                            aria-selected="false"
                        >
                            <i
                                class="ph-fill ph-files"
                                aria-hidden="true"
                            ></i>

                            <span>
                                Documentos
                            </span>
                        </button>

                        <button
                            class="acc-tab"
                            type="button"
                            data-tab="reports"
                            data-tone="info"
                            role="tab"
                            aria-selected="false"
                        >
                            ${d("ph-files")}
                            <span>Relatórios</span>
                        </button>
                        <button class="acc-tab" type="button"
                            data-tab="reconciliation"
                            data-tone="warning"
                            role="tab"
                            aria-selected="false"
                        >
                            ${d("ph-scales")}
                            <span>Conferência ${o.reconciliation?`(${a(o.reconciliation.warning_count+o.reconciliation.info_count)})`:""}</span>
                        </button>
                        <button class="acc-tab" type="button"
                            data-tab="timeline"
                            data-tone="neutral"
                            role="tab"
                            aria-selected="false"
                        >
                            <i
                                class="ph-fill ph-clock-counter-clockwise"
                                aria-hidden="true"
                            ></i>

                            <span>
                                Histórico
                            </span>
                        </button>
                    </div>

                    <div
                        class="acc-tab-panel is-active"
                        data-panel="overview"
                    >
                        <div class="acc-detail-grid">
                            <div class="acc-detail">
                                <span>
                                    Projeto
                                </span>

                                <strong>
                                    ${a(t.project?.title||"Não identificado")}
                                </strong>
                            </div>

                            <div class="acc-detail">
                                <span>
                                    Destinatário
                                </span>

                                <strong>
                                    ${a(t.recipient.name)}
                                </strong>
                            </div>

                            <div class="acc-detail">
                                <span>
                                    Período
                                </span>

                                <strong>
                                    ${a(t.period)}
                                </strong>
                            </div>

                            <div class="acc-detail">
                                <span>
                                    Valor bruto
                                </span>

                                <strong>
                                    ${g.format(t.financial.gross||0)}
                                </strong>
                            </div>

                            <div class="acc-detail">
                                <span>
                                    Taxas
                                </span>

                                <strong>
                                    ${g.format(t.financial.fees||0)}
                                </strong>
                            </div>

                            <div class="acc-detail">
                                <span>
                                    Valor líquido
                                </span>

                                <strong>
                                    ${g.format(t.financial.net||0)}
                                </strong>
                            </div>

                            <div class="acc-detail">
                                <span>
                                    Distribuições
                                </span>

                                <strong>
                                    ${a(t.summary.distributions)}
                                </strong>
                            </div>

                            <div class="acc-detail">
                                <span>
                                    Produtores
                                </span>

                                <strong>
                                    ${a(t.summary.producers)}
                                </strong>
                            </div>

                            <div class="acc-detail">
                                <span>
                                    Produtos
                                </span>

                                <strong>
                                    ${a(t.summary.products)}
                                </strong>
                            </div>

                            <div class="acc-detail">
                                <span>
                                    Unidades recebedoras
                                </span>

                                <strong>
                                    ${a(t.summary.recipient_units)}
                                </strong>
                            </div>

                            <div class="acc-detail">
                                <span>
                                    Documentos de origem
                                </span>

                                <strong>
                                    ${a(t.summary.source_receipts)}
                                </strong>
                            </div>
                        </div>
                    </div>

                    <div
                        class="acc-tab-panel"
                        data-panel="delivered"
                    >
                        ${fa(o.consolidated_lines)}
                    </div>

                    <div
                        class="acc-tab-panel"
                        data-panel="distributions"
                    >
                        <div data-distributions-panel>
                            ${aa(o.distributions)}
                        </div>
                    </div>

                    <div
                        class="acc-tab-panel"
                        data-panel="finance"
                    >
                        <div class="acc-progress">
                            <div class="acc-progress-meta">
                                <span>Progresso de recebimento</span>
                                <strong>${r}% recebido</strong>
                            </div>
                            <div class="acc-progress-track">
                                <span class="acc-progress-fill" style="width:${r}%"></span>
                            </div>
                        </div>

                        <div class="acc-detail-grid acc-detail-spacing">
                            <div class="acc-detail">
                                <span>Total líquido</span>
                                <strong>${g.format(c)}</strong>
                            </div>

                            <div class="acc-detail">
                                <span>Total recebido</span>
                                <strong>${g.format(h)}</strong>
                            </div>

                            <div class="acc-detail">
                                <span>Saldo em aberto</span>
                                <strong>${g.format(l)}</strong>
                            </div>

                            <div class="acc-detail">
                                <span>Situação financeira</span>
                                <strong>${a(t.financial.status_label)}</strong>
                            </div>
                        </div>

                        ${t.can_register_payment?`<div class="acc-detail-spacing">
                                    <button type="button" class="acc-button acc-button-primary" data-acc-open-payment>
                                        ${d("ph-wallet")} Confirmar recebimento (${g.format(l)})
                                    </button>
                                </div>`:""}

                        <h3
                            class="acc-section-title acc-detail-spacing"
                        >
                            Recebimentos confirmados
                        </h3>

                        <ul class="acc-simple-list">
                            ${o.payments.length?o.payments.map(n=>`
                                                <li class="acc-simple-item">
                                                    <strong>
                                                        ${g.format(n.amount||0)}
                                                        ·
                                                        ${a(n.date||"—")}
                                                    </strong>

                                                    <span>
                                                        ${a(La(n.method))}
                                                        ${n.account?` · ${a(n.account)}`:""}
                                                        ${n.document?` · Doc.: ${a(n.document)}`:""}
                                                    </span>
                                                </li>
                                            `).join(""):`
                                        <li class="acc-simple-item">
                                            Nenhum recebimento registrado ainda.
                                        </li>
                                    `}
                        </ul>
                    </div>

                    <div
                        class="acc-tab-panel"
                        data-panel="documents"
                    >
                        ${V(t.document_actions)}
                        <div class="acc-documents-workspace">
                            <section
                                class="acc-subsection acc-subsection-fiscal"
                            >
                                <header class="acc-subsection-head">
                                    <div class="acc-subsection-title">
                                        <span
                                            class="acc-subsection-icon acc-subsection-icon-purple"
                                        >
                                            ${d("ph-file-text")}
                                        </span>

                                        <div>
                                            <h3>
                                                Emissão fiscal
                                            </h3>

                                            <p>
                                                Dados preparados para emissão externa da nota.
                                            </p>
                                        </div>
                                    </div>

                                    <div class="acc-subsection-actions">
                                        ${J([`Projeto: ${t.project?.title||"Não identificado"}`,`Destinatário: ${t.recipient.name||""}`,`Período: ${t.period||""}`,`Valor bruto: ${g.format(t.financial.gross||0)}`,`Taxas: ${g.format(t.financial.fees||0)}`,`Valor líquido: ${g.format(t.financial.net||0)}`,`Situação fiscal: ${t.workflow.fiscal.label||""}`,`Documento esperado: ${t.workflow.fiscal.document_type||"Não configurado"}`].join(`
`),"Copiar dados")}

                                        ${t.pdf_url||t.workflow.fiscal.billing_sheet_url?`
                                                    <a
                                                        class="acc-button acc-button-primary"
                                                        data-sgc-pdf
                                                        title="Faturamento ${a(t.number)}"
                                                        href="${a(t.pdf_url||t.workflow.fiscal.billing_sheet_url)}"
                                                    >
                                                        ${d("ph-printer")}

                                                        ${t.financial.status==="draft"?"Imprimir prévia do faturamento":"Imprimir faturamento completo"}
                                                    </a>
                                                `:t.workflow.fiscal.settings_url?`
                                                            <a
                                                                class="acc-button acc-button-primary"
                                                                href="${a(t.workflow.fiscal.settings_url)}"
                                                            >
                                                                ${d("ph-gear")}

                                                                Configurar folha
                                                            </a>
                                                        `:""}
                                    </div>
                                </header>

                                <div class="acc-subsection-body">
                                    <div class="acc-metric-table">
                                        <div class="acc-metric-row">
                                            <span
                                                class="acc-metric-icon acc-tone-purple"
                                            >
                                                ${d("ph-seal-check")}
                                            </span>

                                            <div class="acc-metric-copy">
                                                <span>
                                                    Situação fiscal
                                                </span>

                                                <strong>
                                                    ${a(t.workflow.fiscal.label)}
                                                </strong>
                                            </div>
                                        </div>

                                        <div class="acc-metric-row">
                                            <span
                                                class="acc-metric-icon acc-tone-blue"
                                            >
                                                ${d("ph-file-search")}
                                            </span>

                                            <div class="acc-metric-copy">
                                                <span>
                                                    Documento esperado
                                                </span>

                                                <strong>
                                                    ${a(t.workflow.fiscal.document_type||"Não configurado")}
                                                </strong>
                                            </div>
                                        </div>

                                        <div class="acc-metric-row">
                                            <span
                                                class="acc-metric-icon acc-tone-green"
                                            >
                                                ${d("ph-currency-circle-dollar")}
                                            </span>

                                            <div class="acc-metric-copy">
                                                <span>
                                                    Valor para emissão
                                                </span>

                                                <strong>
                                                    ${t.workflow.fiscal.expected_amount==null?"Não determinado":g.format(t.workflow.fiscal.expected_amount)}
                                                </strong>
                                            </div>
                                        </div>
                                    </div>

                                    ${t.workflow.fiscal.blocks?.length?`
                                                <div class="acc-document-alerts">
                                                    ${t.workflow.fiscal.blocks.map(n=>`
                                                                    <div class="acc-document-alert">
                                                                        <span>
                                                                            ${d("ph-warning-circle")}
                                                                        </span>

                                                                        <div>
                                                                            <strong>
                                                                                Revisar antes de emitir
                                                                            </strong>

                                                                            <p>
                                                                                ${a(n.message)}
                                                                            </p>
                                                                        </div>
                                                                    </div>
                                                                `).join("")}
                                                </div>
                                            `:""}
                                </div>
                            </section>

                            ${t.workflow.authorization.access?.applicable===!1&&!o.authorizations.length?"":`
                                        <section
                                            class="acc-subsection acc-subsection-authorization"
                                        >
                                            <header class="acc-subsection-head">
                                                <div class="acc-subsection-title">
                                                    <span
                                                        class="acc-subsection-icon acc-subsection-icon-blue"
                                                    >
                                                        ${d("ph-seal-check")}
                                                    </span>

                                                    <div>
                                                        <h3>
                                                            Envio para conferência da organização compradora
                                                        </h3>

                                                        <p>
                                                            Envia a relação de entregas, valores e notas fiscais anexadas para conferência e aprovação do cliente no Portal de Compras.
                                                        </p>
                                                    </div>
                                                </div>

                                            </header>

                                            <div class="acc-subsection-body">
                                                ${ya(t.workflow.authorization)}


                                                ${$a(o.authorizations)}
                                            </div>
                                        </section>
                                    `}

                            <section
                                class="acc-subsection acc-subsection-source"
                            >
                                <header class="acc-subsection-head">
                                    <div class="acc-subsection-title">
                                        <span
                                            class="acc-subsection-icon acc-subsection-icon-violet"
                                        >
                                            ${d("ph-receipt")}
                                        </span>

                                        <div>
                                            <h3>
                                                Documentos de origem
                                            </h3>

                                            <p>
                                                Comprovantes dos produtores
                                                vinculados às distribuições.
                                            </p>
                                        </div>
                                    </div>

                                    <span class="acc-section-counter">
                                        ${a(t.summary.source_receipts||0)}
                                    </span>
                                </header>

                                <div
                                    class="acc-subsection-body acc-subsection-body-flush"
                                >
                                    ${ea(o.producer_receipts)}
                                </div>
                            </section>
                        </div>
                    </div>

                    <div
                        class="acc-tab-panel"
                        data-panel="reports"
                    >
                        ${wa(o.report_exports)}
                    </div>
                    <div class="acc-tab-panel"
                        data-panel="reconciliation"
                    >
                        ${xa(o.reconciliation,t.edit_url)}
                    </div>
                    <div class="acc-tab-panel"
                        data-panel="timeline"
                    >
                        <ul class="acc-simple-list">
                            ${o.timeline.length?o.timeline.map(n=>`
                                                <li class="acc-simple-item">
                                                    <strong>
                                                        ${a(n.description)}
                                                    </strong>

                                                    <span>
                                                        ${a(n.date)}
                                                        ·
                                                        ${a(n.actor)}
                                                    </span>
                                                </li>
                                            `).join(""):`
                                        <li class="acc-simple-item">
                                            Nenhum evento registrado.
                                        </li>
                                    `}
                        </ul>
                    </div>
                </section>

                <aside class="acc-side-stack">
                    <section class="acc-panel acc-side-panel">
                        <div class="acc-panel-head acc-panel-head-workspace">
                            <div class="acc-panel-title-workspace">
                                <span
                                    class="acc-panel-icon acc-panel-icon-green"
                                >
                                    ${d("ph-arrow-circle-right")}
                                </span>

                                <div>
                                    <h2>
                                        Próxima ação
                                    </h2>

                                    <p>
                                        ${a(t.state.next_action)}
                                    </p>
                                </div>
                            </div>

                            ${C(t.state.label,t.state.tone)}
                        </div>

                        <div
                            class="acc-action-box"
                            data-authorization-action
                        >
                            ${t.edit_url?`
                                        <a
                                            class="acc-button acc-button-primary"
                                            href="${a(t.edit_url)}"
                                        >
                                            ${d("ph-pencil-line")}
                                            Continuar e fechar faturamento
                                        </a>

                                        <span class="acc-muted">
                                            Revise as entregas e valores antes de liberar para o comprador.
                                        </span>
                                    `:""}

                            ${t.can_register_payment?`
                                        <button
                                            class="acc-button acc-button-primary"
                                            type="button"
                                            data-acc-open-payment
                                        >
                                            ${d("ph-wallet")}
                                            Confirmar recebimento (${g.format(l)})
                                        </button>
                                    `:""}

                            ${w?`
                                        <button
                                            class="acc-button acc-button-primary"
                                            type="button"
                                            data-acc-open-send-buyer
                                        >
                                            ${d("ph-paper-plane-tilt")}
                                            ${m==="legacy_unsubmitted"?"Enviar para conferência do comprador":"Enviar nova versão ao comprador"}
                                        </button>
                                    `:""}

                            ${t.reopen_url&&i.snapshot_changed?`
                                    <button
                                        class="acc-button"
                                        type="button"
                                        data-reopen-billing
                                        data-url="${a(t.reopen_url)}"
                                    >
                                        ${d("ph-arrows-clockwise")}
                                        Reabrir e gerar nova versão
                                    </button>
                                `:""}

                            <div class="acc-action-group">
                                ${L?`
                                        <a
                                            class="acc-button"
                                            data-sgc-pdf
                                            data-acc-pdf-link
                                            title="Faturamento ${a(t.number)}"
                                            href="${a(L)}"
                                        >
                                            ${d("ph-printer")}
                                            ${t.financial.status==="draft"?"Prévia do PDF":"Imprimir PDF completo"}
                                        </a>
                                        <label class="acc-toggle-inline">
                                            <input type="checkbox" data-pdf-quantity-totals checked>
                                            <span>Somar quantidades no PDF</span>
                                        </label>
                                    `:""}

                                ${t.member_receipts_url?`
                                        <a class="acc-button" href="${a(t.member_receipts_url)}">
                                            ${d("ph-users-three")}
                                            Comprovantes dos membros
                                        </a>
                                    `:""}

                                ${o.can_manage_documents&&o.document_upload_url?`
                                        <button type="button" class="acc-button" data-acc-focus-doc-upload>
                                            ${d("ph-paperclip")}
                                            Anexar nota fiscal
                                        </button>
                                    `:""}
                            </div>
                        </div>
                    </section>

                    <section class="acc-panel acc-side-panel">
                        <div class="acc-panel-head acc-panel-head-workspace">
                            <div class="acc-panel-title-workspace">
                                <span
                                    class="acc-panel-icon acc-panel-icon-amber"
                                >
                                    ${d("ph-checks")}
                                </span>

                                <div>
                                    <h2>
                                        Conferência dos dados
                                    </h2>

                                    <p>
                                        ${i.critical_count?`${a(i.critical_count)} erro(s) de integridade`:i.preparation_count?`${a(i.preparation_count)} item(ns) a completar`:"Dados prontos para avançar"}
                                    </p>
                                </div>
                            </div>

                            ${C(i.critical_count?"Corrigir erro":i.preparation_count?"Em preparação":"Pronto",i.critical_count?"danger":i.preparation_count?"warning":"success")}
                        </div>

                        <div class="acc-side-panel-body">
                            ${i.snapshot_changed?`
                                    <div class="acc-alert is-error acc-snapshot-warning">
                                        <strong>Comprovante desatualizado</strong>
                                        <span>
                                            ${a(i.snapshot_changes?.added_ids?.length||0)} adicionada(s) e
                                            ${a(i.snapshot_changes?.removed_ids?.length||0)} removida(s).
                                            É necessário revisar o faturamento e gerar uma nova versão.
                                        </span>
                                    </div>
                                `:""}
                            <ul class="acc-integrity-list">
                                ${i.issues.length?i.issues.map(n=>`
                                                    <li class="acc-integrity-item">
                                                        ${C(n.severity==="critical"?"Erro":"Preparação",n.severity==="critical"?"danger":"warning")}

                                                        ${a(n.message)}
                                                    </li>
                                                `).join(""):`
                                            <li class="acc-simple-item">
                                                Nenhuma pendência encontrada.
                                            </li>
                                        `}
                            </ul>
                            ${i.repair_url?`
                                        <button class="acc-button" type="button" data-repair-integrity data-url="${a(i.repair_url)}">
                                            ${d("ph-wrench")}
                                            Corrigir vínculos automaticamente
                                        </button>
                                        <div class="acc-action-feedback" data-integrity-feedback aria-live="polite"></div>
                                    `:""}
                        </div>
                    </section>

                    <section class="acc-panel acc-side-panel">
                        <div class="acc-panel-head acc-panel-head-workspace">
                            <div class="acc-panel-title-workspace">
                                <span
                                    class="acc-panel-icon acc-panel-icon-purple"
                                >
                                    ${d("ph-files")}
                                </span>

                                <div>
                                    <h2>
                                        Notas fiscais e documentos
                                    </h2>

                                    <p>
                                        ${a(o.documents.length)}
                                        arquivo(s) anexado(s)
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="acc-side-panel-body acc-documents">
                            <ul class="acc-simple-list acc-document-list">
                                ${o.documents.length?o.documents.map(n=>`
                                                    <li
                                                        class="acc-simple-item acc-document-row acc-document"
                                                    >
                                                        <div class="acc-document-info">
                                                            <span
                                                                class="acc-document-row-icon"
                                                            >
                                                                ${d("ph-file")}
                                                            </span>

                                                            <div class="acc-document-details">
                                                                <div class="acc-document-title">
                                                                    <strong>
                                                                        ${a(n.name)}
                                                                    </strong>
                                                                    <span class="acc-doc-origin ${n.origin==="buyer"?"is-buyer":"is-accounting"}">
                                                                        ${a(n.origin_label||"Contabilidade")}
                                                                    </span>
                                                                </div>

                                                                <span>
                                                                    ${a(n.category)}
                                                                    ·
                                                                    ${a(n.size||"")}
                                                                    ·
                                                                    ${a(n.date)}
                                                                </span>
                                                                ${n.notes?`<small class="acc-document-notes">${a(n.notes)}</small>`:""}
                                                            </div>
                                                        </div>
                                                        <div class="acc-document-buttons">
                                                            ${n.is_pdf&&n.preview_url?`<a class="acc-button acc-button-compact" data-sgc-pdf title="${a(n.name)}" href="${a(n.preview_url)}">${d("ph-eye")} Visualizar</a>`:n.can_preview&&n.preview_url?`<button type="button" class="acc-button acc-button-compact" data-acc-preview-doc="${a(n.preview_url)}" data-acc-preview-download="${a(n.download_url||n.preview_url)}" data-acc-preview-title="${a(n.name)}" data-acc-preview-kind="${n.is_xml?"xml":"image"}">${d("ph-eye")} Visualizar</button>`:""}
                                                            ${n.download_url?`<a class="acc-button acc-button-compact" href="${a(n.download_url)}">${d("ph-download-simple")} Baixar</a>`:""}
                                                            ${o.can_manage_documents&&n.delete_url?`<button type="button" class="acc-button acc-button-compact" data-delete-accounting-doc="${a(n.delete_url)}">${d("ph-trash")} Remover</button>`:""}
                                                        </div>
                                                    </li>
                                                `).join(""):`
                                            <li class="acc-simple-item">
                                                Nenhuma nota fiscal ou documento anexado.
                                            </li>
                                        `}
                            </ul>
                            ${o.can_manage_documents&&o.document_upload_url?`
                                        <form data-accounting-doc-form action="${a(o.document_upload_url)}" class="acc-upload">
                                            <strong class="acc-upload-title">${d("ph-cloud-arrow-up")} Anexar nota fiscal / documento</strong>
                                            ${["sent","authorized"].includes(m)?'<p class="acc-help">O novo anexo invalida a versão atual. Envie a folha novamente para autorização.</p>':""}
                                            <label class="acc-field"><span>Tipo</span>
                                                <select class="acc-select" name="category" required>
                                                    <option value="nota_fiscal">Nota Fiscal</option>
                                                    <option value="comprovante">Comprovante</option>
                                                    <option value="relatorio">Relatório</option>
                                                    <option value="contrato">Contrato</option>
                                                    <option value="outro">Outro</option>
                                                </select>
                                            </label>
                                            <label class="acc-field"><span>Identificação (opcional)</span>
                                                <input class="acc-input" type="text" name="name" maxlength="160" placeholder="Ex.: NF-e 001234">
                                            </label>
                                            <label class="acc-field"><span>Arquivo (PDF, XML ou imagem · até 10 MB)</span>
                                                <input class="acc-input" type="file" name="file" accept=".pdf,.xml,.jpg,.jpeg,.png,.webp" required>
                                            </label>
                                            <label class="acc-field"><span>Observação (opcional)</span>
                                                <textarea class="acc-textarea" name="notes" maxlength="500" rows="2" placeholder="Detalhes para a organização compradora..."></textarea>
                                            </label>
                                            ${t.recipient?.type==="organization"&&t.financial?.status!=="draft"?'<label class="acc-check"><input type="checkbox" name="notify_buyer" value="1" checked> Notificar organização compradora</label>':""}
                                            <button type="submit" class="acc-button acc-button-primary">${d("ph-paper-plane-tilt")} Anexar e disponibilizar</button>
                                            <div class="acc-action-feedback" data-accounting-doc-feedback aria-live="polite"></div>
                                        </form>
                                    `:""}
                        </div>
                    </section>

                    ${Array.isArray(o.buyer_conferences)&&o.buyer_conferences.length?`
                                <section class="acc-panel acc-side-panel">
                                    <div class="acc-panel-head acc-panel-head-workspace">
                                        <div class="acc-panel-title-workspace">
                                            <span class="acc-panel-icon acc-panel-icon-blue">
                                                ${d("ph-clipboard-text")}
                                            </span>
                                            <div>
                                                <h2>Conferências e relatos do comprador</h2>
                                                <p>${a(o.buyer_conferences.length)} registro(s)</p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="acc-side-panel-body acc-reviews">
                                        <ul class="acc-simple-list">
                                            ${o.buyer_conferences.map(n=>`
                                                <li class="acc-simple-item acc-review">
                                                    <div class="acc-review-header">
                                                        <strong>${a(n.kind_label)} · ${a(n.customer_name)}</strong>
                                                        ${C(n.status_label,n.status_tone)}
                                                    </div>
                                                    <span>Por ${a(n.submitted_by_name)} · ${a(n.created_at||"")}${n.delivery_date?` · Entrega: ${a(n.delivery_date)}`:""}</span>
                                                    ${Array.isArray(n.items)&&n.items.length?`<div class="acc-conference-items">
                                                                <table>
                                                                    <thead><tr><th>Produto</th><th>Previsto</th><th>Recebido</th><th>Dif.</th></tr></thead>
                                                                    <tbody>
                                                                        ${n.items.map(p=>{const u=Number(p.difference||0),f=u>0?"is-pos":u<0?"is-neg":"";return`<tr>
                                                                                <td>${a(p.product_name||"Produto")}</td>
                                                                                <td>${a(p.expected_quantity??0)} ${a(p.unit||"")}</td>
                                                                                <td><strong>${a(p.received_quantity??0)} ${a(p.unit||"")}</strong></td>
                                                                                <td class="${f}">${u>0?"+":""}${a(u)}</td>
                                                                            </tr>`}).join("")}
                                                                    </tbody>
                                                                </table>
                                                            </div>`:""}
                                                    ${n.notes?`<small class="acc-review-note"><strong>Obs.:</strong> ${a(n.notes)}</small>`:""}
                                                    ${n.review_notes?`<small class="acc-muted"><strong>Retorno:</strong> ${a(n.review_notes)}</small>`:""}
                                                    ${n.can_review&&n.review_post_url?`<form class="acc-conference-review-form" data-acc-conference-review="${a(n.review_post_url)}">
                                                                <textarea class="acc-textarea" name="review_notes" rows="2" maxlength="1500" placeholder="Escreva um retorno para a organização compradora (opcional)..."></textarea>
                                                                <div class="acc-document-buttons">
                                                                    <button type="button" class="acc-button acc-button-primary acc-button-compact" data-decision="approved">${d("ph-check")} Aprovar</button>
                                                                    <button type="button" class="acc-button acc-button-compact" data-decision="acknowledged">${d("ph-eye")} Dar ciência</button>
                                                                    <button type="button" class="acc-button acc-button-compact" data-decision="rejected">${d("ph-x")} Recusar</button>
                                                                </div>
                                                                <div class="acc-action-feedback" data-conf-feedback aria-live="polite"></div>
                                                            </form>`:n.review_url?`<a class="acc-button acc-button-compact" href="${a(n.review_url)}">${d("ph-arrow-right")} Ver fila de conferências</a>`:""}
                                                </li>
                                            `).join("")}
                                        </ul>
                                    </div>
                                </section>
                            `:""}
                </aside>
            `,s.querySelectorAll("[data-tab]").forEach(n=>n.addEventListener("click",()=>{s.querySelectorAll("[data-tab]").forEach(p=>{const u=p===n;p.classList.toggle("is-active",u),p.setAttribute("aria-selected",u?"true":"false"),u?p.setAttribute("aria-current","page"):p.removeAttribute("aria-current")}),s.querySelectorAll("[data-panel]").forEach(p=>p.classList.toggle("is-active",p.dataset.panel===n.dataset.tab)),window.innerWidth<760&&n.scrollIntoView({behavior:"smooth",inline:"center",block:"nearest"})})),e!=="overview"&&s.querySelector(`[data-tab="${e}"]`)?.click();const v=s.querySelector("[data-report-exports]");v?.addEventListener("change",()=>ka(v)),["click","auxclick","contextmenu"].forEach(n=>v?.addEventListener(n,qa,!0)),s.querySelector("[data-export-reconciliation]")?.addEventListener("click",()=>Sa(o.reconciliation,t.number)),s.querySelector("[data-recheck-documents]")?.addEventListener("click",()=>P("reconciliation"));const k=s.querySelector("[data-accounting-doc-form]");k?.addEventListener("submit",async n=>{n.preventDefault();const p=k.querySelector('button[type="submit"]'),u=k.querySelector("[data-accounting-doc-feedback]"),f=document.querySelector('meta[name="csrf-token"]')?.content||"";p.disabled=!0,u&&(u.classList.remove("is-error"),u.textContent="Enviando documento...");try{const E=await fetch(k.action,{method:"POST",headers:{Accept:"application/json","X-Requested-With":"XMLHttpRequest","X-CSRF-TOKEN":f},credentials:"same-origin",cache:"no-store",body:new FormData(k)}),D=await E.json().catch(()=>({}));if(!E.ok)throw new Error(D.message||"Não foi possível anexar o documento.");u&&(u.textContent=D.message||"Documento anexado."),await P()}catch(E){u&&(u.textContent=E.message,u.classList.add("is-error")),p.disabled=!1}}),s.querySelectorAll("[data-delete-accounting-doc]").forEach(n=>{n.addEventListener("click",async()=>{if(!window.confirm("Remover este documento do faturamento?"))return;const p=document.querySelector('meta[name="csrf-token"]')?.content||"";n.disabled=!0;try{const u=await fetch(n.dataset.deleteAccountingDoc,{method:"DELETE",headers:{Accept:"application/json","X-Requested-With":"XMLHttpRequest","X-CSRF-TOKEN":p},credentials:"same-origin",cache:"no-store"}),f=await u.json().catch(()=>({}));if(!u.ok)throw new Error(f.message||"Não foi possível remover o documento.");await P()}catch(u){window.alert(u.message),n.disabled=!1}})});const y=s.querySelector("[data-access-form]");y?.addEventListener("submit",async n=>{n.preventDefault();const p=y.querySelector('button[type="submit"]'),u=y.querySelector("[data-access-feedback]");p.disabled=!0,u.textContent="Salvando...";try{const f=await B(S.dataset.authorizationAccessUrl,Object.fromEntries(new FormData(y).entries()));u.textContent=f.message,await P()}catch(f){u.textContent=f.message,u.classList.add("is-error"),p.disabled=!1}});const q=s.querySelector("[data-pdf-quantity-totals]"),j=()=>{q&&s.querySelectorAll("[data-acc-pdf-link]").forEach(n=>{try{const p=new URL(n.href,window.location.href);p.searchParams.set("quantity_totals",q.checked?"1":"0"),n.href=p.href}catch{}})};q?.addEventListener("change",j),j(),s.querySelector("[data-acc-focus-doc-upload]")?.addEventListener("click",()=>{const n=s.querySelector("[data-accounting-doc-form]");n&&(n.scrollIntoView({behavior:"smooth",block:"center"}),n.querySelector('select[name="category"], input[type="file"]')?.focus({preventScroll:!0}))}),s.querySelectorAll("[data-acc-preview-doc]").forEach(n=>{n.addEventListener("click",async()=>{const p=Z("acc-attachment-preview-modal");if(!p)return;const u=p.querySelector("[data-acc-preview-body]"),f=p.querySelector("[data-acc-preview-download]"),E=p.querySelector(".campo-modal-title");if(E&&(E.textContent=n.dataset.accPreviewTitle||"Visualizar anexo"),f&&(f.href=n.dataset.accPreviewDownload||n.dataset.accPreviewDoc),!u)return;const D=n.dataset.accPreviewDoc;if(n.dataset.accPreviewKind==="xml"){u.innerHTML='<p class="acc-muted">Carregando conteúdo XML...</p>';try{const W=await fetch(D,{credentials:"same-origin",cache:"no-store"});if(!W.ok)throw new Error("Não foi possível carregar o XML.");const Pa=await W.text();u.innerHTML=`<pre class="acc-preview-xml">${a(Pa)}</pre>`}catch(W){u.innerHTML=`<p class="acc-error">${a(W.message)}</p>`}}else u.innerHTML=`<img src="${a(D)}" alt="${a(n.dataset.accPreviewTitle||"Anexo")}" class="acc-preview-img">`})});const b=document.getElementById("acc-payment-modal"),$=b?.querySelector("[data-acc-payment-form]"),_=b?.querySelector("[data-payment-feedback]"),A=b?.querySelector("[data-acc-pay-summary]"),x=b?.querySelector("[data-acc-bank-accounts]");let Y="";if(s.querySelectorAll("[data-acc-open-payment]").forEach(n=>{n.addEventListener("click",()=>{if(!$)return;Y=G(),_&&(_.textContent="",_.classList.remove("is-error")),A&&(A.innerHTML=`
                            <div><span>Líquido</span><strong>${g.format(c)}</strong></div>
                            <div><span>Recebido</span><strong>${g.format(h)}</strong></div>
                            <div><span>Em aberto</span><strong>${g.format(l)}</strong></div>
                        `);const p=$.querySelector('input[name="amount"]');if(p&&(p.value=l.toFixed(2),p.max=l.toFixed(2)),x){const u=Array.isArray(o.bank_accounts)?o.bank_accounts:[];x.innerHTML='<option value="">Não especificada</option>'+u.map(f=>`<option value="${a(f.id)}">${a(f.name)}</option>`).join(""),t.default_bank_account_id&&(x.value=String(t.default_bank_account_id))}Z("acc-payment-modal")})}),b&&!b.dataset.bound&&(b.dataset.bound="1",b.querySelectorAll("[data-acc-pay-fill]").forEach(n=>{n.addEventListener("click",()=>{const p=$?.querySelector('input[name="amount"]');if(!p)return;const u=Number(p.dataset.remaining||p.max||0);p.value=(n.dataset.accPayFill==="half"?u/2:u).toFixed(2)})}),$?.addEventListener("submit",async n=>{n.preventDefault();const p=b.querySelector("[data-acc-payment-submit]"),u=$.dataset.paymentUrl;if(u){p&&(p.disabled=!0),_&&(_.classList.remove("is-error"),_.textContent="Confirmando recebimento...");try{const f=Object.fromEntries(new FormData($).entries());f.bank_account_id||delete f.bank_account_id,f.operation_key=Y||G();const E=await B(u,f);if(ta("acc-payment-modal"),$.reset(),await P("finance"),E.message){const D=s.querySelector("[data-payment-feedback]");D&&(D.textContent=E.message)}}catch(f){_&&(_.textContent=f.message,_.classList.add("is-error"))}finally{p&&(p.disabled=!1)}}})),$){$.dataset.paymentUrl=t.payment_url||"";const n=$.querySelector('input[name="amount"]');n&&(n.dataset.remaining=String(l.toFixed(2)))}const z=document.getElementById("acc-send-buyer-modal"),na=z?.querySelector("[data-acc-send-buyer-body]"),M=z?.querySelector("[data-acc-send-buyer-feedback]"),F=z?.querySelector("[data-acc-confirm-send-buyer]");s.querySelectorAll("[data-acc-open-send-buyer]").forEach(n=>{n.addEventListener("click",()=>{if(!na||!F)return;const u=(t.workflow.authorization.access||{}).recipients||[];F.disabled=!u.length,M&&(M.textContent="",M.classList.remove("is-error")),na.innerHTML=`
                        <div class="acc-pay-summary">
                            <div><span>Comprador</span><strong>${a(t.recipient.name)}</strong></div>
                            <div><span>Valor líquido</span><strong>${g.format(c)}</strong></div>
                            <div><span>Entregas / Anexos</span><strong>${a(t.summary.distributions)} dist. · ${a(o.documents.length)} doc.</strong></div>
                        </div>
                        ${o.documents.length===0?'<div class="acc-alert" role="status"><span>Nenhum documento anexado. Se você anexar um arquivo depois do envio, o comprador precisará autorizar a nova versão.</span></div>':""}
                        <div>
                            <strong class="acc-recipient-title">Representantes autorizados</strong>
                            ${u.length?`<ul class="acc-simple-list acc-recipient-list">${u.map(f=>`<li class="acc-simple-item"><strong>${a(f.email||f)}</strong></li>`).join("")}</ul>`:'<p class="acc-muted acc-recipient-empty">Cadastre um representante em <strong>Quem responde pela organização</strong> antes de enviar.</p>'}
                        </div>
                    `,Z("acc-send-buyer-modal")})}),F&&!F.dataset.bound&&(F.dataset.bound="1",F.addEventListener("click",async()=>{if(!F.disabled){F.disabled=!0,M&&(M.classList.remove("is-error"),M.textContent="Enviando para o Portal de Compras...");try{await B(S.dataset.authorizationSendUrl,{operation_key:G()}),ta("acc-send-buyer-modal"),await P("documents")}catch(n){M&&(M.textContent=n.message,M.classList.add("is-error"))}finally{F.disabled=!1}}})),s.querySelectorAll("[data-acc-conference-review]").forEach(n=>{n.querySelectorAll("[data-decision]").forEach(p=>{p.addEventListener("click",async()=>{const u=n.querySelector("[data-conf-feedback]"),f=n.querySelector('textarea[name="review_notes"]')?.value||"";n.querySelectorAll("button").forEach(E=>E.disabled=!0),u&&(u.classList.remove("is-error"),u.textContent="Registrando retorno...");try{await B(n.dataset.accConferenceReview,{decision:p.dataset.decision,review_notes:f}),await P(e)}catch(E){u&&(u.textContent=E.message,u.classList.add("is-error")),n.querySelectorAll("button").forEach(D=>D.disabled=!1)}})})});const I=s.querySelector("[data-repair-integrity]"),X=s.querySelector("[data-reopen-billing]");X?.addEventListener("click",async()=>{if(window.confirm("Reabrir este faturamento com as distribuições atualmente vinculadas? A versão anterior continuará preservada no histórico.")){X.disabled=!0;try{const n=await B(X.dataset.url,{});if(n.redirect_url){window.location.assign(n.redirect_url);return}await P()}catch(n){window.alert(n.message),X.disabled=!1}}}),I?.addEventListener("click",async()=>{const n=s.querySelector("[data-integrity-feedback]");I.disabled=!0,n.textContent="Verificando e corrigindo vínculos...";try{const p=await B(I.dataset.url,{});n.textContent=p.message,await P()}catch(p){n.textContent=p.message,n.classList.add("is-error"),I.disabled=!1}});const ca=()=>s.querySelectorAll("[data-dist-page]").forEach(n=>n.addEventListener("click",async()=>{const p=s.querySelector("[data-distributions-panel]");if(p){p.innerHTML=N(3);try{const u=await R(U(S.dataset.processDataUrl,{distributions_page:n.dataset.distPage}));p.innerHTML=aa(u.distributions),ca()}catch(u){H(p,u)}}}));ca();const ia=()=>s.querySelectorAll("[data-producer-page]").forEach(n=>n.addEventListener("click",async()=>{const u=s.querySelector('[data-panel="documents"]')?.querySelector(".acc-subsection-source .acc-subsection-body");if(u){u.innerHTML=N(3);try{const f=await R(U(S.dataset.processDataUrl,{producer_receipts_page:n.dataset.producerPage}));u.innerHTML=ea(f.producer_receipts),ia(),ra()}catch(f){H(u,f)}}})),ra=()=>s.querySelectorAll("[data-related-detail]").forEach(n=>n.addEventListener("click",()=>_a(n.dataset.relatedDetail,n.dataset.relatedTitle)));ia(),ra()}catch(o){H(s,o)}}}function sa(e){const s=e.receipt,o=e.distributions||[],t=new Map((e.processes||[]).map(r=>[Number(r.id),r])),i=Number(S.dataset.receiptId||0),c=new Map;o.forEach(r=>c.set(r.unit||"un",(c.get(r.unit||"un")||0)+Math.round(Number(r.quantity||0)*1e4)));const h=r=>o.reduce((m,w)=>m+Math.round(Number(w[r]||0)*1e4),0)/1e4,l=[...c].map(([r,m])=>`${T.format(m/1e4)} ${a(r)}`).join(" · ")||"—";return`
            <section class="acc-source-detail" data-source-detail>
                ${V(s.document_actions)}
                <div class="acc-detail-grid acc-receipt-summary">
                    <div class="acc-detail"><span>Produtor</span><strong>${a(s.member)}</strong></div>
                    <div class="acc-detail"><span>Comprovante</span><strong>${a(s.number)}</strong><small>${a(s.status_label)}</small></div>
                    <div class="acc-detail"><span>Emissão / projeto</span><strong>${a(s.issued_at||"—")}</strong><small>${a(s.project)}</small></div>
                </div>
                <div class="acc-source-totals">
                    <div><span>Distribuições</span><strong>${o.length}</strong></div>
                    <div><span>Quantidade entregue</span><strong>${l}</strong></div>
                    <div><span>Bruto das distribuições</span><strong>${g.format(h("gross"))}</strong></div>
                    <div><span>Taxas das distribuições</span><strong>${g.format(h("fees"))}</strong></div>
                    <div><span>Líquido das distribuições</span><strong>${g.format(h("net"))}</strong></div>
                    <div><span>Valor do comprovante</span><strong>${g.format(s.total_net||0)}</strong></div>
                </div>
                <div class="acc-source-tools">
                    <label class="acc-field"><span>Buscar distribuição</span><input class="acc-input" type="search" data-source-search placeholder="Produto, cliente, data, ID ou observação"></label>
                    <label class="acc-field"><span>Faturamento</span><select class="acc-select" data-source-coverage>
                        <option value="all">Todas as distribuições</option>
                        ${i?'<option value="current">Neste faturamento</option>':""}
                        <option value="draft">Em faturamento rascunho</option>
                        <option value="without">Sem faturamento identificado</option>
                    </select></label>
                </div>
                <div class="acc-source-list">
                    ${o.length?o.map(r=>{const m=r.billing_references||(t.has(Number(r.billing_receipt_id))?[{...t.get(Number(r.billing_receipt_id)),source:"linked"}]:[]),w=m.some(v=>Number(v.id)===i&&v.source!=="snapshot"),L=[r.id,r.product,r.customer,r.date,r.notes,...m.map(v=>v.number)].join(" ").toLocaleLowerCase("pt-BR");return`<article class="acc-source-distribution" data-source-distribution
                            data-search="${a(L)}" data-current="${w?"1":"0"}"
                            data-draft="${m.some(v=>v.source==="draft")?"1":"0"}"
                            data-without="${!m.length&&!r.billing_restricted&&!r.billing_receipt_id?"1":"0"}"
                            data-gross="${Number(r.gross||0)}">
                            <header><div><small>Distribuição #${a(r.id)} · ${a(r.date||"Sem data")}</small><h4>${a(r.product)}</h4><p>${a(r.customer)}</p></div>
                                <div class="acc-source-badges">${C(r.status||"Não informada","neutral")}
                                ${w?C("Neste faturamento","info"):""}
                                ${r.paid?C("Paga ao membro","success"):""}</div></header>
                            <div class="acc-source-values">
                                <div><span>Quantidade</span><strong>${T.format(r.quantity||0)} ${a(r.unit)}</strong></div>
                                <div><span>Preço unitário</span><strong>${g.format(r.unit_price||0)}</strong></div>
                                <div><span>Valor bruto</span><strong>${g.format(r.gross||0)}</strong></div>
                                <div><span>Taxas</span><strong>${g.format(r.fees||0)}</strong></div>
                                <div class="is-net"><span>Valor líquido</span><strong>${g.format(r.net||0)}</strong></div>
                            </div>
                            <div class="acc-source-links">
                                <div><span>Comprovante do membro</span><strong>${a(s.number)}</strong><small>${a(s.status_label)}</small></div>
                                <div><span>Faturamento do cliente</span>
                                    ${m.map(v=>`<div class="acc-source-billing" data-source="${a(v.source)}">
                                        <a class="acc-link" href="${a(v.url)}">Folha ${a(v.number)}</a>
                                        <small>${v.source==="snapshot"?"Referência histórica · sem vínculo atual":v.source==="draft"?"Rascunho · seleção salva":a(v.status)}</small>
                                    </div>`).join("")||"<strong>"+(r.billing_restricted||r.billing_receipt_id?"Faturamento com acesso restrito":"Sem faturamento identificado")+"</strong>"}
                                </div>
                            </div>
                            ${r.parent?`<div class="acc-source-parent">Entrega de origem #${a(r.parent.id)} · ${a(r.parent.date||"Sem data")} · Quantidade recebida: ${T.format(r.parent.quantity||0)} ${a(r.unit)}</div>`:""}
                            ${r.notes?`<details class="acc-source-notes"><summary>Observações da entrega</summary><p>${a(r.notes)}</p></details>`:""}
                        </article>`}).join(""):'<div class="acc-empty">Este comprovante não possui distribuições vinculadas.</div>'}
                </div>
                <p class="acc-muted" data-source-visible-summary>${o.length} distribuição(ões) · Bruto ${g.format(h("gross"))}</p>
            </section>
        `}function oa(e){const s=e.closest("[data-source-detail]");if(!s)return;const o=s.querySelector("[data-source-search]").value.trim().toLocaleLowerCase("pt-BR"),t=s.querySelector("[data-source-coverage]").value,i=[...s.querySelectorAll("[data-source-distribution]")],c=i.filter(l=>(l.hidden=!l.dataset.search.includes(o)||t!=="all"&&l.dataset[t]!=="1",!l.hidden)),h=c.reduce((l,r)=>l+Math.round(Number(r.dataset.gross||0)*1e4),0)/1e4;s.querySelector("[data-source-visible-summary]").textContent=`${c.length} de ${i.length} distribuição(ões) · Bruto ${g.format(h)}`}document.addEventListener("input",e=>{e.target.matches("[data-source-search]")&&oa(e.target)}),document.addEventListener("change",e=>{e.target.matches("[data-source-coverage]")&&oa(e.target)});function Ea(e){return`
            <article class="acc-receipt-card">
                <div class="acc-receipt-card-main">
                    <div>
                        <button
                            class="acc-link acc-link-button"
                            type="button"
                            data-source-receipt="${a(e.id)}"
                            data-detail-url="${a(e.detail_url)}"
                        >
                            ${a(e.number)}
                        </button>

                        <div class="acc-muted">
                            ${a(e.member)}
                            ·
                            ${a(e.project)}
                        </div>
                    </div>

                    ${C(e.status_label,e.status==="paid"?"success":e.status==="obsolete"?"danger":"warning")}
                </div>

                <div class="acc-receipt-meta">
                    <span>
                        Emissão

                        <strong>
                            ${a(e.issued_at||"—")}
                        </strong>
                    </span>

                    <span>
                        Distribuições

                        <strong>
                            ${a(e.distribution_count)}
                        </strong>
                    </span>

                    <span>
                        Valor do comprovante

                        <strong>
                            ${g.format(e.total_net||0)}
                        </strong>
                    </span>

                    <span>
                        Referência QR

                        <strong>
                            ${a(e.reference_code||"Não gerada")}
                        </strong>
                    </span>
                </div>

                <div class="acc-receipt-actions">
                    ${V(e.document_actions)}
                    <button
                        class="acc-button"
                        type="button"
                        data-source-receipt="${a(e.id)}"
                        data-detail-url="${a(e.detail_url)}"
                    >
                        ${d("ph-tree-structure")}

                        Ver entregas
                    </button>

                    ${e.reprint_url?`
                                <a
                                    class="acc-button"
                                    href="${a(e.reprint_url)}"
                                    target="_blank"
                                    rel="noopener"
                                >
                                    ${d("ph-file-text")}

                                    Abrir comprovante
                                </a>
                            `:""}
                </div>
            </article>
        `}async function ja(){const e=document.querySelector("[data-source-receipt-filters]");if(!e)return;const s=document.querySelector("[data-source-receipt-results]"),o=document.querySelector("[data-source-receipt-pagination]"),t=e.elements.project,i=document.querySelector("[data-qr-dialog]"),c=document.querySelector("[data-receipt-dialog]"),h=document.querySelector("[data-receipt-detail]"),l=document.querySelector("[data-receipt-title]"),r=document.querySelector("[data-scanner-video]"),m=document.querySelector("[data-scanner-error]");let w=null,L=!1,v=null;const k=()=>{w?.stop?.(),w=null,r&&(r.srcObject=null)},y=$=>{e.elements.search.value=String($||"").trim(),k(),i?.close(),b(1)};async function q($,_="Comprovante"){if(!(!c||!h)){l&&(l.textContent=_),h.innerHTML=N(5),c.showModal();try{h.innerHTML=sa(await R($))}catch(A){H(h,A)}}}const j=()=>s?.querySelectorAll("[data-source-receipt]").forEach($=>$.addEventListener("click",()=>q($.dataset.detailUrl,$.textContent.trim())));async function b($=1){v?.abort(),v=new AbortController,s.innerHTML=N(5),o.innerHTML="";const _=Object.fromEntries(new FormData(e).entries());_.page=$;try{const A=await R(U(S.dataset.sourceReceiptsUrl,_),v.signal);!L&&t&&(t.innerHTML='<option value="">Todos os projetos</option>'+(A.filters?.projects||[]).map(z=>`
                                    <option value="${a(z.id)}">
                                        ${a(z.label)}
                                    </option>
                                `).join(""),t.value=_.project||"",L=!0);const x=A.receipts;s.innerHTML=x.data.length?x.data.map(Ea).join(""):`
                            <div class="acc-empty">
                                Nenhum comprovante encontrado.
                                Confira o número ou leia novamente o QR Code.
                            </div>
                        `,o.innerHTML=`
                    <span>
                        ${a(x.from||0)}
                        –
                        ${a(x.to||0)}
                        de
                        ${a(x.total||0)}
                    </span>

                    <div class="acc-pagination-actions">
                        <button
                            class="acc-button"
                            type="button"
                            data-page="${x.current_page-1}"
                            ${x.current_page<=1?"disabled":""}
                        >
                            ${d("ph-caret-left")}

                            Anterior
                        </button>

                        <button
                            class="acc-button"
                            type="button"
                            data-page="${x.current_page+1}"
                            ${x.current_page>=x.last_page?"disabled":""}
                        >
                            Próxima

                            ${d("ph-caret-right")}
                        </button>
                    </div>
                `,o.querySelectorAll("[data-page]").forEach(z=>z.addEventListener("click",()=>b(Number(z.dataset.page)))),j(),_.search&&(/\bCP-/i.test(_.search)||/[0-9a-f]{8}-[0-9a-f-]{27,}/i.test(_.search))&&x.data.length===1&&await q(x.data[0].detail_url,x.data[0].number)}catch(A){A.name!=="AbortError"&&H(s,A)}}e.addEventListener("submit",$=>{$.preventDefault(),b(1)}),e.elements.status?.addEventListener("change",()=>b(1)),e.elements.project?.addEventListener("change",()=>b(1)),document.querySelector("[data-close-receipt]")?.addEventListener("click",()=>c?.close()),document.querySelector("[data-close-scanner]")?.addEventListener("click",()=>{k(),i?.close()}),i?.addEventListener("close",k),document.querySelector("[data-use-manual]")?.addEventListener("click",()=>y(document.querySelector("[data-scanner-manual]")?.value)),document.querySelector("[data-open-scanner]")?.addEventListener("click",async()=>{if(!i)return;m&&(m.hidden=!0);const $=window.SgcQrScanner;if($?.nativePlugin()){try{const _=await $.scanNative({batch:!1});_?.code&&y(_.code)}catch(_){_?.code!=="SCAN_CANCELLED"&&m&&(i.showModal(),m.textContent=_?.message||"Não foi possível abrir o leitor nativo.",m.hidden=!1)}return}if(i.showModal(),!$?.supportsWeb()){m&&(m.textContent="A leitura automática não está disponível neste navegador. Cole o código ou link no campo abaixo.",m.hidden=!1);return}try{w=await $.openWeb({video:r,single:!0,interval:180,onCode:y})}catch{m&&(m.textContent="Não foi possível acessar a câmera. Autorize o uso ou cole o código manualmente.",m.hidden=!1),k()}}),b(1)}O==="queue"&&va(),O==="processes"&&ba(),O==="dossier"&&P(new URLSearchParams(window.location.search).get("tab")==="reconciliation"?"reconciliation":"overview"),O==="source-receipts"&&ja()})();
