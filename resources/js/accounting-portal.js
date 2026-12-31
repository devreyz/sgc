import './qr-scanner-core';

(function () {
    "use strict";

    const root = document.querySelector("[data-accounting-page]");
    if (!root) return;

    const page = root.dataset.accountingPage;

    const money = new Intl.NumberFormat("pt-BR", {
        style: "currency",
        currency: "BRL",
    });

    const quantity = new Intl.NumberFormat("pt-BR", {
        minimumFractionDigits: 0,
        maximumFractionDigits: 4,
    });

    const esc = (value) =>
        String(value ?? "")
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");

    /* =========================================================
       PHOSPHOR
       ========================================================= */

    const phosphorIconMap = {
        "circle-check": "ph-check-circle",
        "chevron-left": "ph-caret-left",
        "chevron-right": "ph-caret-right",
        "list-tree": "ph-tree-structure",
        "file-text": "ph-file-text",
        "alert-triangle": "ph-warning",
        "circle-alert": "ph-warning-circle",
        clock: "ph-clock",
        wallet: "ph-wallet",
        receipt: "ph-receipt",
        "receipt-text": "ph-receipt",
        files: "ph-files",
        "file-clock": "ph-file-dashed",
        send: "ph-paper-plane-tilt",
        search: "ph-magnifying-glass",
        "folder-search": "ph-folder-open",
        settings: "ph-gear",
        printer: "ph-printer",
        "key-round": "ph-key",
        "external-link": "ph-arrow-square-out",
        "pencil-line": "ph-pencil-line",
        x: "ph-x",
    };

    const normalizePhosphorIcon = (name) => {
        const raw = String(name || "").trim();

        if (!raw) {
            return "ph-circle";
        }

        if (raw.startsWith("ph-")) {
            return raw;
        }

        return phosphorIconMap[raw] || `ph-${raw}`;
    };

    const icon = (name, className = "") => `
        <i
            class="ph-fill ${esc(normalizePhosphorIcon(name))} ${esc(
        className
    )}"
            aria-hidden="true"
        ></i>
    `;

    const phIcon = (name) => `
        <i
            class="ph-fill ${esc(normalizePhosphorIcon(name))}"
            aria-hidden="true"
        ></i>
    `;

    const refreshIcons = () => {};

    const ensurePhosphorFillStylesheet = () => {
        if (document.querySelector('link[href*="@phosphor-icons"]')) {
            return;
        }
    };

    ensurePhosphorFillStylesheet();

    /* =========================================================
       HELPERS
       ========================================================= */

    const badge = (label, tone = "neutral") => `
        <span
            class="acc-badge acc-badge-${esc(tone)}"
        >
            ${esc(label)}
        </span>
    `;

    const skeletons = (count = 4) =>
        Array.from(
            { length: count },
            () => '<div class="acc-skeleton"></div>'
        ).join("");

    function renderDocumentActions(actions) {
        if (!actions) return '';
        return `<div class="acc-document-actions" data-document-actions>
            <div class="acc-document-actions-buttons">
                ${actions.download_url ? `<a class="acc-button" href="${esc(actions.download_url)}" download>${phIcon('ph-download-simple')} Baixar PDF atualizado</a>` : ''}
                ${actions.refresh_url ? `<button type="button" class="acc-button" data-refresh-document="${esc(actions.refresh_url)}" data-status-url="${esc(actions.status_url)}">${phIcon('ph-arrows-clockwise')} Atualizar PDF no Drive</button>` : ''}
            </div>
            <p class="acc-document-feedback" data-document-feedback aria-live="polite">${esc(actions.drive_status_label)}${actions.drive_updated_at ? ` · Última sincronização: ${esc(actions.drive_updated_at)} (Brasília)` : ''}</p>
        </div>`;
    }

    const pendingDocumentRefreshes = new Set();
    document.addEventListener('click', async (event) => {
        const button = event.target.closest?.('[data-refresh-document]');
        if (!button || pendingDocumentRefreshes.has(button.dataset.refreshDocument)) return;
        const wrapper = button.closest('[data-document-actions]');
        const feedback = wrapper.querySelector('[data-document-feedback]');
        const url = button.dataset.refreshDocument;
        pendingDocumentRefreshes.add(url);
        button.disabled = true;
        feedback.classList.remove('is-error');
        feedback.textContent = 'Agendando atualização do PDF…';
        const finish = () => { button.disabled = false; pendingDocumentRefreshes.delete(url); };
        try {
            const result = await postJson(url, {});
            feedback.textContent = result.message;
            let attempts = 0;
            const poll = async () => {
                if (!wrapper.isConnected) { finish(); return; }
                try {
                    const status = await getJson(button.dataset.statusUrl);
                    if (status.drive_status === 'synced') {
                        feedback.textContent = `PDF atualizado no Drive · ${status.drive_updated_at || ''} (Brasília)`;
                        finish();
                    } else if (['failed', 'rejected'].includes(status.drive_status)) {
                        feedback.textContent = 'A atualização do Drive não foi concluída. Confira a conexão ou os dados do comprovante. Você pode tentar novamente ou baixar o PDF atualizado.';
                        feedback.classList.add('is-error');
                        finish();
                    } else if (++attempts < 12) {
                        setTimeout(poll, 5000);
                    } else {
                        feedback.textContent = 'Atualização ainda pendente. O worker da fila documents precisa estar ativo. O download atualizado pode ser usado sem aguardar o Drive.';
                        finish();
                    }
                } catch {
                    feedback.textContent = 'Não foi possível consultar a conclusão. Confira o status ao reabrir a página; a solicitação já foi enviada.';
                    finish();
                }
            };
            setTimeout(poll, 5000);
        } catch (error) {
            feedback.textContent = error.message;
            feedback.classList.add('is-error');
            finish();
        }
    });

    async function getJson(url, signal) {
        const response = await fetch(url, {
            headers: {
                Accept: "application/json",

                "X-Requested-With": "XMLHttpRequest",
            },

            credentials: "same-origin",

            cache: "no-store",

            signal,
        });

        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            throw new Error(
                payload.message || "Não foi possível carregar os dados."
            );
        }

        return payload;
    }

    async function postJson(url, body) {
        const token =
            document.querySelector('meta[name="csrf-token"]')?.content || "";

        const response = await fetch(url, {
            method: "POST",

            headers: {
                Accept: "application/json",

                "Content-Type": "application/json",

                "X-Requested-With": "XMLHttpRequest",

                "X-CSRF-TOKEN": token,
            },

            credentials: "same-origin",

            cache: "no-store",

            body: JSON.stringify(body || {}),
        });

        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            const details = Array.isArray(payload.issues)
                ? payload.issues.map((issue) => issue.message).join(" ")
                : "";

            throw new Error(
                details ||
                    payload.message ||
                    "Não foi possível concluir a ação."
            );
        }

        return payload;
    }

    function showError(container, error) {
        if (!container) {
            return;
        }

        container.innerHTML = `
            <div
                class="acc-error"
                role="alert"
            >
                ${esc(error.message || error)}
            </div>
        `;
    }

    function filtersUrl(base, filters) {
        const url = new URL(base, window.location.origin);

        Object.entries(filters || {}).forEach(([key, value]) => {
            if (value !== "" && value !== null && value !== undefined) {
                url.searchParams.set(key, value);
            }
        });

        return url.toString();
    }

    /* =========================================================
       COPY
       ========================================================= */

    const encodeCopy = (value) => encodeURIComponent(String(value ?? ""));

    const copyButton = (value, label = "Copiar", className = "") => `
        <button
            class="acc-button acc-copy-button ${esc(className)}"
            type="button"
            data-copy-text="${esc(encodeCopy(value))}"
        >
            ${phIcon("ph-copy")}

            <span data-copy-label>
                ${esc(label)}
            </span>
        </button>
    `;

    async function copyText(value) {
        const text = String(value ?? "");

        if (navigator.clipboard?.writeText) {
            await navigator.clipboard.writeText(text);

            return;
        }

        const textarea = document.createElement("textarea");

        textarea.value = text;

        textarea.setAttribute("readonly", "");

        textarea.style.position = "fixed";

        textarea.style.opacity = "0";

        textarea.style.pointerEvents = "none";

        document.body.appendChild(textarea);

        textarea.select();

        try {
            document.execCommand("copy");
        } finally {
            textarea.remove();
        }
    }

    function showCopyFeedback(button) {
        const label = button.querySelector("[data-copy-label]");

        const original = label?.textContent || "Copiar";

        button.classList.add("is-copied");

        if (label) {
            label.textContent = "Copiado";
        }

        window.clearTimeout(button._copyTimer);

        button._copyTimer = window.setTimeout(() => {
            button.classList.remove("is-copied");

            if (label) {
                label.textContent = original;
            }
        }, 1400);
    }

    document.addEventListener("click", async (event) => {
        const button = event.target.closest(
            "[data-copy-text], [data-copy-value]"
        );

        if (!button) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        const value = button.dataset.copyText
            ? decodeURIComponent(button.dataset.copyText)
            : button.dataset.copyValue || "";

        try {
            await copyText(value);

            showCopyFeedback(button);
        } catch (_) {
            const label = button.querySelector("[data-copy-label]");

            if (label) {
                label.textContent = "Falhou";

                window.setTimeout(() => {
                    label.textContent = "Copiar";
                }, 1400);
            }
        }
    });

    /* =========================================================
       QUEUE
       ========================================================= */

    async function loadQueue() {
        const target = document.querySelector("[data-queue-list]");

        const summary = document.querySelector("[data-queue-summary]");

        const totalElement = document.querySelector("[data-queue-total]");

        if (!target || !summary) {
            return;
        }

        target.innerHTML = skeletons(4);

        const queueIcon = (item) => {
            const label = String(item?.label || "").toLowerCase();

            if (/erro|integridade|corrigir|falha|inconsist/.test(label)) {
                return "ph-warning-circle";
            }

            if (/rascunho|prepar|completar/.test(label)) {
                return "ph-receipt";
            }

            if (/autoriza|aprova/.test(label)) {
                return "ph-check-circle";
            }

            if (/saldo|receb|pagamento/.test(label)) {
                return "ph-clock-countdown";
            }

            switch (String(item?.tone || "")) {
                case "danger":
                case "warning":
                    return "ph-warning-circle";

                case "success":
                    return "ph-check-circle";

                case "info":
                case "cyan":
                    return "ph-folder-open";

                case "violet":
                case "purple":
                    return "ph-receipt";

                default:
                    return "ph-folder";
            }
        };

        const queueStatus = (item) => {
            switch (String(item?.tone || "")) {
                case "danger":
                    return "Corrigir";

                case "warning":
                    return "Preparar";

                case "success":
                    return "Pronto";

                case "info":
                case "cyan":
                    return "Acompanhar";

                case "violet":
                case "purple":
                    return "Revisar";

                default:
                    return "Pendente";
            }
        };

        try {
            const payload = await getJson(root.dataset.queueUrl);

            const baseProcesses = root.dataset.processesUrl;

            const openProcesses = Number(payload.summary?.open_processes || 0);

            const openAmount = Number(payload.summary?.open_amount || 0);

            const workflowLabel =
                payload.summary?.workflow_label || "Fluxo contábil";

            const queueItems = payload.queue || [];

            const totalPending = queueItems.reduce(
                (total, item) => total + Number(item.count || 0),
                0
            );

            if (totalElement) {
                totalElement.innerHTML = `
                    <i
                        class="ph-fill ph-folder"
                        aria-hidden="true"
                    ></i>

                    ${esc(totalPending)}
                `;
            }

            summary.innerHTML = `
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
                            ${money.format(openAmount)}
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
                                ${esc(openProcesses)}
                            </strong>
                        </span>

                        <span>
                            ${esc(workflowLabel)}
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
                                ${esc(openProcesses)}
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
                                ${esc(workflowLabel)}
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
                                        ${esc(openProcesses)}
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
                                        ${esc(totalPending)}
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
                                        ${esc(workflowLabel)}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            `;

            if (payload.empty || !queueItems.length) {
                target.innerHTML = `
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
                `;

                return;
            }

            target.innerHTML = queueItems
                .map((item) => {
                    const url = item.url || filtersUrl(baseProcesses, item.filters);

                    const tone = String(item.tone || "neutral");

                    const itemIcon = queueIcon(item);

                    const status = queueStatus(item);

                    return `
                                <a
                                    class="acc-queue-row acc-tone-${esc(tone)}"
                                    href="${esc(url)}"
                                >
                                    <span class="queue-main">
                                        <span
                                            class="acc-queue-icon"
                                            aria-hidden="true"
                                        >
                                            <i
                                                class="ph-fill ${esc(itemIcon)}"
                                            ></i>
                                        </span>

                                        <span class="acc-queue-copy">
                                            <strong>
                                                ${esc(item.label)}
                                            </strong>

                                            <span>
                                                Abrir processos relacionados
                                            </span>
                                        </span>
                                    </span>

                                    <span class="queue-status">
                                        ${esc(status)}
                                    </span>

                                    <span class="acc-queue-count">
                                        ${esc(item.count)}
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
                            `;
                })
                .join("");
        } catch (error) {
            if (totalElement) {
                totalElement.innerHTML = `
                    <i
                        class="ph-fill ph-warning-circle"
                        aria-hidden="true"
                    ></i>

                    —
                `;
            }

            showError(target, error);
        }
    }

    /* =========================================================
       PROCESS INDEX
       ========================================================= */

    function processDesktopRow(process) {
        const conference = process.critical_issues
            ? badge(`${process.critical_issues} erro(s)`, "danger")
            : process.preparation_issues
            ? badge(`${process.preparation_issues} item(ns)`, "warning")
            : badge("Pronto", "success");

        return `
            <tr>
                <td>
                    <a
                        class="acc-link"
                        href="${esc(process.url)}"
                    >
                        ${esc(process.number)}
                    </a>

                    <div class="acc-muted">
                        ${esc(process.issued_at || "")}
                    </div>
                </td>

                <td>
                    <strong>
                        ${esc(process.project)}
                    </strong>

                    <div class="acc-muted">
                        ${esc(process.project_code || "")}
                    </div>
                </td>

                <td>
                    ${esc(process.recipient)}

                    <div class="acc-muted">
                        ${esc(process.recipient_type)}
                    </div>
                </td>

                <td>
                    ${badge(process.state.label, process.state.tone)}

                    <div class="acc-muted">
                        ${esc(process.state.next_action)}
                    </div>
                </td>

                <td class="acc-money">
                    ${money.format(process.net || 0)}

                    <div class="acc-muted">
                        Saldo
                        ${money.format(process.remaining || 0)}
                    </div>
                </td>

                <td>
                    ${conference}
                </td>

                <td class="process-action-column">
                    <a
                        class="process-open"
                        href="${esc(process.url)}"
                        aria-label="Acessar ${esc(process.number)}"
                    >
                        Acessar

                        <i
                            class="ph-fill ph-arrow-right"
                            aria-hidden="true"
                        ></i>
                    </a>
                </td>
            </tr>
        `;
    }

    function processMobileRow(process) {
        const conference = process.critical_issues
            ? `${esc(process.critical_issues)} erro(s)`
            : process.preparation_issues
            ? `${esc(process.preparation_issues)} item(ns) a completar`
            : "Pronto";

        return `
            <article
                class="acc-mobile-row"
                data-tone="${esc(process.state.tone || "neutral")}"
            >
                <div class="acc-mobile-head">
                    <div class="mobile-process-main">
                        <a
                            class="acc-link"
                            href="${esc(process.url)}"
                        >
                            ${esc(process.number)}
                        </a>

                        <span class="acc-muted">
                            ${esc(process.project)}
                        </span>
                    </div>

                    ${badge(process.state.label, process.state.tone)}
                </div>

                <div class="acc-mobile-meta">
                    <span>
                        Destinatário

                        <strong>
                            ${esc(process.recipient)}
                        </strong>
                    </span>

                    <span>
                        Valor líquido

                        <strong>
                            ${money.format(process.net || 0)}
                        </strong>
                    </span>

                    <span>
                        Próxima ação

                        <strong>
                            ${esc(process.state.next_action)}
                        </strong>
                    </span>

                    <span>
                        Conferência

                        <strong>
                            ${conference}
                        </strong>
                    </span>
                </div>

                <div class="mobile-process-actions">
                    <a
                        class="process-open"
                        href="${esc(process.url)}"
                    >
                        Acessar

                        <i
                            class="ph-fill ph-arrow-right"
                            aria-hidden="true"
                        ></i>
                    </a>
                </div>
            </article>
        `;
    }

    async function initProcesses() {
        const form = document.querySelector("[data-process-filters]");

        const tableBody = document.querySelector("[data-process-table]");

        const mobile = document.querySelector("[data-process-mobile]");

        const pagination = document.querySelector("[data-process-pagination]");

        if (!form || !tableBody || !mobile || !pagination) {
            return;
        }

        const projectSelect = form.elements.project;

        const organizationSelect = form.elements.organization;

        const customerSelect = form.elements.customer;

        let controller;
        let filterOptionsLoaded = false;

        const current = new URLSearchParams(window.location.search);

        [
            "search",
            "project",
            "organization",
            "customer",
            "from",
            "until",
            "financial_status",
            "authorization_status",
            "fiscal_status",
            "accountability_status",
            "pending",
        ].forEach((name) => {
            if (current.has(name) && form.elements[name]) {
                form.elements[name].value = current.get(name);
            }
        });

        async function load(pageNumber = 1) {
            controller?.abort();

            controller = new AbortController();

            tableBody.innerHTML = `
                <tr>
                    <td colspan="7">
                        ${skeletons(5)}
                    </td>
                </tr>
            `;

            mobile.innerHTML = skeletons(5);

            pagination.innerHTML = "";

            const params = Object.fromEntries(new FormData(form).entries());

            params.page = pageNumber;

            try {
                const payload = await getJson(
                    filtersUrl(root.dataset.processesDataUrl, params),
                    controller.signal
                );

                const paginator = payload.processes;

                if (!filterOptionsLoaded) {
                    if (projectSelect) {
                        projectSelect.innerHTML =
                            '<option value="">Todos os projetos</option>' +
                            (payload.filters?.projects || [])
                                .map(
                                    (option) => `
                                        <option value="${esc(option.id)}">
                                            ${esc(option.label)}
                                        </option>
                                    `
                                )
                                .join("");

                        projectSelect.value = params.project || "";
                    }

                    if (organizationSelect) {
                        organizationSelect.innerHTML =
                            '<option value="">Todas as organizações</option>' +
                            (payload.filters?.organizations || [])
                                .map(
                                    (option) => `
                                        <option value="${esc(option.id)}">
                                            ${esc(option.label)}
                                        </option>
                                    `
                                )
                                .join("");

                        organizationSelect.value = params.organization || "";
                    }

                    if (customerSelect) {
                        customerSelect.innerHTML =
                            '<option value="">Todos os clientes</option>' +
                            (payload.filters?.customers || [])
                                .map(
                                    (option) => `
                                        <option value="${esc(option.id)}">
                                            ${esc(option.label)}
                                        </option>
                                    `
                                )
                                .join("");

                        customerSelect.value = params.customer || "";
                    }

                    filterOptionsLoaded = true;
                }

                if (!paginator.data.length) {
                    tableBody.innerHTML = `
                        <tr>
                            <td colspan="7">
                                <div class="acc-empty">
                                    Nenhum processo encontrado.
                                </div>
                            </td>
                        </tr>
                    `;

                    mobile.innerHTML = `
                        <div class="acc-empty">
                            Nenhum processo encontrado.
                        </div>
                    `;
                } else {
                    tableBody.innerHTML = paginator.data
                        .map(processDesktopRow)
                        .join("");

                    mobile.innerHTML = paginator.data
                        .map(processMobileRow)
                        .join("");
                }

                pagination.innerHTML = `
                    <span>
                        ${esc(paginator.from || 0)}
                        –
                        ${esc(paginator.to || 0)}
                        de
                        ${esc(paginator.total || 0)}
                    </span>

                    <div class="acc-pagination-actions">
                        <button
                            class="acc-button"
                            type="button"
                            data-page="${paginator.current_page - 1}"
                            ${paginator.current_page <= 1 ? "disabled" : ""}
                        >
                            ${phIcon("ph-caret-left")}

                            Anterior
                        </button>

                        <button
                            class="acc-button"
                            type="button"
                            data-page="${paginator.current_page + 1}"
                            ${
                                paginator.current_page >= paginator.last_page
                                    ? "disabled"
                                    : ""
                            }
                        >
                            Próxima

                            ${phIcon("ph-caret-right")}
                        </button>
                    </div>
                `;

                pagination
                    .querySelectorAll("[data-page]")
                    .forEach((button) =>
                        button.addEventListener("click", () =>
                            load(Number(button.dataset.page))
                        )
                    );

                const browserUrl = new URL(window.location.href);

                Object.entries(params).forEach(([key, value]) =>
                    value
                        ? browserUrl.searchParams.set(key, value)
                        : browserUrl.searchParams.delete(key)
                );

                browserUrl.searchParams.delete("page");

                history.replaceState(history.state || {}, "", browserUrl);
            } catch (error) {
                if (error.name !== "AbortError") {
                    tableBody.innerHTML = `
                        <tr>
                            <td colspan="7">
                                <div class="acc-error">
                                    ${esc(error.message)}
                                </div>
                            </td>
                        </tr>
                    `;

                    showError(mobile, error);
                }
            }
        }

        let timer;

        form.addEventListener("input", (event) => {
            clearTimeout(timer);

            timer = setTimeout(
                () => load(1),

                event.target.name === "search" ? 320 : 0
            );
        });

        form.addEventListener("change", (event) => {
            if (event.target.matches('select, input[type="date"]')) {
                load(1);
            }
        });

        form.addEventListener("submit", (event) => {
            event.preventDefault();

            load(1);
        });

        form.querySelector("[data-clear-filters]")?.addEventListener(
            "click",
            () => {
                form.reset();

                load(1);
            }
        );

        load(Number(current.get("page") || 1));
    }

    /* =========================================================
       DISTRIBUTIONS
       ========================================================= */

    function renderDistributions(distributions) {
        const rows = distributions.data || [];

        if (!rows.length) {
            return `
                <div class="acc-empty">
                    Nenhuma distribuição vinculada.
                </div>
            `;
        }

        const table = `
            <div class="acc-data-table-block acc-data-table-distributions">
                <div class="acc-table-tools">
                    <div class="acc-table-tools-copy">
                        ${phIcon("ph-arrows-left-right")}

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
                            ${rows
                                .map((row) => {
                                    const rowText = [
                                        `Data: ${
                                            row.parent?.date || "Sem origem"
                                        }`,

                                        `Entrega: ${
                                            row.parent?.id
                                                ? `#${row.parent.id}`
                                                : "—"
                                        }`,

                                        `Produto: ${row.product || ""}`,

                                        `Destino: ${row.customer || ""}`,

                                        `Membro: ${row.member || ""}`,

                                        `Quantidade: ${quantity.format(
                                            row.quantity || 0
                                        )} ${row.unit || ""}`.trim(),

                                        `Valor: ${money.format(
                                            row.gross_value || 0
                                        )}`,

                                        `Preço unitário: ${money.format(
                                            row.unit_price || 0
                                        )} / ${row.unit || ""}`,
                                    ].join("\n");

                                    return `
                                                <tr>
                                                    <td>
                                                        ${esc(
                                                            row.parent?.date ||
                                                                "Sem origem"
                                                        )}

                                                        <div class="acc-muted">
                                                            Entrega #
                                                            ${esc(
                                                                row.parent
                                                                    ?.id || "—"
                                                            )}
                                                        </div>
                                                    </td>

                                                    <td>
                                                        <strong>
                                                            ${esc(row.product)}
                                                        </strong>

                                                        <div class="acc-muted">
                                                            ${esc(row.customer)}
                                                        </div>
                                                    </td>

                                                    <td>
                                                        ${esc(row.member)}
                                                    </td>

                                                    <td>
                                                        ${quantity.format(
                                                            row.quantity || 0
                                                        )}

                                                        ${esc(row.unit)}
                                                    </td>

                                                    <td class="acc-money">
                                                        ${money.format(
                                                            row.gross_value || 0
                                                        )}

                                                        <div class="acc-muted">
                                                            ${money.format(
                                                                row.unit_price ||
                                                                    0
                                                            )}

                                                            /

                                                            ${esc(row.unit)}
                                                        </div>
                                                    </td>

                                                    <td class="acc-copy-column">
                                                        ${copyButton(
                                                            rowText,
                                                            "Copiar",
                                                            "acc-button-icon-copy"
                                                        )}
                                                    </td>
                                                </tr>
                                            `;
                                })
                                .join("")}
                        </tbody>
                    </table>
                </div>
            </div>
        `;

        if ((distributions.last_page || 1) <= 1) {
            return table;
        }

        return (
            table +
            `
            <div class="acc-pagination">
                <span>
                    ${esc(distributions.from || 0)}
                    –
                    ${esc(distributions.to || 0)}
                    de
                    ${esc(distributions.total || 0)}
                </span>

                <div class="acc-pagination-actions">
                    <button
                        class="acc-button"
                        type="button"
                        data-dist-page="${distributions.current_page - 1}"
                        ${distributions.current_page <= 1 ? "disabled" : ""}
                    >
                        ${phIcon("ph-caret-left")}

                        Anterior
                    </button>

                    <button
                        class="acc-button"
                        type="button"
                        data-dist-page="${distributions.current_page + 1}"
                        ${
                            distributions.current_page >=
                            distributions.last_page
                                ? "disabled"
                                : ""
                        }
                    >
                        Próxima

                        ${phIcon("ph-caret-right")}
                    </button>
                </div>
            </div>
        `
        );
    }

    /* =========================================================
       CONSOLIDATED LINES
       ========================================================= */

    function renderConsolidatedLines(lines) {
        if (!lines?.length) {
            return `
                <div class="acc-empty">
                    Este registro legado ainda não possui
                    linhas consolidadas no snapshot.
                </div>
            `;
        }

        const totalsByUnit = new Map();
        lines.forEach((line) => {
            const unit = String(line.unit || "un").trim() || "un";
            const key = unit.toLocaleLowerCase("pt-BR");
            const total = totalsByUnit.get(key) || { unit, quantity: 0 };
            total.quantity += Math.round(Number(line.quantity || 0) * 100000000);
            totalsByUnit.set(key, total);
        });

        return `
            <div class="acc-data-table-block acc-data-table-delivered">
                <div class="acc-table-tools">
                    <div class="acc-table-tools-copy">
                        ${phIcon("ph-package")}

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
                            ${lines
                                .map((line) => {
                                    const rowText = [
                                        `Produto: ${line.product || ""}`,

                                        line.project
                                            ? `Projeto: ${line.project}`
                                            : "",

                                        `Quantidade: ${quantity.format(
                                            Number(line.quantity || 0)
                                        )} ${line.unit || ""}`.trim(),

                                        `Preço unitário: ${money.format(
                                            Number(line.unit_price || 0)
                                        )}`,

                                        `Valor documental: ${money.format(
                                            Number(line.document_amount || 0)
                                        )}`,
                                    ]
                                        .filter(Boolean)
                                        .join("\n");

                                    return `
                                                <tr>
                                                    <td>
                                                        <strong>
                                                            ${esc(line.product)}
                                                        </strong>

                                                        <div class="acc-muted">
                                                            ${esc(
                                                                line.project ||
                                                                    ""
                                                            )}
                                                        </div>
                                                    </td>

                                                    <td>
                                                        ${quantity.format(
                                                            Number(
                                                                line.quantity ||
                                                                    0
                                                            )
                                                        )}

                                                        ${esc(line.unit)}
                                                    </td>

                                                    <td class="acc-money">
                                                        ${money.format(
                                                            Number(
                                                                line.unit_price ||
                                                                    0
                                                            )
                                                        )}
                                                    </td>

                                                    <td class="acc-money">
                                                        <strong>
                                                            ${money.format(
                                                                Number(
                                                                    line.document_amount ||
                                                                        0
                                                                )
                                                            )}
                                                        </strong>
                                                    </td>

                                                    <td class="acc-copy-column">
                                                        ${copyButton(
                                                            rowText,
                                                            "Copiar",
                                                            "acc-button-icon-copy"
                                                        )}
                                                    </td>
                                                </tr>
                                            `;
                                })
                                .join("")}
                        </tbody>
                    </table>
                </div>
                <section class="acc-delivered-totals" aria-label="Total entregue por unidade">
                    <div>
                        <strong>Total entregue por unidade</strong>
                        <span>Quantidades somadas sem misturar unidades de medida.</span>
                    </div>
                    <dl>
                        ${Array.from(totalsByUnit.values()).map((total) => `
                            <div>
                                <dt>${esc(total.unit)}</dt>
                                <dd>${quantity.format(total.quantity / 100000000)} ${esc(total.unit)}</dd>
                            </div>
                        `).join("")}
                    </dl>
                </section>
            </div>
        `;
    }

    /* =========================================================
       AUTHORIZATIONS
       ========================================================= */

    function renderAuthorizations(rounds) {
        if (!rounds?.length) {
            return `
                <div class="acc-empty">
                    Processo anterior ao workflow de autorização.
                </div>
            `;
        }

        return `
            <ul class="acc-simple-list">
                ${rounds
                    .map(
                        (round) => `
                                <li class="acc-simple-item">
                                    <strong>
                                        Versão
                                        ${esc(round.sequence)}
                                        ·
                                        ${esc(round.label)}
                                    </strong>

                                    ${
                                        round.organization
                                            ? `
                                                <span>
                                                    Organização:
                                                    ${esc(round.organization)}
                                                </span>
                                            `
                                            : ""
                                    }

                                    <span>
                                        Enviada em
                                        ${esc(round.sent_at || "—")}
                                        por
                                        ${esc(
                                            round.sent_by ||
                                                "Membro não identificado"
                                        )}
                                    </span>

                                    ${
                                        round.responded_at
                                            ? `
                                                <span>
                                                    Resposta em
                                                    ${esc(round.responded_at)}
                                                    por
                                                    ${esc(
                                                        round.responded_by ||
                                                            "Representante autorizado"
                                                    )}
                                                </span>
                                            `
                                            : ""
                                    }

                                    ${
                                        round.validity
                                            ? `
                                                <span>
                                                    Validade atual:
                                                    ${esc(round.validity)}
                                                </span>
                                            `
                                            : ""
                                    }

                                    ${
                                        round.message
                                            ? `
                                                <p class="acc-auth-message">
                                                    ${esc(round.message)}
                                                </p>
                                            `
                                            : ""
                                    }

                                    ${
                                        round.invalidation_reason
                                            ? `
                                                <p class="acc-auth-message acc-auth-warning">
                                                    ${esc(
                                                        round.invalidation_reason
                                                    )}
                                                </p>
                                            `
                                            : ""
                                    }
                                </li>
                            `
                    )
                    .join("")}
            </ul>
        `;
    }

    function renderAuthorizationAccess(authorization) {
        const access = authorization.access || {};

        if (access.applicable === false) {
            return `
                <div class="acc-guidance">
                    <strong>
                        Destinatário individual
                    </strong>

                    <span>
                        Este processo não exige autorização
                        por representante de uma organização compradora.
                    </span>
                </div>
            `;
        }

        const recipients = access.recipients || [];

        return `
            <section class="acc-auth-access">
                <h3 class="acc-section-title">
                    Quem responde pela organização
                </h3>

                ${
                    recipients.length
                        ? `
                            <ul class="acc-simple-list">
                                ${recipients
                                    .map(
                                        (recipient) => `
                                                <li class="acc-simple-item">
                                                    <strong>
                                                        ${esc(
                                                            recipient.name ||
                                                                "Representante autorizado"
                                                        )}
                                                        ·
                                                        ${esc(recipient.email)}
                                                    </strong>

                                                    <span>
                                                        ${
                                                            recipient.has_account
                                                                ? "Conta ativa"
                                                                : "Aguardando primeiro acesso"
                                                        }

                                                        ${
                                                            recipient.last_access_at
                                                                ? ` · último acesso ${esc(
                                                                      recipient.last_access_at
                                                                  )}`
                                                                : ""
                                                        }
                                                    </span>
                                                </li>
                                            `
                                    )
                                    .join("")}
                            </ul>
                        `
                        : `
                            <div class="acc-error">
                                Nenhum e-mail foi autorizado para responder
                                por esta organização.

                                O e-mail do cadastro geral, sozinho,
                                não concede poder de aprovação.
                            </div>
                        `
                }

                ${
                    root.dataset.canSendAuthorization === "1"
                        ? `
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
                                        value="${esc(
                                            access.organization_email || ""
                                        )}"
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
                                        value="${esc(
                                            access.organization_contact || ""
                                        )}"
                                    >
                                </label>

                                <button
                                    class="acc-button"
                                    type="submit"
                                >
                                    ${phIcon("ph-key")}

                                    Autorizar e-mail
                                </button>

                                <div
                                    class="acc-action-feedback"
                                    data-access-feedback
                                ></div>
                            </form>
                        `
                        : ""
                }

                ${
                    authorization.state === "sent"
                        ? `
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

                                ${
                                    access.buyer_url
                                        ? `
                                            <a
                                                class="acc-button"
                                                href="${esc(access.buyer_url)}"
                                            >
                                                ${phIcon("ph-arrow-square-out")}

                                                Abrir tela da organização
                                            </a>
                                        `
                                        : ""
                                }
                            </div>
                        `
                        : ""
                }
            </section>
        `;
    }

    /* =========================================================
       PRODUCER RECEIPTS
       ========================================================= */

    function renderProducerReceipts(receipts) {
        const rows = receipts.data || [];

        const list = `
            <p
                class="acc-muted"
                style="padding:.72rem .72rem 0"
            >
                Documentos de origem e repasse.
                Seus totais não formam o valor deste faturamento.
            </p>

            <div class="acc-receipt-results">
                ${
                    rows.length
                        ? rows
                              .map(
                                  (receipt) => `
                                    <article class="acc-receipt-card">
                                        <div class="acc-receipt-card-main">
                                            <div>
                                                <strong>
                                                    ${esc(receipt.number)}
                                                    ·
                                                    ${esc(receipt.member)}
                                                </strong>

                                                <div class="acc-muted">
                                                    ${esc(
                                                        receipt.included_distributions ||
                                                            0
                                                    )}
                                                    distribuição(ões)
                                                    incluída(s)
                                                    neste faturamento
                                                </div>
                                            </div>

                                            ${badge(
                                                receipt.status_label,

                                                receipt.status === "paid"
                                                    ? "success"
                                                    : "warning"
                                            )}
                                        </div>

                                        <div class="acc-receipt-actions">
                                            ${renderDocumentActions(receipt.document_actions)}
                                            ${
                                                receipt.detail_url
                                                    ? `
                                                        <button
                                                            class="acc-button"
                                                            type="button"
                                                            data-related-detail="${esc(
                                                                receipt.detail_url
                                                            )}"
                                                            data-related-title="${esc(
                                                                receipt.number
                                                            )}"
                                                        >
                                                            ${phIcon(
                                                                "ph-list-bullets"
                                                            )}

                                                            Ver distribuições
                                                        </button>
                                                    `
                                                    : ""
                                            }

                                            ${
                                                receipt.reprint_url
                                                    ? `
                                                        <a
                                                            class="acc-button"
                                                            href="${esc(
                                                                receipt.reprint_url
                                                            )}"
                                                            target="_blank"
                                                            rel="noopener"
                                                        >
                                                            ${phIcon(
                                                                "ph-file-text"
                                                            )}

                                                            Abrir documento
                                                        </a>
                                                    `
                                                    : ""
                                            }
                                        </div>
                                    </article>
                                `
                              )
                              .join("")
                        : `
                            <div class="acc-empty">
                                Nenhum documento de origem relacionado
                                às distribuições deste faturamento.
                            </div>
                        `
                }
            </div>
        `;

        if ((receipts.last_page || 1) <= 1) {
            return list;
        }

        return (
            list +
            `
            <div class="acc-pagination">
                <span>
                    ${esc(receipts.from || 0)}
                    –
                    ${esc(receipts.to || 0)}
                    de
                    ${esc(receipts.total || 0)}
                </span>

                <div class="acc-pagination-actions">
                    <button
                        class="acc-button"
                        type="button"
                        data-producer-page="${receipts.current_page - 1}"
                        ${receipts.current_page <= 1 ? "disabled" : ""}
                    >
                        ${phIcon("ph-caret-left")}

                        Anterior
                    </button>

                    <button
                        class="acc-button"
                        type="button"
                        data-producer-page="${receipts.current_page + 1}"
                        ${
                            receipts.current_page >= receipts.last_page
                                ? "disabled"
                                : ""
                        }
                    >
                        Próxima

                        ${phIcon("ph-caret-right")}
                    </button>
                </div>
            </div>
        `
        );
    }

    /* =========================================================
       RELATED RECEIPT MODAL
       ========================================================= */

    async function openRelatedReceipt(url, receiptNumber) {
        let dialog = document.querySelector("[data-related-receipt-dialog]");

        if (!dialog) {
            dialog = document.createElement("dialog");

            dialog.className = "acc-dialog acc-dialog-wide acc-related-dialog";

            dialog.dataset.relatedReceiptDialog = "";

            dialog.innerHTML = `
                <div class="acc-dialog-head">
                    <div class="acc-dialog-title">
                        <span class="acc-dialog-icon">
                            ${phIcon("ph-arrows-left-right")}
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
                        ${phIcon("ph-x")}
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
                        ${phIcon("ph-x-circle")}

                        Fechar
                    </button>
                </footer>
            `;

            document.body.appendChild(dialog);

            const closeDialog = () => dialog.close();

            dialog
                .querySelector("[data-related-close]")
                .addEventListener("click", closeDialog);

            dialog
                .querySelector("[data-related-footer-close]")
                .addEventListener("click", closeDialog);

            dialog.addEventListener("click", (event) => {
                if (event.target === dialog) {
                    closeDialog();
                }
            });
        }

        dialog.querySelector("[data-related-receipt-title]").textContent =
            receiptNumber || "Documento de origem";

        const content = dialog.querySelector("[data-related-receipt-content]");

        content.innerHTML = skeletons(4);

        dialog.showModal();

        try {
            content.innerHTML = renderSourceReceiptDetail(await getJson(url));
        } catch (error) {
            showError(content, error);
        }
    }

    /* =========================================================
       DOSSIER
       ========================================================= */

    function renderDossierReports(exports) {
        if (!exports) return '';
        const descriptions = {
            members: 'Uma seção por cliente, com associados em ordem alfabética, produtos por preço, quantidades, valores e ajustes.',
            acceptance: 'Produtos entregues, unidade de comercialização, quantidades, valores unitários e total. Textos e assinaturas são opcionais no modelo.',
            documents: 'Folha, comprovantes dos associados e anexos relacionados, identificando o titular de cada documento.',
        };
        return `<section class="acc-report-exports" data-report-exports>
            <header><h3>Relatórios do faturamento</h3><p>Gerados com a captura atual dos dados, sem emitir comprovantes, registrar aceite ou movimentar pagamentos.</p></header>
            <div class="acc-report-filters">
                <label class="acc-field">Escopo das entregas<select data-report-scope>
                    <option value="billing">Somente distribuições desta folha</option>
                    ${exports.can_project_period ? '<option value="project_period">Destinatário no período e projeto(s) da folha</option>' : ''}
                </select></label>
                <label class="acc-field">Projeto<select data-report-project><option value="">Todos os projetos desta folha</option>
                    ${exports.projects.map(project => `<option value="${esc(project.id)}">${esc(project.title)}</option>`).join('')}
                </select></label>
            </div>
            <p class="acc-muted">A relação de documentos sempre se refere à folha completa. Os demais relatórios respeitam o escopo e o projeto selecionados. Para aplicar um modelo de projeto específico em folhas com vários projetos, selecione o projeto acima.</p>
            <div class="acc-report-export-list">${exports.documents.map(report => `<article><h4>${esc(report.title)}</h4><p>${esc(descriptions[report.type])}</p>
                <div class="acc-document-actions-buttons"><a class="acc-button" data-report-export="${esc(report.type)}" data-report-base-url="${esc(report.url)}" href="${esc(freshDossierReportUrl(report.url + '?download=1'))}" download>${phIcon('ph-download-simple')} Baixar PDF</a>
                <a class="acc-button" data-report-export="${esc(report.type)}" data-report-base-url="${esc(report.url)}" data-preview-report data-sgc-pdf href="${esc(freshDossierReportUrl(report.url + '?download=0'))}" target="_blank" rel="noopener">${phIcon('ph-eye')} Visualizar</a></div>
            </article>`).join('')}</div>
            ${exports.settings_url ? `<a class="acc-button" href="${esc(exports.settings_url)}">${phIcon('ph-gear')} Personalizar nos PDFs do Sistema</a>` : ''}
        </section>`;
    }

    function updateDossierReportLinks(container) {
        const scope = container.querySelector('[data-report-scope]').value;
        const project = container.querySelector('[data-report-project]').value;
        container.querySelectorAll('[data-report-export]').forEach(link => {
            const url = new URL(link.dataset.reportBaseUrl, location.href);
            url.searchParams.set('download', link.hasAttribute('data-preview-report') ? '0' : '1');
            if (link.dataset.reportExport !== 'documents') {
                url.searchParams.set('scope', scope);
                if (project) url.searchParams.set('project', project);
            }
            link.href = freshDossierReportUrl(url.href);
        });
    }

    function freshDossierReportUrl(value) {
        const url = new URL(value, location.href);
        url.searchParams.set('_sgc_report', globalThis.crypto?.randomUUID?.() || `${Date.now()}-${Math.random().toString(36).slice(2)}`);
        return url.href;
    }

    function prepareDossierReportOpen(event) {
        const link = event.target.closest?.('[data-report-export]');
        if (link) link.href = freshDossierReportUrl(link.href);
    }

    function renderReconciliation(report, billingEditUrl) {
        if (!report) return '<div class="acc-empty">Conferência indisponível.</div>';
        const summary = report.summary;
        const q = (value) => quantity.format(Number(value || 0));
        const m = (value) => value == null ? 'Não disponível' : money.format(Number(value));
        return `
            <div class="acc-reconciliation">
                <header class="acc-reconciliation-head">
                    <div><h3>Conferência de valores e quantidades</h3>
                        <p>Use os alertas para revisar os documentos e conferir as pendências da folha.</p>
                        <small>Conferido em ${esc(report.checked_at)} · Dados de toda a folha, sem limite de paginação.</small>
                    </div>
                    <div class="acc-reconciliation-actions">
                        <button type="button" class="acc-button" data-recheck-documents>${phIcon('ph-arrows-clockwise')} Conferir novamente</button>
                        <button type="button" class="acc-button" data-export-reconciliation>${phIcon('ph-download-simple')} Exportar relatório CSV</button>
                    </div>
                </header>
                <div class="acc-reconciliation-cards">
                    <div><span>Distribuições na folha</span><strong>${esc(summary.distributions)}</strong></div>
                    <div><span>Nos comprovantes dos membros</span><strong>${esc(summary.covered)} / ${esc(summary.distributions)}</strong></div>
                    <div><span>Sem comprovante do membro</span><strong>${esc(summary.uncovered)}</strong></div>
                    <div><span>Comprovantes analisados</span><strong>${esc(summary.member_documents)}</strong></div>
                </div>
                <section class="acc-reconciliation-section">
                    <h4>${report.warning_count ? `${esc(report.warning_count)} alerta(s) para revisar` : 'Nenhuma divergência detectada nas verificações disponíveis'} · ${esc(report.info_count)} aviso(s) de contexto</h4>
                    <ul class="acc-reconciliation-alerts">
                        ${report.alerts.map((alert) => `
                            <li class="is-${alert.level === 'info' ? 'info' : 'warning'}">
                                <strong>${phIcon(alert.level === 'info' ? 'ph-info' : 'ph-warning')} ${esc(alert.message)}</strong>
                                <p><b>Como revisar:</b> ${esc(alert.solution)}</p>
                                ${alert.code === 'billing_only_distributions' && root.dataset.regularizeReceiptsUrl ? `
                                    <div class="acc-reconciliation-actions"><a class="acc-button primary" href="${esc(root.dataset.regularizeReceiptsUrl)}">${phIcon('ph-receipt')} Regularizar comprovantes pendentes</a></div>
                                ` : ''}
                                ${['empty_billing', 'duplicate_billing_selection', 'billing_links_changed', 'billing_line_ids_changed', 'product_totals_changed'].includes(alert.code) && billingEditUrl ? `
                                    <div class="acc-reconciliation-actions"><a class="acc-button" href="${esc(billingEditUrl)}">Revisar seleção do faturamento</a></div>
                                ` : ''}
                                ${alert.ids.length ? `<details><summary>Ver ${esc(alert.ids.length)} distribuição(ões)</summary><p>${alert.ids.map((id) => `#${esc(id)}`).join(', ')}</p></details>` : ''}
                            </li>
                        `).join('') || '<li class="is-info">Os conjuntos e totais conferidos correspondem. Consulte os limites da análise abaixo.</li>'}
                    </ul>
                </section>
                <section class="acc-reconciliation-section">
                    <h4>Quantidades por unidade de medida</h4>
                    <p>“Coberta” considera cada distribuição uma única vez, pela seleção salva dos comprovantes ativos, usando sua quantidade atual.</p>
                    <div class="acc-table-wrap"><table class="acc-table"><thead><tr><th>Unidade</th><th>Folha documental</th><th>Registros atuais da folha</th><th>Coberta por comprovantes</th><th>Sem comprovante</th></tr></thead><tbody>
                    ${report.units.map((unit) => `<tr><td>${esc(unit.unit)}</td><td>${report.sheet_quantities_available ? q(unit.sheet_quantity) : 'Não disponível'}</td><td>${q(unit.current_quantity)}</td><td>${q(unit.covered_quantity)}</td><td>${q(unit.uncovered_quantity)}</td></tr>`).join('') || '<tr><td colspan="5">Nenhuma quantidade disponível.</td></tr>'}
                    </tbody></table></div>
                </section>
                <section class="acc-reconciliation-section">
                    <h4>Comparativo financeiro · mesmo conjunto de distribuições</h4>
                    <div class="acc-reconciliation-cards">
                        <div><span>Bruto salvo na folha</span><strong>${m(summary.sheet_gross)}</strong></div>
                        <div><span>Bruto atual dos itens da folha</span><strong>${m(summary.current_gross)}</strong></div>
                        <div><span>Bruto coberto por comprovantes</span><strong>${m(summary.covered_gross)}</strong></div>
                        <div><span>Líquido salvo na folha</span><strong>${m(summary.sheet_net)}</strong></div>
                    </div>
                    <p>O bruto atual é quantidade × preço, antes de taxas. A folha pode arredondar por linha consolidada; os líquidos usam regras de taxas próprias.</p>
                </section>
                <details class="acc-reconciliation-section"><summary>Relatório por produto e projeto</summary>
                    <div class="acc-table-wrap"><table class="acc-table"><thead><tr><th>Produto / projeto</th><th>Unidade</th><th>Qtd. documental</th><th>Qtd. atual</th><th>Qtd. coberta</th><th>Bruto documental¹</th><th>Bruto atual¹</th></tr></thead><tbody>
                    ${report.products.map((product) => `<tr><td><strong>${esc(product.product)}</strong><div class="acc-muted">Projeto #${esc(product.project_id)}</div></td><td>${esc(product.unit)}</td><td>${report.sheet_quantities_available ? q(product.sheet_quantity) : '—'}</td><td>${q(product.current_quantity)}</td><td>${q(product.covered_quantity)}</td><td>${report.sheet_quantities_available ? m(product.sheet_gross) : '—'}</td><td>${m(product.current_gross)}</td></tr>`).join('')}
                    </tbody></table></div><p>¹ Antes do arredondamento por linha e das taxas.</p>
                </details>
                <details class="acc-reconciliation-section"><summary>Relatório dos comprovantes dos membros · documentos integrais</summary>
                    <p>Inclui itens de outras folhas/períodos. Quantidades reconstruídas dos registros atuais; valores financeiros salvos nos documentos.</p>
                    <div class="acc-table-wrap"><table class="acc-table"><thead><tr><th>Comprovante / membro</th><th>Situação</th><th>Nesta folha</th><th>Fora desta folha</th><th>Quantidades integrais</th><th>Bruto salvo</th><th>Líquido salvo</th></tr></thead><tbody>
                    ${report.members.map((member) => `<tr><td><strong>${esc(member.number)}</strong><div>${esc(member.member)}</div></td><td>${esc(member.status)}</td><td>${esc(member.in_billing)}</td><td>${esc(member.outside_billing)}</td><td>${member.quantities.map((unit) => `${q(unit.quantity)} ${esc(unit.unit)}`).join(' · ')}</td><td>${m(member.gross)}</td><td>${m(member.net)}</td></tr>`).join('') || '<tr><td colspan="7">Nenhum comprovante ativo relacionado.</td></tr>'}
                    </tbody><tfoot><tr><th colspan="4">Soma integral dos comprovantes</th><td>${summary.all_members_quantities.map((unit) => `${q(unit.quantity)} ${esc(unit.unit)}`).join(' · ') || '—'}</td><td>${m(summary.all_members_gross)}</td><td>${m(summary.all_members_net)}</td></tr></tfoot></table></div>
                </details>
                <details class="acc-reconciliation-section" open><summary>Critérios e limites desta conferência</summary><ul>${report.limitations.map((text) => `<li>${esc(text)}</li>`).join('')}</ul></details>
            </div>`;
    }

    function exportReconciliation(report, number) {
        const labels = {
            distributions: 'Distribuições na folha', covered: 'Nos comprovantes dos membros', uncovered: 'Sem comprovante do membro',
            member_documents: 'Comprovantes analisados', sheet_gross: 'Bruto salvo na folha', sheet_net: 'Líquido salvo na folha',
            current_gross: 'Bruto atual dos itens da folha', covered_gross: 'Bruto coberto por comprovantes',
            all_members_gross: 'Bruto salvo dos comprovantes integrais', all_members_net: 'Líquido salvo dos comprovantes integrais',
        };
        const rows = [['Conferência não bloqueante', number, report.checked_at],
            ['Resumo', 'Valor'], ...Object.entries(labels).map(([key, label]) => [label, report.summary[key] ?? 'Não disponível']),
            [], ['Unidade', 'Quantidade documental', 'Quantidade atual', 'Quantidade coberta', 'Quantidade sem comprovante'],
            ...report.units.map((unit) => [unit.unit, report.sheet_quantities_available ? unit.sheet_quantity : 'Não disponível', unit.current_quantity, unit.covered_quantity, unit.uncovered_quantity]),
            [], ['Projeto', 'Produto', 'Unidade', 'Quantidade documental', 'Quantidade atual', 'Quantidade coberta', 'Bruto documental', 'Bruto atual'],
            ...report.products.map((product) => [product.project_id, product.product, product.unit, report.sheet_quantities_available ? product.sheet_quantity : '', product.current_quantity, product.covered_quantity, report.sheet_quantities_available ? product.sheet_gross : '', product.current_gross]),
            [], ['Comprovante', 'Membro', 'Situação', 'Nesta folha', 'Fora da folha', 'Quantidades integrais (atuais)', 'Bruto salvo', 'Líquido salvo'],
            ...report.members.map((member) => [member.number, member.member, member.status, member.in_billing, member.outside_billing, member.quantities.map((unit) => `${unit.quantity} ${unit.unit}`).join(' / '), member.gross, member.net]),
            [], ['Tipo', 'Alerta', 'Como revisar', 'Distribuições'],
            ...report.alerts.map((alert) => [alert.level, alert.message, alert.solution, alert.ids.join(', ')]),
            [], ['Limites da análise'], ...report.limitations.map((text) => [text])];
        const csv = rows.map((row) => row.map((value) => {
            let cell = String(value ?? '');
            if (/^-?\d+\.\d+$/.test(cell)) cell = cell.replace('.', ',');
            else if (/^[\s]*[=+\-@]/.test(cell)) cell = "'" + cell;
            return `"${cell.replaceAll('"', '""')}"`;
        }).join(';')).join('\r\n');
        const url = URL.createObjectURL(new Blob(['\uFEFF', csv], {type: 'text/csv;charset=utf-8'}));
        const link = document.createElement('a');
        link.href = url;
        link.download = `conferencia-${String(number).replace(/[^a-zA-Z0-9-]/g, '-')}.csv`;
        link.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    }

    const uuid = () =>
        window.crypto?.randomUUID?.() ||
        "xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx".replace(/[xy]/g, (c) => {
            const r = (Math.random() * 16) | 0;
            return (c === "x" ? r : (r & 0x3) | 0x8).toString(16);
        });

    const openCampoModal = (id) => {
        const modal = document.getElementById(id);
        if (!modal) return null;
        if (window.SgcOverlayManager?.open) {
            window.SgcOverlayManager.open(modal);
        } else {
            modal.hidden = false;
            modal.setAttribute("aria-hidden", "false");
        }
        return modal;
    };

    const closeCampoModal = (id) => {
        const modal = document.getElementById(id);
        if (!modal) return;
        if (window.SgcOverlayManager?.close) {
            window.SgcOverlayManager.close(modal);
        } else {
            modal.hidden = true;
            modal.setAttribute("aria-hidden", "true");
        }
    };

    const paymentMethodLabel = (method) =>
        ({
            pix: "PIX",
            transfer: "Transferência bancária",
            cash: "Dinheiro",
            check: "Cheque",
            card: "Cartão",
            other: "Outro",
        }[String(method || "").toLowerCase()] || method || "Não informado");

    function renderLifecycleStepper(process, docCount) {
        const isDraft = process.financial.status === "draft";
        const isPaid = process.financial.status === "paid";
        const isPartial = process.financial.status === "partially_paid";
        const authState = process.workflow.authorization.state;
        const buyerApplicable = process.workflow.authorization.access?.applicable !== false;
        const isAuthDone = authState === "authorized" || isPaid;
        const isAuthWarn = ["correction_requested", "invalidated"].includes(authState);
        const isAuthActive = authState === "sent";
        const net = Number(process.financial.net || 0);
        const rec = Number(process.financial.received || 0);
        const pct = net > 0 ? Math.min(100, Math.round((rec / net) * 100)) : 0;

        const steps = [
            {
                label: "1. Emissão",
                sub: isDraft ? "Em rascunho" : "Valores fechados",
                state: isDraft ? "active" : "done",
                icon: isDraft ? "ph-note-pencil" : "ph-check",
            },
            {
                label: "2. Notas e anexos",
                sub: docCount > 0 ? `${docCount} arquivo(s)` : "Nenhuma nota anexada",
                state: docCount > 0 ? "done" : isDraft ? "" : "active",
                icon: docCount > 0 ? "ph-check" : "ph-paperclip",
            },
            {
                label: "3. Comprador",
                sub: !buyerApplicable
                    ? "Não aplicável"
                    : isAuthDone
                    ? "Autorizado"
                    : authState === "correction_requested"
                    ? "Correção pedida"
                    : authState === "invalidated"
                    ? "Reenvio pendente"
                    : isAuthActive
                    ? "Aguardando análise"
                    : "Pronto p/ enviar",
                state: !buyerApplicable
                    ? "done"
                    : isAuthDone
                    ? "done"
                    : isAuthWarn
                    ? "warning"
                    : isAuthActive
                    ? "active"
                    : "",
                icon: !buyerApplicable || isAuthDone ? "ph-check" : isAuthWarn ? "ph-warning" : "ph-seal-check",
            },
            {
                label: "4. Recebimento",
                sub: isPaid ? "Total recebido" : isPartial ? `${pct}% recebido` : "Aguardando pagamento",
                state: isPaid ? "done" : isPartial ? "active" : "",
                icon: isPaid ? "ph-check" : "ph-wallet",
            },
        ];

        return `<div class="acc-lifecycle-stepper" role="list" aria-label="Etapas do faturamento">
            ${steps
                .map(
                    (step) => `<div class="acc-life-step ${step.state ? `is-${step.state}` : ""}" role="listitem">
                        <div class="acc-life-step-head">
                            <span class="acc-life-dot" aria-hidden="true">${phIcon(step.icon)}</span>
                            <strong>${esc(step.label)}</strong>
                        </div>
                        <small>${esc(step.sub)}</small>
                    </div>`
                )
                .join("")}
        </div>`;
    }

    async function initDossier(activeTab = 'overview') {
        const target = document.querySelector("[data-dossier]");

        if (!target) {
            return;
        }

        target.innerHTML = skeletons(7);

        try {
            const payload = await getJson(root.dataset.processDataUrl);

            const process = payload.process;

            const integrity = process.integrity;
            const netTotal = Number(process.financial.net || 0);
            const receivedTotal = Number(process.financial.received || 0);
            const remainingTotal = Number(process.financial.remaining || 0);
            const paidPct = netTotal > 0 ? Math.min(100, Math.round((receivedTotal / netTotal) * 100)) : 0;
            const buyerApplicable = process.workflow.authorization.access?.applicable !== false;
            const authState = process.workflow.authorization.state;
            const canOpenSendBuyer =
                root.dataset.canSendAuthorization === "1" &&
                buyerApplicable &&
                ["legacy_unsubmitted", "cancelled", "correction_requested", "invalidated"].includes(authState);
            const pdfHref = process.pdf_url || process.workflow.fiscal.billing_sheet_url || "";

            target.innerHTML = `
                <section class="acc-panel">
                    ${renderLifecycleStepper(process, payload.documents.length)}

                    <div class="acc-state-strip">
                        <div class="acc-state-item">
                            <span>
                                Processo
                            </span>

                            <strong>
                                ${esc(process.state.label)}
                            </strong>
                        </div>

                        <div class="acc-state-item">
                            <span>
                                Autorização
                            </span>

                            <strong>
                                ${esc(process.workflow.authorization.label)}
                            </strong>
                        </div>

                        <div class="acc-state-item">
                            <span>
                                Fiscal
                            </span>

                            <strong>
                                ${esc(process.workflow.fiscal.label)}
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
                            ${phIcon('ph-files')}
                            <span>Relatórios</span>
                        </button>
                        <button class="acc-tab" type="button"
                            data-tab="reconciliation"
                            data-tone="warning"
                            role="tab"
                            aria-selected="false"
                        >
                            ${phIcon('ph-scales')}
                            <span>Conferência ${payload.reconciliation ? `(${esc(payload.reconciliation.warning_count + payload.reconciliation.info_count)})` : ''}</span>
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
                                    ${esc(
                                        process.project?.title ||
                                            "Não identificado"
                                    )}
                                </strong>
                            </div>

                            <div class="acc-detail">
                                <span>
                                    Destinatário
                                </span>

                                <strong>
                                    ${esc(process.recipient.name)}
                                </strong>
                            </div>

                            <div class="acc-detail">
                                <span>
                                    Período
                                </span>

                                <strong>
                                    ${esc(process.period)}
                                </strong>
                            </div>

                            <div class="acc-detail">
                                <span>
                                    Valor bruto
                                </span>

                                <strong>
                                    ${money.format(
                                        process.financial.gross || 0
                                    )}
                                </strong>
                            </div>

                            <div class="acc-detail">
                                <span>
                                    Taxas
                                </span>

                                <strong>
                                    ${money.format(process.financial.fees || 0)}
                                </strong>
                            </div>

                            <div class="acc-detail">
                                <span>
                                    Valor líquido
                                </span>

                                <strong>
                                    ${money.format(process.financial.net || 0)}
                                </strong>
                            </div>

                            <div class="acc-detail">
                                <span>
                                    Distribuições
                                </span>

                                <strong>
                                    ${esc(process.summary.distributions)}
                                </strong>
                            </div>

                            <div class="acc-detail">
                                <span>
                                    Produtores
                                </span>

                                <strong>
                                    ${esc(process.summary.producers)}
                                </strong>
                            </div>

                            <div class="acc-detail">
                                <span>
                                    Produtos
                                </span>

                                <strong>
                                    ${esc(process.summary.products)}
                                </strong>
                            </div>

                            <div class="acc-detail">
                                <span>
                                    Unidades recebedoras
                                </span>

                                <strong>
                                    ${esc(process.summary.recipient_units)}
                                </strong>
                            </div>

                            <div class="acc-detail">
                                <span>
                                    Documentos de origem
                                </span>

                                <strong>
                                    ${esc(process.summary.source_receipts)}
                                </strong>
                            </div>
                        </div>
                    </div>

                    <div
                        class="acc-tab-panel"
                        data-panel="delivered"
                    >
                        ${renderConsolidatedLines(payload.consolidated_lines)}
                    </div>

                    <div
                        class="acc-tab-panel"
                        data-panel="distributions"
                    >
                        <div data-distributions-panel>
                            ${renderDistributions(payload.distributions)}
                        </div>
                    </div>

                    <div
                        class="acc-tab-panel"
                        data-panel="finance"
                    >
                        <div class="acc-progress">
                            <div class="acc-progress-meta">
                                <span>Progresso de recebimento</span>
                                <strong>${paidPct}% recebido</strong>
                            </div>
                            <div class="acc-progress-track">
                                <span class="acc-progress-fill" style="width:${paidPct}%"></span>
                            </div>
                        </div>

                        <div class="acc-detail-grid" style="margin-top:.8rem">
                            <div class="acc-detail">
                                <span>Total líquido</span>
                                <strong>${money.format(netTotal)}</strong>
                            </div>

                            <div class="acc-detail">
                                <span>Total recebido</span>
                                <strong>${money.format(receivedTotal)}</strong>
                            </div>

                            <div class="acc-detail">
                                <span>Saldo em aberto</span>
                                <strong>${money.format(remainingTotal)}</strong>
                            </div>

                            <div class="acc-detail">
                                <span>Situação financeira</span>
                                <strong>${esc(process.financial.status_label)}</strong>
                            </div>
                        </div>

                        ${
                            process.can_register_payment
                                ? `<div style="margin-top:.85rem">
                                    <button type="button" class="acc-button acc-button-primary" data-acc-open-payment>
                                        ${phIcon("ph-wallet")} Confirmar recebimento (${money.format(remainingTotal)})
                                    </button>
                                </div>`
                                : ""
                        }

                        <h3
                            class="acc-section-title"
                            style="margin-top:1rem"
                        >
                            Recebimentos confirmados
                        </h3>

                        <ul class="acc-simple-list">
                            ${
                                payload.payments.length
                                    ? payload.payments
                                          .map(
                                              (payment) => `
                                                <li class="acc-simple-item">
                                                    <strong>
                                                        ${money.format(payment.amount || 0)}
                                                        ·
                                                        ${esc(payment.date || "—")}
                                                    </strong>

                                                    <span>
                                                        ${esc(paymentMethodLabel(payment.method))}
                                                        ${payment.account ? ` · ${esc(payment.account)}` : ""}
                                                        ${payment.document ? ` · Doc.: ${esc(payment.document)}` : ""}
                                                    </span>
                                                </li>
                                            `
                                          )
                                          .join("")
                                    : `
                                        <li class="acc-simple-item">
                                            Nenhum recebimento registrado ainda.
                                        </li>
                                    `
                            }
                        </ul>
                    </div>

                    <div
                        class="acc-tab-panel"
                        data-panel="documents"
                    >
                        ${renderDocumentActions(process.document_actions)}
                        <div class="acc-documents-workspace">
                            <section
                                class="acc-subsection acc-subsection-fiscal"
                            >
                                <header class="acc-subsection-head">
                                    <div class="acc-subsection-title">
                                        <span
                                            class="acc-subsection-icon acc-subsection-icon-purple"
                                        >
                                            ${phIcon("ph-file-text")}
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
                                        ${copyButton(
                                            [
                                                `Projeto: ${
                                                    process.project?.title ||
                                                    "Não identificado"
                                                }`,

                                                `Destinatário: ${
                                                    process.recipient.name || ""
                                                }`,

                                                `Período: ${
                                                    process.period || ""
                                                }`,

                                                `Valor bruto: ${money.format(
                                                    process.financial.gross || 0
                                                )}`,

                                                `Taxas: ${money.format(
                                                    process.financial.fees || 0
                                                )}`,

                                                `Valor líquido: ${money.format(
                                                    process.financial.net || 0
                                                )}`,

                                                `Situação fiscal: ${
                                                    process.workflow.fiscal
                                                        .label || ""
                                                }`,

                                                `Documento esperado: ${
                                                    process.workflow.fiscal
                                                        .document_type ||
                                                    "Não configurado"
                                                }`,
                                            ].join("\n"),

                                            "Copiar dados"
                                        )}

                                        ${
                                            process.pdf_url || process.workflow.fiscal.billing_sheet_url
                                                ? `
                                                    <a
                                                        class="acc-button acc-button-primary"
                                                        data-sgc-pdf
                                                        title="Faturamento ${esc(process.number)}"
                                                        href="${esc(
                                                            process.pdf_url || process.workflow
                                                                .fiscal
                                                                .billing_sheet_url
                                                        )}"
                                                    >
                                                        ${phIcon("ph-printer")}

                                                        ${
                                                            process.financial.status === "draft"
                                                                ? "Imprimir prévia do faturamento"
                                                                : "Imprimir faturamento completo"
                                                        }
                                                    </a>
                                                `
                                                : process.workflow.fiscal
                                                      .settings_url
                                                ? `
                                                            <a
                                                                class="acc-button acc-button-primary"
                                                                href="${esc(
                                                                    process
                                                                        .workflow
                                                                        .fiscal
                                                                        .settings_url
                                                                )}"
                                                            >
                                                                ${phIcon(
                                                                    "ph-gear"
                                                                )}

                                                                Configurar folha
                                                            </a>
                                                        `
                                                : ""
                                        }
                                    </div>
                                </header>

                                <div class="acc-subsection-body">
                                    <div class="acc-metric-table">
                                        <div class="acc-metric-row">
                                            <span
                                                class="acc-metric-icon acc-tone-purple"
                                            >
                                                ${phIcon("ph-seal-check")}
                                            </span>

                                            <div class="acc-metric-copy">
                                                <span>
                                                    Situação fiscal
                                                </span>

                                                <strong>
                                                    ${esc(
                                                        process.workflow.fiscal
                                                            .label
                                                    )}
                                                </strong>
                                            </div>
                                        </div>

                                        <div class="acc-metric-row">
                                            <span
                                                class="acc-metric-icon acc-tone-blue"
                                            >
                                                ${phIcon("ph-file-search")}
                                            </span>

                                            <div class="acc-metric-copy">
                                                <span>
                                                    Documento esperado
                                                </span>

                                                <strong>
                                                    ${esc(
                                                        process.workflow.fiscal
                                                            .document_type ||
                                                            "Não configurado"
                                                    )}
                                                </strong>
                                            </div>
                                        </div>

                                        <div class="acc-metric-row">
                                            <span
                                                class="acc-metric-icon acc-tone-green"
                                            >
                                                ${phIcon(
                                                    "ph-currency-circle-dollar"
                                                )}
                                            </span>

                                            <div class="acc-metric-copy">
                                                <span>
                                                    Valor para emissão
                                                </span>

                                                <strong>
                                                    ${
                                                        process.workflow.fiscal
                                                            .expected_amount ==
                                                        null
                                                            ? "Não determinado"
                                                            : money.format(
                                                                  process
                                                                      .workflow
                                                                      .fiscal
                                                                      .expected_amount
                                                              )
                                                    }
                                                </strong>
                                            </div>
                                        </div>
                                    </div>

                                    ${
                                        process.workflow.fiscal.blocks?.length
                                            ? `
                                                <div class="acc-document-alerts">
                                                    ${process.workflow.fiscal.blocks
                                                        .map(
                                                            (block) => `
                                                                    <div class="acc-document-alert">
                                                                        <span>
                                                                            ${phIcon(
                                                                                "ph-warning-circle"
                                                                            )}
                                                                        </span>

                                                                        <div>
                                                                            <strong>
                                                                                Revisar antes de emitir
                                                                            </strong>

                                                                            <p>
                                                                                ${esc(
                                                                                    block.message
                                                                                )}
                                                                            </p>
                                                                        </div>
                                                                    </div>
                                                                `
                                                        )
                                                        .join("")}
                                                </div>
                                            `
                                            : ""
                                    }
                                </div>
                            </section>

                            ${
                                process.workflow.authorization.access
                                    ?.applicable === false &&
                                !payload.authorizations.length
                                    ? ""
                                    : `
                                        <section
                                            class="acc-subsection acc-subsection-authorization"
                                        >
                                            <header class="acc-subsection-head">
                                                <div class="acc-subsection-title">
                                                    <span
                                                        class="acc-subsection-icon acc-subsection-icon-blue"
                                                    >
                                                        ${phIcon(
                                                            "ph-seal-check"
                                                        )}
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

                                                ${
                                                    canOpenSendBuyer
                                                        ? `
                                                            <button
                                                                class="acc-button acc-button-primary"
                                                                type="button"
                                                                data-acc-open-send-buyer
                                                            >
                                                                ${phIcon("ph-paper-plane-tilt")}
                                                                ${authState === "legacy_unsubmitted" ? "Enviar para conferência" : "Reenviar nova versão"}
                                                            </button>
                                                        `
                                                        : ""
                                                }
                                            </header>

                                            <div class="acc-subsection-body">
                                                ${renderAuthorizationAccess(
                                                    process.workflow
                                                        .authorization
                                                )}

                                                <div
                                                    class="acc-action-feedback"
                                                    data-authorization-feedback
                                                    aria-live="polite"
                                                ></div>

                                                ${renderAuthorizations(
                                                    payload.authorizations
                                                )}
                                            </div>
                                        </section>
                                    `
                            }

                            <section
                                class="acc-subsection acc-subsection-source"
                            >
                                <header class="acc-subsection-head">
                                    <div class="acc-subsection-title">
                                        <span
                                            class="acc-subsection-icon acc-subsection-icon-violet"
                                        >
                                            ${phIcon("ph-receipt")}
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
                                        ${esc(
                                            process.summary.source_receipts || 0
                                        )}
                                    </span>
                                </header>

                                <div
                                    class="acc-subsection-body acc-subsection-body-flush"
                                >
                                    ${renderProducerReceipts(
                                        payload.producer_receipts
                                    )}
                                </div>
                            </section>
                        </div>
                    </div>

                    <div
                        class="acc-tab-panel"
                        data-panel="reports"
                    >
                        ${renderDossierReports(payload.report_exports)}
                    </div>
                    <div class="acc-tab-panel"
                        data-panel="reconciliation"
                    >
                        ${renderReconciliation(payload.reconciliation, process.edit_url)}
                    </div>
                    <div class="acc-tab-panel"
                        data-panel="timeline"
                    >
                        <ul class="acc-simple-list">
                            ${
                                payload.timeline.length
                                    ? payload.timeline
                                          .map(
                                              (event) => `
                                                <li class="acc-simple-item">
                                                    <strong>
                                                        ${esc(
                                                            event.description
                                                        )}
                                                    </strong>

                                                    <span>
                                                        ${esc(event.date)}
                                                        ·
                                                        ${esc(event.actor)}
                                                    </span>
                                                </li>
                                            `
                                          )
                                          .join("")
                                    : `
                                        <li class="acc-simple-item">
                                            Nenhum evento registrado.
                                        </li>
                                    `
                            }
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
                                    ${phIcon("ph-arrow-circle-right")}
                                </span>

                                <div>
                                    <h2>
                                        Próxima ação
                                    </h2>

                                    <p>
                                        ${esc(process.state.next_action)}
                                    </p>
                                </div>
                            </div>

                            ${badge(process.state.label, process.state.tone)}
                        </div>

                        <div
                            class="acc-action-box"
                            data-authorization-action
                        >
                            ${process.edit_url
                                ? `
                                        <a
                                            class="acc-button acc-button-primary"
                                            href="${esc(process.edit_url)}"
                                        >
                                            ${phIcon("ph-pencil-line")}
                                            Continuar e fechar faturamento
                                        </a>

                                        <span class="acc-muted">
                                            Revise as entregas e valores antes de liberar para o comprador.
                                        </span>
                                    `
                                : ""}

                            ${process.can_register_payment
                                ? `
                                        <button
                                            class="acc-button acc-button-primary"
                                            type="button"
                                            data-acc-open-payment
                                        >
                                            ${phIcon("ph-wallet")}
                                            Confirmar recebimento (${money.format(remainingTotal)})
                                        </button>
                                    `
                                : ""}

                            ${canOpenSendBuyer
                                ? `
                                        <button
                                            class="acc-button ${process.can_register_payment ? "" : "acc-button-primary"}"
                                            type="button"
                                            data-acc-open-send-buyer
                                        >
                                            ${phIcon("ph-paper-plane-tilt")}
                                            ${authState === "legacy_unsubmitted" ? "Enviar para conferência do comprador" : "Reenviar nova versão ao comprador"}
                                        </button>
                                    `
                                : ""}

                            ${process.reopen_url && integrity.snapshot_changed
                                ? `
                                    <button
                                        class="acc-button"
                                        type="button"
                                        data-reopen-billing
                                        data-url="${esc(process.reopen_url)}"
                                    >
                                        ${phIcon("ph-arrows-clockwise")}
                                        Reabrir e gerar nova versão
                                    </button>
                                `
                                : ""}

                            <div class="acc-action-group">
                                ${pdfHref
                                    ? `
                                        <a
                                            class="acc-button"
                                            data-sgc-pdf
                                            data-acc-pdf-link
                                            title="Faturamento ${esc(process.number)}"
                                            href="${esc(pdfHref)}"
                                        >
                                            ${phIcon("ph-printer")}
                                            ${process.financial.status === "draft" ? "Prévia do PDF" : "Imprimir PDF completo"}
                                        </a>
                                        <label class="acc-toggle-inline">
                                            <input type="checkbox" data-pdf-quantity-totals checked>
                                            <span>Somar quantidades no PDF</span>
                                        </label>
                                    `
                                    : ""}

                                ${process.member_receipts_url
                                    ? `
                                        <a class="acc-button" href="${esc(process.member_receipts_url)}">
                                            ${phIcon("ph-users-three")}
                                            Comprovantes dos membros
                                        </a>
                                    `
                                    : ""}

                                ${payload.can_manage_documents && payload.document_upload_url
                                    ? `
                                        <button type="button" class="acc-button" data-acc-focus-doc-upload>
                                            ${phIcon("ph-paperclip")}
                                            Anexar nota fiscal
                                        </button>
                                    `
                                    : ""}
                            </div>
                        </div>
                    </section>

                    <section class="acc-panel acc-side-panel">
                        <div class="acc-panel-head acc-panel-head-workspace">
                            <div class="acc-panel-title-workspace">
                                <span
                                    class="acc-panel-icon acc-panel-icon-amber"
                                >
                                    ${phIcon("ph-checks")}
                                </span>

                                <div>
                                    <h2>
                                        Conferência dos dados
                                    </h2>

                                    <p>
                                        ${
                                            integrity.critical_count
                                                ? `${esc(
                                                      integrity.critical_count
                                                  )} erro(s) de integridade`
                                                : integrity.preparation_count
                                                ? `${esc(
                                                      integrity.preparation_count
                                                  )} item(ns) a completar`
                                                : "Dados prontos para avançar"
                                        }
                                    </p>
                                </div>
                            </div>

                            ${badge(
                                integrity.critical_count
                                    ? "Corrigir erro"
                                    : integrity.preparation_count
                                    ? "Em preparação"
                                    : "Pronto",

                                integrity.critical_count
                                    ? "danger"
                                    : integrity.preparation_count
                                    ? "warning"
                                    : "success"
                            )}
                        </div>

                        <div class="acc-side-panel-body">
                            ${integrity.snapshot_changed
                                ? `
                                    <div class="acc-alert is-error acc-snapshot-warning">
                                        <strong>Comprovante desatualizado</strong>
                                        <span>
                                            ${esc(integrity.snapshot_changes?.added_ids?.length || 0)} adicionada(s) e
                                            ${esc(integrity.snapshot_changes?.removed_ids?.length || 0)} removida(s).
                                            É necessário revisar o faturamento e gerar uma nova versão.
                                        </span>
                                    </div>
                                `
                                : ""}
                            <ul class="acc-integrity-list">
                                ${
                                    integrity.issues.length
                                        ? integrity.issues
                                              .map(
                                                  (issue) => `
                                                    <li class="acc-integrity-item">
                                                        ${badge(
                                                            issue.severity ===
                                                                "critical"
                                                                ? "Erro"
                                                                : "Preparação",

                                                            issue.severity ===
                                                                "critical"
                                                                ? "danger"
                                                                : "warning"
                                                        )}

                                                        ${esc(issue.message)}
                                                    </li>
                                                `
                                              )
                                              .join("")
                                        : `
                                            <li class="acc-simple-item">
                                                Nenhuma pendência encontrada.
                                            </li>
                                        `
                                }
                            </ul>
                            ${
                                integrity.repair_url
                                    ? `
                                        <button class="acc-button" type="button" data-repair-integrity data-url="${esc(
                                            integrity.repair_url
                                        )}">
                                            ${phIcon("ph-wrench")}
                                            Corrigir vínculos automaticamente
                                        </button>
                                        <div class="acc-action-feedback" data-integrity-feedback aria-live="polite"></div>
                                    `
                                    : ""
                            }
                        </div>
                    </section>

                    <section class="acc-panel acc-side-panel">
                        <div class="acc-panel-head acc-panel-head-workspace">
                            <div class="acc-panel-title-workspace">
                                <span
                                    class="acc-panel-icon acc-panel-icon-purple"
                                >
                                    ${phIcon("ph-files")}
                                </span>

                                <div>
                                    <h2>
                                        Notas fiscais e documentos
                                    </h2>

                                    <p>
                                        ${esc(payload.documents.length)}
                                        arquivo(s) anexado(s)
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="acc-side-panel-body" style="display:grid;gap:.85rem">
                            <ul class="acc-simple-list acc-document-list">
                                ${
                                    payload.documents.length
                                        ? payload.documents
                                              .map(
                                                  (document) => `
                                                    <li
                                                        class="acc-simple-item acc-document-row"
                                                        style="display:grid;gap:.45rem;align-items:start"
                                                    >
                                                        <div style="display:flex;gap:.55rem;align-items:flex-start;min-width:0">
                                                            <span
                                                                class="acc-document-row-icon"
                                                            >
                                                                ${phIcon("ph-file")}
                                                            </span>

                                                            <div style="min-width:0;flex:1">
                                                                <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.35rem">
                                                                    <strong>
                                                                        ${esc(document.name)}
                                                                    </strong>
                                                                    <span class="acc-doc-origin ${document.origin === "buyer" ? "is-buyer" : "is-accounting"}">
                                                                        ${esc(document.origin_label || "Contabilidade")}
                                                                    </span>
                                                                </div>

                                                                <span>
                                                                    ${esc(document.category)}
                                                                    ·
                                                                    ${esc(document.size || "")}
                                                                    ·
                                                                    ${esc(document.date)}
                                                                </span>
                                                                ${
                                                                    document.notes
                                                                        ? `<small style="display:block;margin-top:.15rem;color:var(--acc-secondary)">${esc(document.notes)}</small>`
                                                                        : ""
                                                                }
                                                            </div>
                                                        </div>
                                                        <div style="display:flex;flex-wrap:wrap;gap:.35rem">
                                                            ${
                                                                document.is_pdf && document.preview_url
                                                                    ? `<a class="acc-button" style="min-height:32px;padding:0 .62rem;font-size:.76rem" data-sgc-pdf title="${esc(document.name)}" href="${esc(document.preview_url)}">${phIcon("ph-eye")} Visualizar</a>`
                                                                    : document.can_preview && document.preview_url
                                                                    ? `<button type="button" class="acc-button" style="min-height:32px;padding:0 .62rem;font-size:.76rem" data-acc-preview-doc="${esc(document.preview_url)}" data-acc-preview-download="${esc(document.download_url || document.preview_url)}" data-acc-preview-title="${esc(document.name)}" data-acc-preview-kind="${document.is_xml ? "xml" : "image"}">${phIcon("ph-eye")} Visualizar</button>`
                                                                    : ""
                                                            }
                                                            ${
                                                                document.download_url
                                                                    ? `<a class="acc-button" style="min-height:32px;padding:0 .62rem;font-size:.76rem" href="${esc(document.download_url)}">${phIcon("ph-download-simple")} Baixar</a>`
                                                                    : ""
                                                            }
                                                            ${
                                                                payload.can_manage_documents && document.delete_url
                                                                    ? `<button type="button" class="acc-button" style="min-height:32px;padding:0 .62rem;font-size:.76rem" data-delete-accounting-doc="${esc(document.delete_url)}">${phIcon("ph-trash")} Remover</button>`
                                                                    : ""
                                                            }
                                                        </div>
                                                    </li>
                                                `
                                              )
                                              .join("")
                                        : `
                                            <li class="acc-simple-item">
                                                Nenhuma nota fiscal ou documento anexado.
                                            </li>
                                        `
                                }
                            </ul>
                            ${
                                payload.can_manage_documents && payload.document_upload_url
                                    ? `
                                        <form data-accounting-doc-form action="${esc(payload.document_upload_url)}" style="display:grid;gap:.55rem;padding-top:.75rem;border-top:1px solid var(--acc-border)">
                                            <strong style="font-size:.84rem;display:flex;align-items:center;gap:.35rem">${phIcon("ph-cloud-arrow-up")} Anexar nota fiscal / documento</strong>
                                            <label class="acc-field" style="gap:.2rem">Tipo
                                                <select name="category" required>
                                                    <option value="nota_fiscal">Nota Fiscal</option>
                                                    <option value="comprovante">Comprovante</option>
                                                    <option value="relatorio">Relatório</option>
                                                    <option value="contrato">Contrato</option>
                                                    <option value="outro">Outro</option>
                                                </select>
                                            </label>
                                            <label class="acc-field" style="gap:.2rem">Identificação (opcional)
                                                <input type="text" name="name" maxlength="160" placeholder="Ex.: NF-e 001234">
                                            </label>
                                            <label class="acc-field" style="gap:.2rem">Arquivo (PDF, XML ou imagem · até 10 MB)
                                                <input type="file" name="file" accept=".pdf,.xml,.jpg,.jpeg,.png,.webp" required>
                                            </label>
                                            <label class="acc-field" style="gap:.2rem">Observação (opcional)
                                                <textarea name="notes" maxlength="500" rows="2" placeholder="Detalhes para a organização compradora..."></textarea>
                                            </label>
                                            ${
                                                process.recipient?.type === "organization" && process.financial?.status !== "draft"
                                                    ? `<label style="display:flex;align-items:center;gap:.4rem;font-size:.78rem"><input type="checkbox" name="notify_buyer" value="1" checked> Notificar organização compradora</label>`
                                                    : ""
                                            }
                                            <button type="submit" class="acc-button acc-button-primary">${phIcon("ph-paper-plane-tilt")} Anexar e disponibilizar</button>
                                            <div class="acc-action-feedback" data-accounting-doc-feedback aria-live="polite"></div>
                                        </form>
                                    `
                                    : ""
                            }
                        </div>
                    </section>

                    ${
                        Array.isArray(payload.buyer_conferences) && payload.buyer_conferences.length
                            ? `
                                <section class="acc-panel acc-side-panel">
                                    <div class="acc-panel-head acc-panel-head-workspace">
                                        <div class="acc-panel-title-workspace">
                                            <span class="acc-panel-icon acc-panel-icon-blue">
                                                ${phIcon("ph-clipboard-text")}
                                            </span>
                                            <div>
                                                <h2>Conferências e relatos do comprador</h2>
                                                <p>${esc(payload.buyer_conferences.length)} registro(s)</p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="acc-side-panel-body" style="display:grid;gap:.6rem">
                                        <ul class="acc-simple-list">
                                            ${payload.buyer_conferences.map((conf) => `
                                                <li class="acc-simple-item" style="display:grid;gap:.45rem">
                                                    <div style="display:flex;justify-content:space-between;gap:.4rem;align-items:flex-start;flex-wrap:wrap">
                                                        <strong>${esc(conf.kind_label)} · ${esc(conf.customer_name)}</strong>
                                                        ${badge(conf.status_label, conf.status_tone)}
                                                    </div>
                                                    <span>Por ${esc(conf.submitted_by_name)} · ${esc(conf.created_at || "")}${conf.delivery_date ? ` · Entrega: ${esc(conf.delivery_date)}` : ""}</span>
                                                    ${
                                                        Array.isArray(conf.items) && conf.items.length
                                                            ? `<div class="acc-conference-items">
                                                                <table>
                                                                    <thead><tr><th>Produto</th><th>Previsto</th><th>Recebido</th><th>Dif.</th></tr></thead>
                                                                    <tbody>
                                                                        ${conf.items.map((it) => {
                                                                            const diff = Number(it.difference || 0);
                                                                            const diffCls = diff > 0 ? "is-pos" : diff < 0 ? "is-neg" : "";
                                                                            return `<tr>
                                                                                <td>${esc(it.product_name || "Produto")}</td>
                                                                                <td>${esc(it.expected_quantity ?? 0)} ${esc(it.unit || "")}</td>
                                                                                <td><strong>${esc(it.received_quantity ?? 0)} ${esc(it.unit || "")}</strong></td>
                                                                                <td class="${diffCls}">${diff > 0 ? "+" : ""}${esc(diff)}</td>
                                                                            </tr>`;
                                                                        }).join("")}
                                                                    </tbody>
                                                                </table>
                                                            </div>`
                                                            : ""
                                                    }
                                                    ${conf.notes ? `<small style="color:var(--acc-text)"><strong>Obs.:</strong> ${esc(conf.notes)}</small>` : ""}
                                                    ${conf.review_notes ? `<small style="color:var(--acc-secondary)"><strong>Retorno:</strong> ${esc(conf.review_notes)}</small>` : ""}
                                                    ${
                                                        conf.can_review && conf.review_post_url
                                                            ? `<form class="acc-conference-review-form" data-acc-conference-review="${esc(conf.review_post_url)}">
                                                                <textarea name="review_notes" rows="2" maxlength="1500" placeholder="Escreva um retorno para a organização compradora (opcional)..."></textarea>
                                                                <div style="display:flex;flex-wrap:wrap;gap:.35rem">
                                                                    <button type="button" class="acc-button acc-button-primary" style="min-height:30px;padding:0 .6rem;font-size:.74rem" data-decision="approved">${phIcon("ph-check")} Aprovar</button>
                                                                    <button type="button" class="acc-button" style="min-height:30px;padding:0 .6rem;font-size:.74rem" data-decision="acknowledged">${phIcon("ph-eye")} Dar ciência</button>
                                                                    <button type="button" class="acc-button" style="min-height:30px;padding:0 .6rem;font-size:.74rem" data-decision="rejected">${phIcon("ph-x")} Recusar</button>
                                                                </div>
                                                                <div class="acc-action-feedback" data-conf-feedback aria-live="polite"></div>
                                                            </form>`
                                                            : conf.review_url
                                                            ? `<a class="acc-button" style="min-height:30px;padding:0 .55rem;font-size:.74rem;width:fit-content" href="${esc(conf.review_url)}">${phIcon("ph-arrow-right")} Ver fila de conferências</a>`
                                                            : ""
                                                    }
                                                </li>
                                            `).join("")}
                                        </ul>
                                    </div>
                                </section>
                            `
                            : ""
                    }
                </aside>
            `;

            target.querySelectorAll("[data-tab]").forEach((button) =>
                button.addEventListener("click", () => {
                    target.querySelectorAll("[data-tab]").forEach((tab) => {
                        const active = tab === button;

                        tab.classList.toggle("is-active", active);

                        tab.setAttribute(
                            "aria-selected",
                            active ? "true" : "false"
                        );

                        if (active) {
                            tab.setAttribute("aria-current", "page");
                        } else {
                            tab.removeAttribute("aria-current");
                        }
                    });

                    target.querySelectorAll("[data-panel]").forEach((panel) =>
                        panel.classList.toggle(
                            "is-active",

                            panel.dataset.panel === button.dataset.tab
                        )
                    );

                    if (window.innerWidth < 760) {
                        button.scrollIntoView({
                            behavior: "smooth",

                            inline: "center",

                            block: "nearest",
                        });
                    }
                })
            );

            if (activeTab !== 'overview') target.querySelector(`[data-tab="${activeTab}"]`)?.click();
            const reportExports = target.querySelector('[data-report-exports]');
            reportExports?.addEventListener('change', () => updateDossierReportLinks(reportExports));
            // Capture before the shared mobile/PWA PDF handler reads the URL.
            ['click', 'auxclick', 'contextmenu'].forEach(type => reportExports?.addEventListener(type, prepareDossierReportOpen, true));
            target.querySelector('[data-export-reconciliation]')?.addEventListener('click', () => exportReconciliation(payload.reconciliation, process.number));
            target.querySelector('[data-recheck-documents]')?.addEventListener('click', () => initDossier('reconciliation'));

            const docUploadForm = target.querySelector("[data-accounting-doc-form]");
            docUploadForm?.addEventListener("submit", async (event) => {
                event.preventDefault();
                const button = docUploadForm.querySelector('button[type="submit"]');
                const feedback = docUploadForm.querySelector("[data-accounting-doc-feedback]");
                const token = document.querySelector('meta[name="csrf-token"]')?.content || "";
                button.disabled = true;
                if (feedback) {
                    feedback.classList.remove("is-error");
                    feedback.textContent = "Enviando documento...";
                }
                try {
                    const response = await fetch(docUploadForm.action, {
                        method: "POST",
                        headers: {
                            Accept: "application/json",
                            "X-Requested-With": "XMLHttpRequest",
                            "X-CSRF-TOKEN": token,
                        },
                        credentials: "same-origin",
                        cache: "no-store",
                        body: new FormData(docUploadForm),
                    });
                    const result = await response.json().catch(() => ({}));
                    if (!response.ok) {
                        throw new Error(result.message || "Não foi possível anexar o documento.");
                    }
                    if (feedback) feedback.textContent = result.message || "Documento anexado.";
                    await initDossier();
                } catch (error) {
                    if (feedback) {
                        feedback.textContent = error.message;
                        feedback.classList.add("is-error");
                    }
                    button.disabled = false;
                }
            });

            target.querySelectorAll("[data-delete-accounting-doc]").forEach((button) => {
                button.addEventListener("click", async () => {
                    if (!window.confirm("Remover este documento do faturamento?")) return;
                    const token = document.querySelector('meta[name="csrf-token"]')?.content || "";
                    button.disabled = true;
                    try {
                        const response = await fetch(button.dataset.deleteAccountingDoc, {
                            method: "DELETE",
                            headers: {
                                Accept: "application/json",
                                "X-Requested-With": "XMLHttpRequest",
                                "X-CSRF-TOKEN": token,
                            },
                            credentials: "same-origin",
                            cache: "no-store",
                        });
                        const result = await response.json().catch(() => ({}));
                        if (!response.ok) {
                            throw new Error(result.message || "Não foi possível remover o documento.");
                        }
                        await initDossier();
                    } catch (error) {
                        window.alert(error.message);
                        button.disabled = false;
                    }
                });
            });

            const accessForm = target.querySelector("[data-access-form]");

            accessForm?.addEventListener("submit", async (event) => {
                event.preventDefault();

                const button = accessForm.querySelector(
                    'button[type="submit"]'
                );

                const feedback = accessForm.querySelector(
                    "[data-access-feedback]"
                );

                button.disabled = true;

                feedback.textContent = "Salvando...";

                try {
                    const result = await postJson(
                        root.dataset.authorizationAccessUrl,

                        Object.fromEntries(new FormData(accessForm).entries())
                    );

                    feedback.textContent = result.message;

                    await initDossier();
                } catch (error) {
                    feedback.textContent = error.message;

                    feedback.classList.add("is-error");

                    button.disabled = false;
                }
            });

            const sendButton = target.querySelector(
                "[data-send-authorization]"
            );

            // Toggle inline "Somar quantidades no PDF"
            const qtyToggle = target.querySelector("[data-pdf-quantity-totals]");
            const applyQtyToggle = () => {
                if (!qtyToggle) return;
                target.querySelectorAll("[data-acc-pdf-link]").forEach((link) => {
                    try {
                        const url = new URL(link.href, window.location.href);
                        url.searchParams.set("quantity_totals", qtyToggle.checked ? "1" : "0");
                        link.href = url.href;
                    } catch {}
                });
            };
            qtyToggle?.addEventListener("change", applyQtyToggle);
            applyQtyToggle();

            // Atalho "Anexar nota fiscal" rola até o formulário e foca o input
            target.querySelector("[data-acc-focus-doc-upload]")?.addEventListener("click", () => {
                const form = target.querySelector("[data-accounting-doc-form]");
                if (!form) return;
                form.scrollIntoView({ behavior: "smooth", block: "center" });
                form.querySelector('select[name="category"], input[type="file"]')?.focus({ preventScroll: true });
            });

            // Visualizador de imagem e XML anexados
            target.querySelectorAll("[data-acc-preview-doc]").forEach((btn) => {
                btn.addEventListener("click", async () => {
                    const modal = openCampoModal("acc-attachment-preview-modal");
                    if (!modal) return;
                    const body = modal.querySelector("[data-acc-preview-body]");
                    const dl = modal.querySelector("[data-acc-preview-download]");
                    const title = modal.querySelector(".campo-modal-title");
                    if (title) title.textContent = btn.dataset.accPreviewTitle || "Visualizar anexo";
                    if (dl) dl.href = btn.dataset.accPreviewDownload || btn.dataset.accPreviewDoc;
                    if (!body) return;
                    const url = btn.dataset.accPreviewDoc;
                    if (btn.dataset.accPreviewKind === "xml") {
                        body.innerHTML = `<p class="acc-muted">Carregando conteúdo XML...</p>`;
                        try {
                            const res = await fetch(url, { credentials: "same-origin", cache: "no-store" });
                            if (!res.ok) throw new Error("Não foi possível carregar o XML.");
                            const text = await res.text();
                            body.innerHTML = `<pre class="acc-preview-xml">${esc(text)}</pre>`;
                        } catch (err) {
                            body.innerHTML = `<p class="acc-error">${esc(err.message)}</p>`;
                        }
                    } else {
                        body.innerHTML = `<img src="${esc(url)}" alt="${esc(btn.dataset.accPreviewTitle || "Anexo")}" class="acc-preview-img">`;
                    }
                });
            });

            // Modal: Confirmar recebimento
            const payModal = document.getElementById("acc-payment-modal");
            const payForm = payModal?.querySelector("[data-acc-payment-form]");
            const payFeedback = payModal?.querySelector("[data-payment-feedback]");
            const paySummary = payModal?.querySelector("[data-acc-pay-summary]");
            const bankSelect = payModal?.querySelector("[data-acc-bank-accounts]");
            let currentPayOpKey = "";

            target.querySelectorAll("[data-acc-open-payment]").forEach((btn) => {
                btn.addEventListener("click", () => {
                    if (!payForm) return;
                    currentPayOpKey = uuid();
                    if (payFeedback) {
                        payFeedback.textContent = "";
                        payFeedback.classList.remove("is-error");
                    }
                    if (paySummary) {
                        paySummary.innerHTML = `
                            <div><span>Líquido</span><strong>${money.format(netTotal)}</strong></div>
                            <div><span>Recebido</span><strong>${money.format(receivedTotal)}</strong></div>
                            <div><span>Em aberto</span><strong>${money.format(remainingTotal)}</strong></div>
                        `;
                    }
                    const amountInput = payForm.querySelector('input[name="amount"]');
                    if (amountInput) {
                        amountInput.value = remainingTotal.toFixed(2);
                        amountInput.max = remainingTotal.toFixed(2);
                    }
                    if (bankSelect) {
                        const accounts = Array.isArray(payload.bank_accounts) ? payload.bank_accounts : [];
                        bankSelect.innerHTML = `<option value="">Não especificada</option>` +
                            accounts.map((acc) => `<option value="${esc(acc.id)}">${esc(acc.name)}</option>`).join("");
                        if (process.default_bank_account_id) {
                            bankSelect.value = String(process.default_bank_account_id);
                        }
                    }
                    openCampoModal("acc-payment-modal");
                });
            });

            if (payModal && !payModal.dataset.bound) {
                payModal.dataset.bound = "1";
                payModal.querySelectorAll("[data-acc-pay-fill]").forEach((fillBtn) => {
                    fillBtn.addEventListener("click", () => {
                        const input = payForm?.querySelector('input[name="amount"]');
                        if (!input) return;
                        const max = Number(input.dataset.remaining || input.max || 0);
                        input.value = (fillBtn.dataset.accPayFill === "half" ? max / 2 : max).toFixed(2);
                    });
                });
                payForm?.addEventListener("submit", async (event) => {
                    event.preventDefault();
                    const submitBtn = payModal.querySelector("[data-acc-payment-submit]");
                    const url = payForm.dataset.paymentUrl;
                    if (!url) return;
                    if (submitBtn) submitBtn.disabled = true;
                    if (payFeedback) {
                        payFeedback.classList.remove("is-error");
                        payFeedback.textContent = "Confirmando recebimento...";
                    }
                    try {
                        const data = Object.fromEntries(new FormData(payForm).entries());
                        if (!data.bank_account_id) delete data.bank_account_id;
                        data.operation_key = currentPayOpKey || uuid();
                        const result = await postJson(url, data);
                        closeCampoModal("acc-payment-modal");
                        payForm.reset();
                        await initDossier("finance");
                        if (result.message) {
                            const toastTarget = target.querySelector("[data-payment-feedback]");
                            if (toastTarget) toastTarget.textContent = result.message;
                        }
                    } catch (error) {
                        if (payFeedback) {
                            payFeedback.textContent = error.message;
                            payFeedback.classList.add("is-error");
                        }
                    } finally {
                        if (submitBtn) submitBtn.disabled = false;
                    }
                });
            }
            if (payForm) {
                payForm.dataset.paymentUrl = process.payment_url || "";
                const amountInput = payForm.querySelector('input[name="amount"]');
                if (amountInput) amountInput.dataset.remaining = String(remainingTotal.toFixed(2));
            }

            // Modal: Enviar para conferência do comprador
            const sendModal = document.getElementById("acc-send-buyer-modal");
            const sendBody = sendModal?.querySelector("[data-acc-send-buyer-body]");
            const sendFeedback = sendModal?.querySelector("[data-acc-send-buyer-feedback]");
            const sendConfirmBtn = sendModal?.querySelector("[data-acc-confirm-send-buyer]");

            target.querySelectorAll("[data-acc-open-send-buyer]").forEach((btn) => {
                btn.addEventListener("click", () => {
                    if (!sendBody) return;
                    const authAccess = process.workflow.authorization.access || {};
                    const emails = Array.isArray(authAccess.emails) ? authAccess.emails : [];
                    if (sendFeedback) {
                        sendFeedback.textContent = "";
                        sendFeedback.classList.remove("is-error");
                    }
                    sendBody.innerHTML = `
                        <div class="acc-pay-summary">
                            <div><span>Comprador</span><strong>${esc(process.recipient.name)}</strong></div>
                            <div><span>Valor líquido</span><strong>${money.format(netTotal)}</strong></div>
                            <div><span>Entregas / Anexos</span><strong>${esc(process.summary.distributions)} dist. · ${esc(payload.documents.length)} doc.</strong></div>
                        </div>
                        ${
                            payload.documents.length === 0
                                ? `<div class="acc-alert" role="status"><span>Dica: nenhuma nota fiscal está anexada ainda. Você pode enviar agora e anexar depois, se preferir.</span></div>`
                                : ""
                        }
                        <div>
                            <strong style="font-size:.82rem">Destinatários autorizados no Portal de Compras</strong>
                            ${
                                emails.length
                                    ? `<ul class="acc-simple-list" style="margin-top:.35rem">${emails.map((item) => `<li class="acc-simple-item"><strong>${esc(item.email || item)}</strong></li>`).join("")}</ul>`
                                    : `<p class="acc-muted" style="margin:.35rem 0 0">Nenhum e-mail autorizado cadastrado ainda. Configure na aba <strong>Documentos</strong> antes de enviar.</p>`
                            }
                        </div>
                    `;
                    openCampoModal("acc-send-buyer-modal");
                });
            });

            if (sendConfirmBtn && !sendConfirmBtn.dataset.bound) {
                sendConfirmBtn.dataset.bound = "1";
                sendConfirmBtn.addEventListener("click", async () => {
                    sendConfirmBtn.disabled = true;
                    if (sendFeedback) {
                        sendFeedback.classList.remove("is-error");
                        sendFeedback.textContent = "Enviando para o Portal de Compras...";
                    }
                    try {
                        await postJson(root.dataset.authorizationSendUrl, { operation_key: uuid() });
                        closeCampoModal("acc-send-buyer-modal");
                        await initDossier("documents");
                    } catch (error) {
                        if (sendFeedback) {
                            sendFeedback.textContent = error.message;
                            sendFeedback.classList.add("is-error");
                        }
                    } finally {
                        sendConfirmBtn.disabled = false;
                    }
                });
            }

            // Revisão inline de conferências/relatos do comprador
            target.querySelectorAll("[data-acc-conference-review]").forEach((form) => {
                form.querySelectorAll("[data-decision]").forEach((btn) => {
                    btn.addEventListener("click", async () => {
                        const feedback = form.querySelector("[data-conf-feedback]");
                        const notes = form.querySelector('textarea[name="review_notes"]')?.value || "";
                        form.querySelectorAll("button").forEach((b) => (b.disabled = true));
                        if (feedback) {
                            feedback.classList.remove("is-error");
                            feedback.textContent = "Registrando retorno...";
                        }
                        try {
                            await postJson(form.dataset.accConferenceReview, {
                                decision: btn.dataset.decision,
                                review_notes: notes,
                            });
                            await initDossier(activeTab);
                        } catch (error) {
                            if (feedback) {
                                feedback.textContent = error.message;
                                feedback.classList.add("is-error");
                            }
                            form.querySelectorAll("button").forEach((b) => (b.disabled = false));
                        }
                    });
                });
            });

            const repairButton = target.querySelector("[data-repair-integrity]");

            const reopenButton = target.querySelector("[data-reopen-billing]");

            reopenButton?.addEventListener("click", async () => {
                if (!window.confirm(
                    "Reabrir este faturamento com as distribuições atualmente vinculadas? A versão anterior continuará preservada no histórico."
                )) {
                    return;
                }

                reopenButton.disabled = true;
                try {
                    const result = await postJson(reopenButton.dataset.url, {});
                    if (result.redirect_url) {
                        window.location.assign(result.redirect_url);
                        return;
                    }
                    await initDossier();
                } catch (error) {
                    window.alert(error.message);
                    reopenButton.disabled = false;
                }
            });

            repairButton?.addEventListener("click", async () => {
                const feedback = target.querySelector("[data-integrity-feedback]");

                repairButton.disabled = true;
                feedback.textContent = "Verificando e corrigindo vínculos...";

                try {
                    const result = await postJson(repairButton.dataset.url, {});

                    feedback.textContent = result.message;
                    await initDossier();
                } catch (error) {
                    feedback.textContent = error.message;
                    feedback.classList.add("is-error");
                    repairButton.disabled = false;
                }
            });

            sendButton?.addEventListener("click", async () => {
                if (
                    !window.confirm(
                        `Enviar esta cobrança para autorização?\n\nValor: ${money.format(
                            process.financial.net || 0
                        )}\nPeríodo: ${process.period}`
                    )
                ) {
                    return;
                }

                const feedback = target.querySelector(
                    "[data-authorization-feedback]"
                );

                sendButton.disabled = true;

                feedback.textContent = "Enviando...";

                try {
                    await postJson(
                        root.dataset.authorizationSendUrl,

                        {
                            operation_key: crypto.randomUUID(),
                        }
                    );

                    feedback.textContent = "Cobrança enviada.";

                    await initDossier();
                } catch (error) {
                    feedback.textContent = error.message;

                    feedback.classList.add("is-error");

                    sendButton.disabled = false;
                }
            });

            const bindDistributionPagination = () =>
                target.querySelectorAll("[data-dist-page]").forEach((button) =>
                    button.addEventListener("click", async () => {
                        const panel = target.querySelector(
                            "[data-distributions-panel]"
                        );

                        if (!panel) {
                            return;
                        }

                        panel.innerHTML = skeletons(3);

                        try {
                            const pagePayload = await getJson(
                                filtersUrl(
                                    root.dataset.processDataUrl,

                                    {
                                        distributions_page:
                                            button.dataset.distPage,
                                    }
                                )
                            );

                            panel.innerHTML = renderDistributions(
                                pagePayload.distributions
                            );

                            bindDistributionPagination();
                        } catch (error) {
                            showError(panel, error);
                        }
                    })
                );

            bindDistributionPagination();

            const bindProducerPagination = () =>
                target
                    .querySelectorAll("[data-producer-page]")
                    .forEach((button) =>
                        button.addEventListener("click", async () => {
                            const panel = target.querySelector(
                                '[data-panel="documents"]'
                            );

                            const sourceBody = panel?.querySelector(
                                ".acc-subsection-source .acc-subsection-body"
                            );

                            if (!sourceBody) {
                                return;
                            }

                            sourceBody.innerHTML = skeletons(3);

                            try {
                                const pagePayload = await getJson(
                                    filtersUrl(
                                        root.dataset.processDataUrl,

                                        {
                                            producer_receipts_page:
                                                button.dataset.producerPage,
                                        }
                                    )
                                );

                                sourceBody.innerHTML = renderProducerReceipts(
                                    pagePayload.producer_receipts
                                );

                                bindProducerPagination();
                                bindRelatedReceipts();
                            } catch (error) {
                                showError(sourceBody, error);
                            }
                        })
                    );

            const bindRelatedReceipts = () =>
                target
                    .querySelectorAll("[data-related-detail]")
                    .forEach((button) =>
                        button.addEventListener("click", () =>
                            openRelatedReceipt(
                                button.dataset.relatedDetail,

                                button.dataset.relatedTitle
                            )
                        )
                    );

            bindProducerPagination();
            bindRelatedReceipts();
        } catch (error) {
            showError(target, error);
        }
    }

    /* =========================================================
       SOURCE RECEIPT DETAIL
       ========================================================= */

    function renderSourceReceiptDetail(payload) {
        const receipt = payload.receipt;
        const rows = payload.distributions || [];
        const processes = new Map((payload.processes || []).map(process => [Number(process.id), process]));
        const currentBillingId = Number(root.dataset.receiptId || 0);
        const quantities = new Map();
        rows.forEach(row => quantities.set(row.unit || 'un',
            (quantities.get(row.unit || 'un') || 0) + Math.round(Number(row.quantity || 0) * 10000)));
        const sum = key => rows.reduce((total, row) => total + Math.round(Number(row[key] || 0) * 10000), 0) / 10000;
        const quantityLabel = [...quantities].map(([unit, amount]) => `${quantity.format(amount / 10000)} ${esc(unit)}`).join(' · ') || '—';
        return `
            <section class="acc-source-detail" data-source-detail>
                ${renderDocumentActions(receipt.document_actions)}
                <div class="acc-detail-grid acc-receipt-summary">
                    <div class="acc-detail"><span>Produtor</span><strong>${esc(receipt.member)}</strong></div>
                    <div class="acc-detail"><span>Comprovante</span><strong>${esc(receipt.number)}</strong><small>${esc(receipt.status_label)}</small></div>
                    <div class="acc-detail"><span>Emissão / projeto</span><strong>${esc(receipt.issued_at || '—')}</strong><small>${esc(receipt.project)}</small></div>
                </div>
                <div class="acc-source-totals">
                    <div><span>Distribuições</span><strong>${rows.length}</strong></div>
                    <div><span>Quantidade entregue</span><strong>${quantityLabel}</strong></div>
                    <div><span>Bruto das distribuições</span><strong>${money.format(sum('gross'))}</strong></div>
                    <div><span>Taxas das distribuições</span><strong>${money.format(sum('fees'))}</strong></div>
                    <div><span>Líquido das distribuições</span><strong>${money.format(sum('net'))}</strong></div>
                    <div><span>Valor do comprovante</span><strong>${money.format(receipt.total_net || 0)}</strong></div>
                </div>
                <div class="acc-source-tools">
                    <label class="acc-field"><span>Buscar distribuição</span><input class="acc-input" type="search" data-source-search placeholder="Produto, cliente, data, ID ou observação"></label>
                    <label class="acc-field"><span>Faturamento</span><select class="acc-input" data-source-coverage>
                        <option value="all">Todas as distribuições</option>
                        ${currentBillingId ? '<option value="current">Neste faturamento</option>' : ''}
                        <option value="draft">Em faturamento rascunho</option>
                        <option value="without">Sem faturamento identificado</option>
                    </select></label>
                </div>
                <div class="acc-source-list">
                    ${rows.length ? rows.map(row => {
                        const references = row.billing_references || (processes.has(Number(row.billing_receipt_id))
                            ? [{ ...processes.get(Number(row.billing_receipt_id)), source: 'linked' }] : []);
                        const inCurrent = references.some(reference => Number(reference.id) === currentBillingId && reference.source !== 'snapshot');
                        const sourceSearch = [row.id, row.product, row.customer, row.date, row.notes, ...references.map(reference => reference.number)].join(' ').toLocaleLowerCase('pt-BR');
                        return `<article class="acc-source-distribution" data-source-distribution
                            data-search="${esc(sourceSearch)}" data-current="${inCurrent ? '1' : '0'}"
                            data-draft="${references.some(reference => reference.source === 'draft') ? '1' : '0'}"
                            data-without="${!references.length && !row.billing_restricted && !row.billing_receipt_id ? '1' : '0'}"
                            data-gross="${Number(row.gross || 0)}">
                            <header><div><small>Distribuição #${esc(row.id)} · ${esc(row.date || 'Sem data')}</small><h4>${esc(row.product)}</h4><p>${esc(row.customer)}</p></div>
                                <div class="acc-source-badges">${badge(row.status || 'Não informada', 'neutral')}
                                ${inCurrent ? badge('Neste faturamento', 'info') : ''}
                                ${row.paid ? badge('Paga ao membro', 'success') : ''}</div></header>
                            <div class="acc-source-values">
                                <div><span>Quantidade</span><strong>${quantity.format(row.quantity || 0)} ${esc(row.unit)}</strong></div>
                                <div><span>Preço unitário</span><strong>${money.format(row.unit_price || 0)}</strong></div>
                                <div><span>Valor bruto</span><strong>${money.format(row.gross || 0)}</strong></div>
                                <div><span>Taxas</span><strong>${money.format(row.fees || 0)}</strong></div>
                                <div class="is-net"><span>Valor líquido</span><strong>${money.format(row.net || 0)}</strong></div>
                            </div>
                            <div class="acc-source-links">
                                <div><span>Comprovante do membro</span><strong>${esc(receipt.number)}</strong><small>${esc(receipt.status_label)}</small></div>
                                <div><span>Faturamento do cliente</span>
                                    ${references.map(reference => `<div class="acc-source-billing" data-source="${esc(reference.source)}">
                                        <a class="acc-link" href="${esc(reference.url)}">Folha ${esc(reference.number)}</a>
                                        <small>${reference.source === 'snapshot' ? 'Referência histórica · sem vínculo atual' : reference.source === 'draft' ? 'Rascunho · seleção salva' : esc(reference.status)}</small>
                                    </div>`).join('') || '<strong>' + (row.billing_restricted || row.billing_receipt_id ? 'Faturamento com acesso restrito' : 'Sem faturamento identificado') + '</strong>'}
                                </div>
                            </div>
                            ${row.parent ? `<div class="acc-source-parent">Entrega de origem #${esc(row.parent.id)} · ${esc(row.parent.date || 'Sem data')} · Quantidade recebida: ${quantity.format(row.parent.quantity || 0)} ${esc(row.unit)}</div>` : ''}
                            ${row.notes ? `<details class="acc-source-notes"><summary>Observações da entrega</summary><p>${esc(row.notes)}</p></details>` : ''}
                        </article>`;
                    }).join('') : '<div class="acc-empty">Este comprovante não possui distribuições vinculadas.</div>'}
                </div>
                <p class="acc-muted" data-source-visible-summary>${rows.length} distribuição(ões) · Bruto ${money.format(sum('gross'))}</p>
            </section>
        `;
    }

    function filterSourceReceiptDetails(target) {
        const detail = target.closest('[data-source-detail]');
        if (!detail) return;
        const term = detail.querySelector('[data-source-search]').value.trim().toLocaleLowerCase('pt-BR');
        const coverage = detail.querySelector('[data-source-coverage]').value;
        const cards = [...detail.querySelectorAll('[data-source-distribution]')];
        const visible = cards.filter(card => {
            card.hidden = !card.dataset.search.includes(term) || (coverage !== 'all' && card.dataset[coverage] !== '1');
            return !card.hidden;
        });
        const gross = visible.reduce((total, card) => total + Math.round(Number(card.dataset.gross || 0) * 10000), 0) / 10000;
        detail.querySelector('[data-source-visible-summary]').textContent =
            `${visible.length} de ${cards.length} distribuição(ões) · Bruto ${money.format(gross)}`;
    }

    document.addEventListener('input', event => {
        if (event.target.matches('[data-source-search]')) filterSourceReceiptDetails(event.target);
    });
    document.addEventListener('change', event => {
        if (event.target.matches('[data-source-coverage]')) filterSourceReceiptDetails(event.target);
    });

    /* =========================================================
       SOURCE RECEIPTS PAGE
       ========================================================= */

    function sourceReceiptCard(receipt) {
        return `
            <article class="acc-receipt-card">
                <div class="acc-receipt-card-main">
                    <div>
                        <button
                            class="acc-link acc-link-button"
                            type="button"
                            data-source-receipt="${esc(receipt.id)}"
                            data-detail-url="${esc(receipt.detail_url)}"
                        >
                            ${esc(receipt.number)}
                        </button>

                        <div class="acc-muted">
                            ${esc(receipt.member)}
                            ·
                            ${esc(receipt.project)}
                        </div>
                    </div>

                    ${badge(
                        receipt.status_label,

                        receipt.status === "paid"
                            ? "success"
                            : receipt.status === "obsolete"
                            ? "danger"
                            : "warning"
                    )}
                </div>

                <div class="acc-receipt-meta">
                    <span>
                        Emissão

                        <strong>
                            ${esc(receipt.issued_at || "—")}
                        </strong>
                    </span>

                    <span>
                        Distribuições

                        <strong>
                            ${esc(receipt.distribution_count)}
                        </strong>
                    </span>

                    <span>
                        Valor do comprovante

                        <strong>
                            ${money.format(receipt.total_net || 0)}
                        </strong>
                    </span>

                    <span>
                        Referência QR

                        <strong>
                            ${esc(receipt.reference_code || "Não gerada")}
                        </strong>
                    </span>
                </div>

                <div class="acc-receipt-actions">
                    ${renderDocumentActions(receipt.document_actions)}
                    <button
                        class="acc-button"
                        type="button"
                        data-source-receipt="${esc(receipt.id)}"
                        data-detail-url="${esc(receipt.detail_url)}"
                    >
                        ${phIcon("ph-tree-structure")}

                        Ver entregas
                    </button>

                    ${
                        receipt.reprint_url
                            ? `
                                <a
                                    class="acc-button"
                                    href="${esc(receipt.reprint_url)}"
                                    target="_blank"
                                    rel="noopener"
                                >
                                    ${phIcon("ph-file-text")}

                                    Abrir comprovante
                                </a>
                            `
                            : ""
                    }
                </div>
            </article>
        `;
    }

    async function initSourceReceipts() {
        const form = document.querySelector("[data-source-receipt-filters]");

        if (!form) {
            return;
        }

        const results = document.querySelector("[data-source-receipt-results]");

        const pagination = document.querySelector(
            "[data-source-receipt-pagination]"
        );

        const projectSelect = form.elements.project;

        const qrDialog = document.querySelector("[data-qr-dialog]");

        const receiptDialog = document.querySelector("[data-receipt-dialog]");

        const detail = document.querySelector("[data-receipt-detail]");

        const title = document.querySelector("[data-receipt-title]");

        const video = document.querySelector("[data-scanner-video]");

        const scannerError = document.querySelector("[data-scanner-error]");

        let scannerSession = null;

        let optionsLoaded = false;

        let controller = null;

        const stopScanner = () => {
            scannerSession?.stop?.();

            scannerSession = null;
            if (video) {
                video.srcObject = null;
            }
        };

        const searchCode = (code) => {
            form.elements.search.value = String(code || "").trim();

            stopScanner();

            qrDialog?.close();

            load(1);
        };

        async function openDetail(url, receiptNumber = "Comprovante") {
            if (!receiptDialog || !detail) {
                return;
            }

            if (title) {
                title.textContent = receiptNumber;
            }

            detail.innerHTML = skeletons(5);

            receiptDialog.showModal();

            try {
                detail.innerHTML = renderSourceReceiptDetail(
                    await getJson(url)
                );
            } catch (error) {
                showError(detail, error);
            }
        }

        const bindCards = () =>
            results
                ?.querySelectorAll("[data-source-receipt]")
                .forEach((button) =>
                    button.addEventListener("click", () =>
                        openDetail(
                            button.dataset.detailUrl,

                            button.textContent.trim()
                        )
                    )
                );

        async function load(pageNumber = 1) {
            controller?.abort();

            controller = new AbortController();

            results.innerHTML = skeletons(5);

            pagination.innerHTML = "";

            const params = Object.fromEntries(new FormData(form).entries());

            params.page = pageNumber;

            try {
                const payload = await getJson(
                    filtersUrl(
                        root.dataset.sourceReceiptsUrl,

                        params
                    ),

                    controller.signal
                );

                if (!optionsLoaded && projectSelect) {
                    projectSelect.innerHTML =
                        '<option value="">Todos os projetos</option>' +
                        (payload.filters?.projects || [])
                            .map(
                                (option) => `
                                    <option value="${esc(option.id)}">
                                        ${esc(option.label)}
                                    </option>
                                `
                            )
                            .join("");

                    projectSelect.value = params.project || "";

                    optionsLoaded = true;
                }

                const pageData = payload.receipts;

                results.innerHTML = pageData.data.length
                    ? pageData.data.map(sourceReceiptCard).join("")
                    : `
                            <div class="acc-empty">
                                Nenhum comprovante encontrado.
                                Confira o número ou leia novamente o QR Code.
                            </div>
                        `;

                pagination.innerHTML = `
                    <span>
                        ${esc(pageData.from || 0)}
                        –
                        ${esc(pageData.to || 0)}
                        de
                        ${esc(pageData.total || 0)}
                    </span>

                    <div class="acc-pagination-actions">
                        <button
                            class="acc-button"
                            type="button"
                            data-page="${pageData.current_page - 1}"
                            ${pageData.current_page <= 1 ? "disabled" : ""}
                        >
                            ${phIcon("ph-caret-left")}

                            Anterior
                        </button>

                        <button
                            class="acc-button"
                            type="button"
                            data-page="${pageData.current_page + 1}"
                            ${
                                pageData.current_page >= pageData.last_page
                                    ? "disabled"
                                    : ""
                            }
                        >
                            Próxima

                            ${phIcon("ph-caret-right")}
                        </button>
                    </div>
                `;

                pagination
                    .querySelectorAll("[data-page]")
                    .forEach((button) =>
                        button.addEventListener("click", () =>
                            load(Number(button.dataset.page))
                        )
                    );

                bindCards();

                const exactQrLookup =
                    params.search &&
                    (/\bCP-/i.test(params.search) ||
                        /[0-9a-f]{8}-[0-9a-f-]{27,}/i.test(params.search));

                if (exactQrLookup && pageData.data.length === 1) {
                    await openDetail(
                        pageData.data[0].detail_url,

                        pageData.data[0].number
                    );
                }
            } catch (error) {
                if (error.name !== "AbortError") {
                    showError(results, error);
                }
            }
        }

        form.addEventListener("submit", (event) => {
            event.preventDefault();

            load(1);
        });

        form.elements.status?.addEventListener("change", () => load(1));

        form.elements.project?.addEventListener("change", () => load(1));

        document
            .querySelector("[data-close-receipt]")
            ?.addEventListener("click", () => receiptDialog?.close());

        document
            .querySelector("[data-close-scanner]")
            ?.addEventListener("click", () => {
                stopScanner();

                qrDialog?.close();
            });

        qrDialog?.addEventListener("close", stopScanner);

        document
            .querySelector("[data-use-manual]")
            ?.addEventListener("click", () =>
                searchCode(
                    document.querySelector("[data-scanner-manual]")?.value
                )
            );

        document
            .querySelector("[data-open-scanner]")
            ?.addEventListener("click", async () => {
                if (!qrDialog) {
                    return;
                }

                if (scannerError) {
                    scannerError.hidden = true;
                }

                const scannerCore = window.SgcQrScanner;

                if (scannerCore?.nativePlugin()) {
                    try {
                        const result = await scannerCore.scanNative({ batch: false });
                        if (result?.code) {
                            searchCode(result.code);
                        }
                    } catch (error) {
                        if (error?.code !== "SCAN_CANCELLED" && scannerError) {
                            qrDialog.showModal();
                            scannerError.textContent =
                                error?.message || "Não foi possível abrir o leitor nativo.";
                            scannerError.hidden = false;
                        }
                    }
                    return;
                }

                qrDialog.showModal();

                if (
                    !scannerCore?.supportsWeb()
                ) {
                    if (scannerError) {
                        scannerError.textContent =
                            "A leitura automática não está disponível neste navegador. Cole o código ou link no campo abaixo.";

                        scannerError.hidden = false;
                    }

                    return;
                }

                try {
                    scannerSession = await scannerCore.openWeb({
                        video,
                        single: true,
                        interval: 180,
                        onCode: searchCode,
                    });
                } catch (_) {
                    if (scannerError) {
                        scannerError.textContent =
                            "Não foi possível acessar a câmera. Autorize o uso ou cole o código manualmente.";

                        scannerError.hidden = false;
                    }

                    stopScanner();
                }
            });

        load(1);
    }

    /* =========================================================
       BOOT
       ========================================================= */

    if (page === "queue") {
        loadQueue();
    }

    if (page === "processes") {
        initProcesses();
    }

    if (page === "dossier") {
        initDossier(new URLSearchParams(window.location.search).get('tab') === 'reconciliation' ? 'reconciliation' : 'overview');
    }

    if (page === "source-receipts") {
        initSourceReceipts();
    }
})();

