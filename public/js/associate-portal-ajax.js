(() => {
    "use strict";

    const config = window.AssociatePortalConfig || {};
    const root = document.querySelector("[data-associate-page]");
    if (!root || !config.page) return;

    const controllers = new Map();
    const money = (value) =>
        new Intl.NumberFormat("pt-BR", {
            style: "currency",
            currency: "BRL",
        }).format(Number(value || 0));
    const qty = (value) =>
        new Intl.NumberFormat("pt-BR", { maximumFractionDigits: 3 }).format(
            Number(value || 0)
        );
    const esc = (value) =>
        String(value ?? "").replace(
            /[&<>'"]/g,
            (char) =>
                ({
                    "&": "&amp;",
                    "<": "&lt;",
                    ">": "&gt;",
                    "'": "&#039;",
                    '"': "&quot;",
                }[char])
        );
    const skeleton = (count = 4) =>
        `<div class="portal-skeleton-list" aria-busy="true">${Array.from(
            { length: count },
            () => '<div class="portal-skeleton"></div>'
        ).join("")}</div>`;
    const errorHtml = (message) =>
        `<div class="portal-async-error"><i class="ph-duotone ph-warning-circle"></i><strong>Não foi possível carregar</strong><span>${esc(
            message || "Tente novamente em instantes."
        )}</span><button class="portal-retry" type="button">Tentar novamente</button></div>`;

    async function request(key, url, params = {}) {
        controllers.get(key)?.abort();
        const controller = new AbortController();
        controllers.set(key, controller);
        const target = new URL(url, window.location.origin);

        Object.entries(params).forEach(([name, value]) => {
            if (value !== "" && value !== null && value !== undefined) {
                target.searchParams.set(name, value);
            }
        });

        const response = await fetch(target, {
            headers: {
                Accept: "application/json",
            },
            credentials: "same-origin",
            cache: "no-store",
            signal: controller.signal,
        });

        if (!response.ok) {
            const payload = await response.json().catch(() => ({}));

            throw new Error(payload.message || "Falha ao consultar os dados.");
        }

        return response.json();
    }

    function pages(meta) {
        if (!meta || meta.last_page <= 1) {
            return "";
        }

        const current = Number(meta.current_page || 1);

        const last = Number(meta.last_page || 1);

        const start = Math.max(1, Math.min(current - 2, last - 4));

        const end = Math.min(last, start + 4);

        let buttons = `<button
                class="portal-page-button"
                data-page="${current - 1}"
                ${current <= 1 ? "disabled" : ""}
                aria-label="Página anterior"
            >
                <i class="ph ph-arrow-left"></i>
            </button>`;

        for (let page = start; page <= end; page++) {
            buttons += `<button
                    class="portal-page-button ${
                        page === current ? "active" : ""
                    }"
                    data-page="${page}"
                    ${page === current ? 'aria-current="page"' : ""}
                >
                    ${page}
                </button>`;
        }

        buttons += `<button
                class="portal-page-button"
                data-page="${current + 1}"
                ${current >= last ? "disabled" : ""}
                aria-label="Próxima página"
            >
                <i class="ph ph-arrow-right"></i>
            </button>`;

        return `
            <nav
                class="portal-pagination"
                aria-label="Paginação"
            >
                ${buttons}
            </nav>
        `;
    }

    function bindPages(host, callback) {
        host.querySelectorAll("[data-page]").forEach((button) =>
            button.addEventListener("click", () =>
                callback(Number(button.dataset.page))
            )
        );
    }

    function replaceSectionBody(section, html) {
        [...section.children].slice(1).forEach((child) => child.remove());

        section.insertAdjacentHTML("beforeend", html);
    }

    function statusClass(value) {
        return [
            "approved",
            "pending",
            "rejected",
            "cancelled",
            "paid",
            "partially_paid",
            "pending_payment",
            "obsolete",
        ].includes(value)
            ? value
            : "";
    }

    const icon = (name) => `<i class="ph-duotone ph-${name}" aria-hidden="true"></i>`;
    const chip = (status, label) => label
        ? `<span class="member-chip ${statusClass(status)}">${esc(label)}</span>`
        : "";
    const metric = (label, value) =>
        `<div class="member-metric"><dt>${esc(label)}</dt><dd>${esc(value)}</dd></div>`;
    const details = (metrics, action = "") =>
        `<details class="member-details"><summary>Ver detalhes</summary><dl class="member-metrics member-details-body">${metrics}</dl>${action}</details>`;
    const openLink = (url, label) => `<a class="member-icon" href="${esc(url)}" aria-label="${esc(label)}" title="${esc(label)}">${icon("arrow-up-right")}</a>`;
    const record = ({ symbol, imageUrl = "", title, subtitle, badge = "", value = "", action = "", extra = "" }) =>
        `<article class="member-record"><header class="member-record-head">
            ${imageUrl
                ? `<span class="member-product-thumb"><img src="${esc(imageUrl)}" alt="" loading="lazy"></span>`
                : `<span class="member-icon">${icon(symbol)}</span>`}
            <div class="member-record-copy"><strong>${esc(title)}</strong><span>${esc(subtitle)}</span></div>
            ${badge}${value ? `<strong class="member-record-value">${esc(value)}</strong>` : ""}${action}
        </header>${extra}</article>`;
    const empty = (message) => `<p class="member-empty">${esc(message)}</p>`;

    function limitBadge(limit) {
        if (limit?.is_full) return chip("cancelled", "Limite atingido");
        if (limit?.is_near) return chip("pending", "Próximo do limite");
        return "";
    }

    async function dashboard() {
        const errorHost = root.querySelector("[data-member-dashboard-error]");
        const projectHost = root.querySelector("[data-member-dashboard-projects]");
        const deliveryHost = root.querySelector("[data-member-dashboard-deliveries]");
        errorHost.hidden = true;
        if (projectHost) projectHost.innerHTML = skeleton(2);
        if (deliveryHost) deliveryHost.innerHTML = skeleton(2);

        try {
            const data = await request("dashboard", config.urls.dashboard);
            root.querySelectorAll("[data-member-summary]").forEach((node) => {
                const key = node.dataset.memberSummary;
                const value = data.summary[key];
                node.textContent = ["active_projects", "pending_deliveries"].includes(key)
                    ? qty(value)
                    : money(value);
            });
            if (projectHost) projectHost.innerHTML = (data.projects || []).slice(0, 4).map((item) => record({
                symbol: "folder-open",
                title: item.title,
                subtitle: item.customer || "",
                badge: limitBadge(item.limit),
                action: openLink(item.url, `Abrir projeto ${item.title}`),
            })).join("") || empty("Nenhum projeto em andamento.");
            if (deliveryHost) deliveryHost.innerHTML = (data.deliveries || []).slice(0, 4).map((item) => record({
                symbol: "package",
                imageUrl: item.product_icon_url || "",
                title: item.product,
                subtitle: [item.date, item.project].filter(Boolean).join(" · "),
                badge: chip(item.status, item.status_label),
                value: `${qty(item.quantity)} ${item.unit || ""}`.trim(),
            })).join("") || empty("Nenhuma entrega registrada.");
        } catch (error) {
            if (projectHost) projectHost.innerHTML = "";
            if (deliveryHost) deliveryHost.innerHTML = "";
            errorHost.innerHTML = errorHtml(error.message);
            errorHost.hidden = false;
            errorHost.querySelector(".portal-retry").addEventListener("click", dashboard);
        }
    }

    const projectState = {
        page: 1,
        status: "active",
        search: "",
    };

    async function projects(page = 1) {
        projectState.page = page;

        const results = root.querySelector("[data-project-results]");

        if (!results) {
            return;
        }

        results.innerHTML = skeleton(4);

        try {
            const data = await request(
                "projects",
                config.urls.projects,
                projectState
            );

            const items = data.data || [];

            root.querySelectorAll(".projects-result-count").forEach(
                (node) =>
                    (node.innerHTML = `<i class="ph ph-folder-simple"></i>${
                        data.total
                    } ${data.total === 1 ? "projeto" : "projetos"}`)
            );

            updateProjectFilterSummary(data);

            history.replaceState({ ...(history.state || {}) }, "", projectQueryUrl());

            if (!items.length) {
                results.innerHTML =
                    '<div class="projects-empty"><div class="projects-empty-content"><span class="projects-empty-icon"><i class="ph-duotone ph-folder-open"></i></span><strong>Nenhum projeto encontrado</strong><span>Ajuste a busca ou selecione outra situação.</span></div></div>';

                return;
            }

            const cards = items.map(projectCard).join("");

            results.innerHTML = `<div class="projects-list">${cards}</div>${pages(
                data
            )}`;

            bindPages(results, projects);
        } catch (error) {
            if (error.name === "AbortError") {
                return;
            }

            results.innerHTML = errorHtml(error.message);

            results
                .querySelector(".portal-retry")
                ?.addEventListener("click", () => projects(projectState.page));
        }
    }

    function projectFilterLabel(status) {
        return (
            {
                active: "Projetos em execução",

                history: "Histórico encerrado",

                all: "Todos os projetos",

                suspended: "Projetos suspensos",

                deliveries_closed: "Entregas encerradas",

                completed: "Projetos concluídos",

                cancelled: "Projetos cancelados",

                archived: "Projetos arquivados",
            }[status] || "Seus projetos"
        );
    }

    function updateProjectFilterSummary(data) {
        root.querySelector("[data-project-filter-label]").textContent = projectFilterLabel(
            data.filter || projectState.status
        );
    }

    function projectQueryUrl() {
        const url = new URL(location.href);

        ["page", "status", "search"].forEach((key) =>
            url.searchParams.delete(key)
        );

        if (projectState.status && projectState.status !== "active") {
            url.searchParams.set("status", projectState.status);
        }

        if (projectState.search) {
            url.searchParams.set("search", projectState.search);
        }

        if (projectState.page > 1) {
            url.searchParams.set("page", projectState.page);
        }

        return url.pathname + url.search;
    }

    function setupProjectFilters() {
        const form = root.querySelector("[data-project-filters]");

        if (!form) {
            return;
        }

        const query = new URLSearchParams(location.search);

        const allowed = [
            "active",
            "history",
            "all",
            "suspended",
            "deliveries_closed",
            "completed",
            "cancelled",
            "archived",
        ];

        projectState.status = allowed.includes(query.get("status"))
            ? query.get("status")
            : "active";

        projectState.search = String(query.get("search") || "").slice(0, 80);

        projectState.page = Math.max(1, Number(query.get("page") || 1));

        form.status.value = projectState.status;

        form.search.value = projectState.search;

        form.addEventListener("submit", (event) => {
            event.preventDefault();

            projectState.status = form.status.value;

            projectState.search = form.search.value.trim();

            projects(1);
        });

        form.status.addEventListener("change", () => {
            projectState.status = form.status.value;

            projectState.search = form.search.value.trim();

            projects(1);
        });

        let searchTimer;

        form.search.addEventListener("input", () => {
            clearTimeout(searchTimer);

            searchTimer = setTimeout(() => {
                projectState.search = form.search.value.trim();

                projects(1);
            }, 350);
        });

        form.querySelector("[data-project-clear]")?.addEventListener(
            "click",
            () => {
                form.reset();

                form.status.value = "active";

                projectState.status = "active";

                projectState.search = "";

                projects(1);
            }
        );
    }

    function projectCard(item) {
        const limit = item.limit || {};
        const financial = item.financial || {};
        return record({
            symbol: "folder-open",
            title: item.title,
            subtitle: [item.type, item.customer].filter(Boolean).join(" · "),
            badge: chip(item.status === "active" ? "approved" : item.status, item.status_label) + limitBadge(limit),
            action: openLink(item.url, `Abrir projeto ${item.title}`),
            extra: details(
                (item.period ? metric("Período", item.period) : "") +
                metric("Limite disponível", limit.remaining == null ? "Sem limite definido" : money(limit.remaining)) +
                metric("Limite total", limit.max == null ? "—" : money(limit.max)) +
                metric("Bruto acumulado", money(limit.accumulated)) +
                metric("Líquido distribuído", money(financial.total)) +
                metric("Aguardando emissão", money(financial.unbilled)) +
                (Number(financial.billed) > 0 ? metric("A receber", money(financial.billed)) : "") +
                metric("Pago", money(financial.paid))
            ),
        });
    }

    const deliveryState = {
        page: 1,
        status: "",
        project_id: "",
        start_date: "",
        end_date: "",
    };

    async function deliveries(page = 1) {
        deliveryState.page = page;

        const sections = root.querySelectorAll(".delivery-section");

        const listSection = sections[2];

        replaceSectionBody(listSection, skeleton(5));

        try {
            const payload = await request(
                "deliveries",
                config.urls.deliveries,
                deliveryState
            );

            updateDeliverySummary(sections[0], payload);

            populateProjectFilter(payload.projects || []);

            const data = payload.items;
            history.replaceState({}, "", queryUrl(deliveryState));

            listSection.querySelector(".delivery-result-count")?.remove();

            const count = listSection.querySelector(".delivery-section-head");

            count?.insertAdjacentHTML(
                "beforeend",
                `<span class="delivery-result-count"><i class="ph ph-magnifying-glass"></i>${
                    data.total
                } ${data.total === 1 ? "resultado" : "resultados"}</span>`
            );

            if (!(data.data || []).length) {
                return replaceSectionBody(
                    listSection,
                    '<div class="delivery-empty"><div class="delivery-empty-content"><span class="delivery-empty-icon"><i class="ph-duotone ph-package"></i></span><strong>Nenhuma entrega encontrada</strong><span>Tente alterar os filtros.</span></div></div>'
                );
            }

            replaceSectionBody(
                listSection,
                `<div class="delivery-list">${data.data
                    .map(deliveryCard)
                    .join("")}</div>${pages(data)}`
            );

            bindPages(listSection, deliveries);
        } catch (error) {
            if (error.name === "AbortError") {
                return;
            }

            replaceSectionBody(listSection, errorHtml(error.message));

            listSection
                .querySelector(".portal-retry")
                ?.addEventListener("click", () =>
                    deliveries(deliveryState.page)
                );
        }
    }

    function updateDeliverySummary(section, payload) {
        const summary = payload.summary || {};

        const financial = payload.financial || {};

        const primary = section.querySelector(
            ".delivery-overview-main > strong"
        );

        if (primary) {
            primary.textContent = money(summary.gross);
        }

        const counts = section.querySelectorAll(".overview-count strong");

        [summary.total, summary.approved, summary.pending].forEach(
            (value, index) => {
                if (counts[index]) {
                    counts[index].textContent = value || 0;
                }
            }
        );

        const finance = section.querySelectorAll(".financial-item-copy strong");

        [
            financial.total_net,
            financial.receivable,
            financial.paid,
            financial.total_fees,
        ].forEach((value, index) => {
            if (finance[index]) {
                finance[index].textContent = money(value);
            }
        });

        const header = section.querySelector(".financial-header span span");

        if (header) {
            header.textContent = `${
                financial.distribution_count || 0
            } distribuições`;
        }
    }

    function populateProjectFilter(projects) {
        const select = root.querySelector("#delivery-project");

        if (!select || select.dataset.loaded) {
            return;
        }

        select.innerHTML =
            '<option value="">Todos os projetos ativos</option>' +
            projects
                .map(
                    (item) =>
                        `<option value="${item.id}">${esc(item.title)}</option>`
                )
                .join("");

        select.value = deliveryState.project_id;

        select.dataset.loaded = "1";
    }

    function deliveryCard(item) {
        const distributed = Number(item.distribution_count || 0) > 0;
        const unit = item.unit || "";
        return record({
            symbol: "package",
            imageUrl: item.product_icon_url || "",
            title: item.product || "Produto",
            subtitle: [item.date, item.project].filter(Boolean).join(" · "),
            badge: chip(item.status, item.status_label),
            value: `${qty(item.quantity)} ${unit}`.trim(),
            extra: details(
                metric("Quantidade distribuída", `${qty(item.distributed_quantity)} ${unit}`.trim()) +
                metric("Bruto distribuído", distributed ? money(item.gross) : "Aguardando distribuição") +
                (distributed ? metric("Líquido", money(item.net)) : "") +
                metric("Faturamento", item.billing_label || "—")
            ),
        });
    }

    function setupDeliveryFilters() {
        const query = new URLSearchParams(location.search);

        ["status", "project_id", "start_date", "end_date"].forEach(
            (key) => (deliveryState[key] = query.get(key) || "")
        );

        root.querySelectorAll(".delivery-status-tab").forEach((tab) =>
            tab.addEventListener("click", (event) => {
                event.preventDefault();

                deliveryState.status =
                    new URL(tab.href).searchParams.get("status") || "";

                deliveryState.page = 1;

                root.querySelectorAll(".delivery-status-tab").forEach((item) => {
                    item.classList.toggle("active", item === tab);
                    if (item === tab) item.setAttribute("aria-current", "true");
                    else item.removeAttribute("aria-current");
                });

                deliveries(1);
            })
        );

        const form = root.querySelector(".delivery-filter-form");

        form?.addEventListener("submit", (event) => {
            event.preventDefault();

            deliveryState.project_id = form.project_id.value;

            deliveryState.start_date = form.start_date.value;

            deliveryState.end_date = form.end_date.value;

            deliveries(1);
        });
    }

    const ledgerState = {
        active: "receipts",

        pages: {
            receipts: 1,
            payments: 1,
            transactions: 1,
        },

        start_date: "",
        end_date: "",
    };

    async function ledger() {
        const summary = root.querySelector(".ledger-panel");
        const nodes = summary?.querySelectorAll(".ledger-summary-copy strong") ?? [];
        const tabButtons = [...root.querySelectorAll("[data-ledger-tab]")];
        const requestedSection = new URLSearchParams(location.search).get("section");
        if (tabButtons.some((tab) => tab.dataset.ledgerTab === requestedSection)) {
            ledgerState.active = requestedSection;
        } else {
            ledgerState.active = tabButtons[0].dataset.ledgerTab;
        }

        function selectLedgerTab(section) {
            ledgerState.active = section;
            tabButtons.forEach((tab) => {
                const selected = tab.dataset.ledgerTab === section;
                tab.classList.toggle("active", selected);
                tab.setAttribute("aria-pressed", String(selected));
            });
            const url = new URL(location.href);
            url.searchParams.set("section", section);
            history.replaceState({ ...(history.state || {}) }, "", url);
            loadLedgerTab();
        }

        tabButtons.forEach((tab) =>
            tab.addEventListener("click", () => selectLedgerTab(tab.dataset.ledgerTab))
        );
        selectLedgerTab(ledgerState.active);

        async function loadSummary() {
            summary.querySelector(".portal-async-error")?.remove();
            nodes.forEach((node) => node.classList.add("portal-loading-value"));
            try {
                const data = await request(
                    "ledger-summary",
                    config.urls.ledger.replace("__SECTION__", "summary")
                );
                const values = [data.total_net, data.receivable, data.paid, data.total_fees];
                nodes.forEach((node, index) => node.textContent = money(values[index]));
            } catch (error) {
                summary.insertAdjacentHTML("beforeend", errorHtml(error.message));
                summary.querySelector(".portal-retry").addEventListener("click", loadSummary);
            } finally {
                nodes.forEach((node) => node.classList.remove("portal-loading-value"));
            }
        }
        if (summary) loadSummary();
    }

    async function loadLedgerTab(page = null) {
        const section = ledgerState.active;

        if (page) {
            ledgerState.pages[section] = page;
        }

        const host = root.querySelector("#ledger-tab-content");

        host.innerHTML = skeleton(5);

        const params = {
            page: ledgerState.pages[section],
        };

        if (section === "transactions") {
            Object.assign(params, {
                start_date: ledgerState.start_date,

                end_date: ledgerState.end_date,
            });
        }

        try {
            const data = await request(
                "ledger-items",
                config.urls.ledger.replace("__SECTION__", section),
                params
            );

            const toolbar =
                section === "transactions"
                    ? `<form class="portal-tab-toolbar" id="ledger-transaction-filter"><label>Data inicial<input type="date" name="start_date" value="${esc(
                          ledgerState.start_date
                      )}"></label><label>Data final<input type="date" name="end_date" value="${esc(
                          ledgerState.end_date
                      )}"></label><button type="submit"><i class="ph ph-funnel"></i>Aplicar filtro</button></form>`
                    : "";

            const rows = (data.data || [])
                .map((item) => ledgerRow(section, item))
                .join("");

            host.innerHTML = `${toolbar}${
                rows
                    ? `<div class="ledger-list">${rows}</div>`
                    : '<div class="ledger-empty"><div><i class="ph-duotone ph-receipt-x"></i><strong>Nenhum registro encontrado</strong></div></div>'
            }${pages(data)}`;

            bindPages(host, loadLedgerTab);

            host.querySelector("#ledger-transaction-filter")?.addEventListener(
                "submit",
                (event) => {
                    event.preventDefault();

                    const form = event.currentTarget;

                    ledgerState.start_date = form.start_date.value;

                    ledgerState.end_date = form.end_date.value;

                    ledgerState.pages.transactions = 1;

                    loadLedgerTab();
                }
            );
        } catch (error) {
            if (error.name === "AbortError") {
                return;
            }

            host.innerHTML = errorHtml(error.message);

            host.querySelector(".portal-retry")?.addEventListener("click", () =>
                loadLedgerTab()
            );
        }
    }

    function ledgerRow(section, item) {
        const subtitle = [item.date, item.project].filter(Boolean).join(" · ");
        if (section === "receipts") {
            return record({
                symbol: "receipt",
                title: item.number,
                subtitle,
                badge: chip(item.status, item.status_label),
                value: money(item.net),
                action: item.preview_url
                    ? `<a class="member-icon" data-sgc-pdf href="${esc(item.preview_url)}" target="_blank" rel="noopener" aria-label="Visualizar comprovante" title="Visualizar comprovante">${icon("eye")}</a>`
                    : "",
                extra: details(metric("Pago", money(item.paid)) + metric("A receber", money(item.remaining))),
            });
        }
        if (section === "payments") {
            return record({
                symbol: "hand-coins",
                title: `Comprovante ${item.receipt || "—"}`,
                subtitle,
                badge: chip("paid", "Pago"),
                value: money(item.amount),
            });
        }
        const credit = item.type === "credit";
        return record({
            symbol: credit ? "arrow-circle-down" : "arrow-circle-up",
            title: item.description || item.category,
            subtitle: [item.date, item.category].filter(Boolean).join(" · "),
            badge: chip(credit ? "paid" : "cancelled", item.type_label),
            value: `${credit ? "+" : "−"} ${money(item.amount)}`,
            extra: details(metric("Saldo após", money(item.balance_after))),
        });
    }

    function queryUrl(state) {
        const url = new URL(location.href);

        ["page", "status", "project_id", "start_date", "end_date"].forEach(
            (key) => url.searchParams.delete(key)
        );

        Object.entries(state).forEach(([key, value]) => {
            if (value && key !== "page") {
                url.searchParams.set(key, value);
            }
        });

        return url.pathname + url.search;
    }

    if (config.page === "dashboard") {
        dashboard();
    }

    if (config.page === "projects") {
        setupProjectFilters();

        projects(projectState.page);
    }

    if (config.page === "deliveries") {
        setupDeliveryFilters();

        deliveries();
    }

    if (config.page === "ledger") {
        ledger();
    }
})();
