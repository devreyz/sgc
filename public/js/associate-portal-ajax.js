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

        const chips = [...form.querySelectorAll("[data-project-status-chip]")];
        const clearBtn = form.querySelector("[data-project-clear]");
        const searchClearBtn = form.querySelector("[data-project-search-clear]");

        const syncProjectControls = () => {
            const currentStatus = form.status.value || "active";
            const currentSearch = form.search.value.trim();
            chips.forEach((chip) => {
                const active = chip.dataset.projectStatusChip === currentStatus;
                chip.classList.toggle("is-active", active);
                chip.setAttribute("aria-pressed", active ? "true" : "false");
            });
            if (searchClearBtn) {
                searchClearBtn.hidden = form.search.value === "";
            }
            if (clearBtn) {
                clearBtn.hidden = currentStatus === "active" && currentSearch === "";
            }
        };

        form.status.value = projectState.status;

        form.search.value = projectState.search;
        syncProjectControls();

        chips.forEach((chip) => {
            chip.addEventListener("click", () => {
                const value = chip.dataset.projectStatusChip || "active";
                form.status.value = value;
                projectState.status = value;
                projectState.search = form.search.value.trim();
                syncProjectControls();
                projects(1);
            });
        });

        searchClearBtn?.addEventListener("click", () => {
            form.search.value = "";
            projectState.search = "";
            syncProjectControls();
            projects(1);
            form.search.focus();
        });

        form.addEventListener("submit", (event) => {
            event.preventDefault();

            projectState.status = form.status.value;

            projectState.search = form.search.value.trim();
            syncProjectControls();

            projects(1);
        });

        form.status.addEventListener("change", () => {
            projectState.status = form.status.value;

            projectState.search = form.search.value.trim();
            syncProjectControls();

            projects(1);
        });

        let searchTimer;

        form.search.addEventListener("input", () => {
            syncProjectControls();
            clearTimeout(searchTimer);

            searchTimer = setTimeout(() => {
                projectState.search = form.search.value.trim();

                projects(1);
            }, 350);
        });

        clearBtn?.addEventListener(
            "click",
            () => {
                form.reset();

                form.status.value = "active";

                projectState.status = "active";

                projectState.search = "";
                syncProjectControls();

                projects(1);
            }
        );
    }

    function projectCard(item) {
        const limit = item.limit || {};
        const financial = item.financial || {};
        const hasLimit = limit.max !== null && limit.max !== undefined && Number(limit.max) > 0;
        const limitPercent = hasLimit ? Math.max(0, Math.min(100, (Number(limit.accumulated || 0) / Number(limit.max)) * 100)) : 0;
        const barTone = limit?.is_full ? "is-danger" : (limit?.is_near ? "is-warning" : "");
        const progressHtml = hasLimit
            ? `<div class="project-list-progress ${barTone}">
                <div class="project-list-progress-meta">
                    <span>Uso da cota: <strong>${limitPercent.toLocaleString("pt-BR", { minimumFractionDigits: 1, maximumFractionDigits: 1 })}%</strong></span>
                    <span>${esc(money(limit.accumulated))} / ${esc(money(limit.max))}</span>
                </div>
                <div class="project-list-track"><span style="width:${limitPercent.toFixed(1)}%"></span></div>
            </div>`
            : "";

        return `<article class="project-list-card">
            <header class="project-list-head">
                <a class="project-list-title-link" href="${esc(item.url)}">
                    <span class="member-icon">${icon("folder-open")}</span>
                    <span class="project-list-title-copy">
                        <strong>${esc(item.title)}</strong>
                        <span>${esc([item.type, item.customer].filter(Boolean).join(" · "))}</span>
                    </span>
                </a>
                <div class="project-list-badges">
                    ${chip(item.status === "active" ? "approved" : item.status, item.status_label)}${limitBadge(limit)}
                </div>
            </header>
            ${progressHtml}
            <dl class="project-list-stats">
                <div class="member-metric"><dt>Saldo da cota</dt><dd>${esc(limit.remaining == null ? "Sem limite" : money(limit.remaining))}</dd></div>
                <div class="member-metric"><dt>Líquido distribuído</dt><dd>${esc(money(financial.total))}</dd></div>
                <div class="member-metric"><dt>Pago</dt><dd>${esc(money(financial.paid))}</dd></div>
            </dl>
            <footer class="project-list-foot">
                ${details(
                    (item.period ? metric("Período", item.period) : "") +
                    metric("Limite total", limit.max == null ? "—" : money(limit.max)) +
                    metric("Bruto acumulado", money(limit.accumulated)) +
                    metric("Aguardando emissão", money(financial.unbilled)) +
                    (Number(financial.billed) > 0 ? metric("A receber", money(financial.billed)) : "")
                )}
                <a class="member-button" href="${esc(item.url)}">Abrir projeto <i class="ph ph-arrow-right" aria-hidden="true"></i></a>
            </footer>
        </article>`;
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
        period: "6m",
        chart: "flow",
        chartData: null,

        pages: {
            receipts: 1,
            payments: 1,
            transactions: 1,
        },

        start_date: "",
        end_date: "",
        type: "",
    };

    const compactMoney = (value) => {
        const n = Number(value || 0);
        if (Math.abs(n) >= 1000) {
            return `R$ ${(n / 1000).toLocaleString("pt-BR", { maximumFractionDigits: 1 })}k`;
        }
        return `R$ ${n.toLocaleString("pt-BR", { maximumFractionDigits: 0 })}`;
    };

    const toneColor = (tone) => ({
        success: "var(--ui-color-success, #219653)",
        info: "var(--ui-color-info, #3478d4)",
        warning: "var(--ui-color-warning, #c38418)",
        violet: "var(--ui-color-violet, #8a4bd2)",
        danger: "var(--ui-color-danger, #cf5050)",
        primary: "var(--theme-emerald-a, #165b42)",
    }[tone] || "var(--theme-emerald-a, #165b42)");

    function renderLedgerChart() {
        const stage = root.querySelector("#ledger-chart-stage");
        const detailBox = root.querySelector("#ledger-chart-detail");
        if (!stage) return;
        if (detailBox) detailBox.hidden = true;
        stage.classList.remove("ledger-panel-enter");
        void stage.offsetWidth;
        stage.classList.add("ledger-panel-enter");

        const charts = ledgerState.chartData;
        const hasSales = root.dataset.hasSales === "1";
        if (!charts) {
            stage.innerHTML = `<div class="portal-skeleton" style="min-height:210px"></div>`;
            return;
        }

        const showDetail = (html) => {
            if (!detailBox) return;
            detailBox.innerHTML = html;
            detailBox.hidden = false;
        };

        if (ledgerState.chart === "composition" && hasSales) {
            const items = (charts.composition || []).filter((item) => item.value > 0);
            const total = items.reduce((sum, item) => sum + item.value, 0);
            if (!items.length || total <= 0) {
                stage.innerHTML = `<div class="ledger-chart-empty"><i class="ph-duotone ph-chart-donut"></i><strong>Sem dados financeiros para compor</strong><span>Assim que houver entregas e comprovantes aprovados, a distribuição aparecerá aqui.</span></div>`;
                return;
            }

            const paidItem = (charts.composition || []).find((i) => i.tone === "success");
            const paidPct = Math.round(paidItem?.percent || 0);
            const radius = 64;
            const circumference = 2 * Math.PI * radius;
            let offset = 0;

            const arcs = items.map((item, idx) => {
                const seg = (item.value / total) * circumference;
                const arc = `<circle class="ledger-donut-seg" cx="90" cy="90" r="${radius}" fill="none" stroke="${toneColor(item.tone)}" stroke-width="22" stroke-dasharray="${seg} ${circumference - seg}" stroke-dashoffset="${-offset}" data-comp-idx="${idx}" tabindex="0" role="button" aria-label="${esc(item.label)}: ${esc(money(item.value))} (${item.percent}%)"></circle>`;
                offset += seg;
                return arc;
            }).join("");

            const legend = items.map((item, idx) => `
                <button type="button" class="ledger-legend-item" data-comp-idx="${idx}">
                    <span class="ledger-legend-dot" style="background:${toneColor(item.tone)}"></span>
                    <span class="ledger-legend-name">${esc(item.label)}</span>
                    <strong>${esc(money(item.value))}</strong>
                    <small>${item.percent}%</small>
                </button>`).join("");

            stage.innerHTML = `
                <div class="ledger-donut-layout">
                    <div class="ledger-donut-wrap">
                        <svg viewBox="0 0 180 180" class="ledger-donut-svg" role="img" aria-label="Composição financeira">
                            <circle cx="90" cy="90" r="${radius}" fill="none" stroke="var(--ui-color-surface-muted)" stroke-width="22"></circle>
                            <g transform="rotate(-90 90 90)">${arcs}</g>
                            <text x="90" y="84" text-anchor="middle" class="ledger-donut-pct">${paidPct}%</text>
                            <text x="90" y="103" text-anchor="middle" class="ledger-donut-sub">recebido</text>
                        </svg>
                    </div>
                    <div class="ledger-legend-list">${legend}</div>
                </div>`;

            stage.querySelectorAll("[data-comp-idx]").forEach((el) => {
                const handler = () => {
                    const item = items[Number(el.dataset.compIdx)];
                    if (!item) return;
                    showDetail(`<strong>${esc(item.label)}</strong> · ${esc(money(item.value))} (${item.percent}% do total composto)`);
                };
                el.addEventListener("click", handler);
                el.addEventListener("keydown", (e) => {
                    if (e.key === "Enter" || e.key === " ") { e.preventDefault(); handler(); }
                });
            });
            return;
        }

        if (ledgerState.chart === "projects" && hasSales) {
            const projects = charts.by_project || [];
            if (!projects.length) {
                stage.innerHTML = `<div class="ledger-chart-empty"><i class="ph-duotone ph-folders"></i><strong>Nenhum projeto com comprovantes</strong><span>Quando seus comprovantes forem emitidos, os valores por projeto aparecerão aqui.</span></div>`;
                return;
            }
            const maxNet = Math.max(...projects.map((p) => p.net), 1);
            stage.innerHTML = `
                <div class="ledger-project-bars">
                    ${projects.map((p, idx) => `
                        <button type="button" class="ledger-proj-row" data-proj-idx="${idx}">
                            <div class="ledger-proj-meta">
                                <strong>${esc(p.title)}</strong>
                                <span>${esc(money(p.net))} · ${p.percent_paid}% recebido</span>
                            </div>
                            <div class="ledger-proj-track">
                                <span class="ledger-proj-bar-total" style="width:${Math.max(4, (p.net / maxNet) * 100)}%">
                                    <span class="ledger-proj-bar-paid" style="width:${Math.min(100, p.percent_paid)}%"></span>
                                </span>
                            </div>
                        </button>`).join("")}
                </div>`;

            stage.querySelectorAll("[data-proj-idx]").forEach((btn) => {
                btn.addEventListener("click", () => {
                    const p = projects[Number(btn.dataset.projIdx)];
                    if (!p) return;
                    showDetail(`<strong>${esc(p.title)}</strong> · Líquido: ${esc(money(p.net))} · Recebido: ${esc(money(p.paid))} · Restante: ${esc(money(p.receivable))}`);
                });
            });
            return;
        }

        // Flow (monthly grouped bars)
        const rows = charts.monthly_flow || [];
        const fieldA = hasSales ? "issued" : "credits";
        const fieldB = hasSales ? "paid" : "debits";
        const labelA = hasSales ? "Emitido" : "Entradas";
        const labelB = hasSales ? "Recebido" : "Saídas";
        const colorA = hasSales ? "var(--ui-color-info, #3478d4)" : "var(--ui-color-success, #219653)";
        const colorB = hasSales ? "var(--ui-color-success, #219653)" : "var(--ui-color-warning, #c38418)";

        const maxVal = Math.max(...rows.flatMap((r) => [Number(r[fieldA] || 0), Number(r[fieldB] || 0)]), 0);
        if (!rows.length || maxVal <= 0) {
            stage.innerHTML = `<div class="ledger-chart-empty"><i class="ph-duotone ph-chart-bar"></i><strong>Sem movimentação neste período</strong><span>Selecione outro período acima para visualizar registros anteriores.</span></div>`;
            return;
        }

        const svgW = Math.max(420, rows.length * 64 + 68);
        const svgH = 220;
        const padL = 56;
        const padR = 26;
        const padT = 18;
        const padB = 38;
        const plotW = svgW - padL - padR;
        const plotH = svgH - padT - padB;
        const step = plotW / rows.length;
        const barW = Math.max(10, Math.min(22, step * 0.32));

        const gridLines = [0, 0.25, 0.5, 0.75, 1].map((ratio) => {
            const y = padT + plotH - ratio * plotH;
            const val = maxVal * ratio;
            return `<line x1="${padL}" y1="${y}" x2="${svgW - padR}" y2="${y}" stroke="var(--ui-color-border)" stroke-dasharray="${ratio === 0 ? "0" : "4 4"}"></line>
                    <text x="${padL - 8}" y="${y + 4}" text-anchor="end" class="ledger-axis-text">${esc(compactMoney(val))}</text>`;
        }).join("");

        const bars = rows.map((row, idx) => {
            const cx = padL + idx * step + step / 2;
            const vA = Number(row[fieldA] || 0);
            const vB = Number(row[fieldB] || 0);
            const hA = vA > 0 ? Math.max(4, (vA / maxVal) * plotH) : 0;
            const hB = vB > 0 ? Math.max(4, (vB / maxVal) * plotH) : 0;
            const baseY = padT + plotH;
            return `<g class="ledger-bar-group" data-flow-idx="${idx}" tabindex="0" role="button" aria-label="${esc(row.label)}: ${labelA} ${esc(money(vA))}, ${labelB} ${esc(money(vB))}">
                <rect x="${cx - step / 2}" y="${padT}" width="${step}" height="${plotH + 22}" fill="transparent"></rect>
                ${hA > 0 ? `<rect x="${cx - barW - 2}" y="${baseY - hA}" width="${barW}" height="${hA}" rx="5" fill="${colorA}"></rect>` : ""}
                ${hB > 0 ? `<rect x="${cx + 2}" y="${baseY - hB}" width="${barW}" height="${hB}" rx="5" fill="${colorB}"></rect>` : ""}
                <text x="${cx}" y="${svgH - 12}" text-anchor="middle" class="ledger-axis-label">${esc(row.label)}</text>
            </g>`;
        }).join("");

        stage.innerHTML = `
            <div class="ledger-inline-legend">
                <span><i style="background:${colorA}"></i> ${labelA}</span>
                <span><i style="background:${colorB}"></i> ${labelB}</span>
            </div>
            <div class="ledger-svg-scroll">
                <svg viewBox="0 0 ${svgW} ${svgH}" class="ledger-bar-svg" style="min-width:${Math.min(svgW, 480)}px" role="img" aria-label="Fluxo financeiro mensal">
                    ${gridLines}
                    ${bars}
                </svg>
            </div>`;

        stage.querySelectorAll("[data-flow-idx]").forEach((group) => {
            const handler = () => {
                const row = rows[Number(group.dataset.flowIdx)];
                if (!row) return;
                showDetail(`<strong>${esc(row.label)}</strong> · ${labelA}: ${esc(money(row[fieldA]))} · ${labelB}: ${esc(money(row[fieldB]))}`);
            };
            group.addEventListener("click", handler);
            group.addEventListener("keydown", (e) => {
                if (e.key === "Enter" || e.key === " ") { e.preventDefault(); handler(); }
            });
        });
    }

    async function ledger() {
        const summary = root.querySelector(".ledger-panel");
        const nodes = summary?.querySelectorAll(".ledger-summary-copy strong") ?? [];
        const tabButtons = [...root.querySelectorAll("[data-ledger-tab]")];
        const periodButtons = [...root.querySelectorAll("[data-ledger-period]")];
        const chartButtons = [...root.querySelectorAll("[data-ledger-chart]")];

        if (tabButtons.length) {
            const requestedSection = new URLSearchParams(location.search).get("section");
            if (tabButtons.some((tab) => tab.dataset.ledgerTab === requestedSection)) {
                ledgerState.active = requestedSection;
            } else {
                ledgerState.active = tabButtons[0].dataset.ledgerTab;
            }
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
        if (tabButtons.length) selectLedgerTab(ledgerState.active);

        periodButtons.forEach((btn) => {
            btn.addEventListener("click", () => {
                ledgerState.period = btn.dataset.ledgerPeriod || "6m";
                periodButtons.forEach((b) => {
                    const active = b === btn;
                    b.classList.toggle("is-active", active);
                    b.setAttribute("aria-pressed", String(active));
                });
                loadSummary();
            });
        });

        chartButtons.forEach((btn) => {
            btn.addEventListener("click", () => {
                ledgerState.chart = btn.dataset.ledgerChart || "flow";
                chartButtons.forEach((b) => {
                    const active = b === btn;
                    b.classList.toggle("is-active", active);
                    b.setAttribute("aria-selected", String(active));
                });
                renderLedgerChart();
            });
        });

        async function loadSummary() {
            summary?.querySelector(".portal-async-error")?.remove();
            nodes.forEach((node) => node.classList.add("portal-loading-value"));
            const stage = root.querySelector("#ledger-chart-stage");
            if (stage) stage.innerHTML = `<div class="portal-skeleton" style="min-height:210px"></div>`;
            try {
                const data = await request(
                    "ledger-summary",
                    config.urls.ledger.replace("__SECTION__", "summary"),
                    { period: ledgerState.period }
                );
                if (nodes.length) {
                    const values = [data.total_net, data.receivable, data.paid, data.total_fees];
                    nodes.forEach((node, index) => node.textContent = money(values[index]));
                }
                const progressWrap = root.querySelector("#ledger-progress-wrap");
                const netTotal = Number(data.total_net || 0);
                if (progressWrap && netTotal > 0) {
                    const pct = Math.min(100, Math.max(0, Math.round((Number(data.paid || 0) / netTotal) * 100)));
                    progressWrap.hidden = false;
                    root.querySelector("#ledger-progress-label").textContent = `${pct}%`;
                    root.querySelector("#ledger-progress-fill").style.width = `${pct}%`;
                    root.querySelector("#ledger-progress-track").setAttribute("aria-valuenow", String(pct));
                }
                ledgerState.chartData = data.charts || null;
                renderLedgerChart();
            } catch (error) {
                if (error.name === "AbortError") return;
                if (summary) {
                    summary.insertAdjacentHTML("beforeend", errorHtml(error.message));
                    summary.querySelector(".portal-retry")?.addEventListener("click", loadSummary);
                } else if (stage) {
                    stage.innerHTML = errorHtml(error.message);
                    stage.querySelector(".portal-retry")?.addEventListener("click", loadSummary);
                }
            } finally {
                nodes.forEach((node) => node.classList.remove("portal-loading-value"));
            }
        }
        if (summary || root.querySelector("#ledger-charts-panel")) loadSummary();
    }

    async function loadLedgerTab(page = null) {
        const section = ledgerState.active;

        if (page) {
            ledgerState.pages[section] = page;
        }

        const host = root.querySelector("#ledger-tab-content");
        if (!host) return;

        host.innerHTML = skeleton(5);

        const params = {
            page: ledgerState.pages[section],
        };

        if (section === "transactions") {
            Object.assign(params, {
                start_date: ledgerState.start_date,
                end_date: ledgerState.end_date,
                type: ledgerState.type,
            });
        }

        try {
            const data = await request(
                "ledger-items",
                config.urls.ledger.replace("__SECTION__", section),
                params
            );

            const hasActiveTxFilter = Boolean(ledgerState.start_date || ledgerState.end_date || ledgerState.type);
            const activePreset = ledgerState.preset || "";
            const toolbar =
                section === "transactions"
                    ? `<div class="ledger-tx-filters">
                        <div class="ledger-period-chips" role="group" aria-label="Atalhos de período">
                            <button type="button" class="ledger-chip-btn ${activePreset === "month" ? "is-active" : ""}" aria-pressed="${activePreset === "month"}" data-tx-preset="month">Este mês</button>
                            <button type="button" class="ledger-chip-btn ${activePreset === "30d" ? "is-active" : ""}" aria-pressed="${activePreset === "30d"}" data-tx-preset="30d">30 dias</button>
                            <button type="button" class="ledger-chip-btn ${activePreset === "90d" ? "is-active" : ""}" aria-pressed="${activePreset === "90d"}" data-tx-preset="90d">90 dias</button>
                            <button type="button" class="ledger-chip-btn" data-tx-preset="clear" ${hasActiveTxFilter ? "" : "hidden"}>Limpar</button>
                        </div>
                        <form class="portal-tab-toolbar" id="ledger-transaction-filter">
                            <label>Data inicial<input type="date" name="start_date" value="${esc(ledgerState.start_date)}"></label>
                            <label>Data final<input type="date" name="end_date" value="${esc(ledgerState.end_date)}"></label>
                            <label>Tipo<select name="type">
                                <option value="" ${ledgerState.type === "" ? "selected" : ""}>Todas</option>
                                <option value="credit" ${ledgerState.type === "credit" ? "selected" : ""}>Entradas</option>
                                <option value="debit" ${ledgerState.type === "debit" ? "selected" : ""}>Saídas</option>
                            </select></label>
                            <button type="submit"><i class="ph ph-funnel"></i> Aplicar filtro</button>
                        </form>
                    </div>`
                    : "";

            const rows = (data.data || [])
                .map((item) => ledgerRow(section, item))
                .join("");

            host.innerHTML = `<div class="ledger-panel-enter">${toolbar}${
                rows
                    ? `<div class="ledger-list">${rows}</div>`
                    : '<div class="ledger-empty"><div><i class="ph-duotone ph-receipt-x"></i><strong>Nenhum registro encontrado</strong></div></div>'
            }${pages(data)}</div>`;

            window.SgcCustomControls?.enhance?.(host);
            bindPages(host, loadLedgerTab);

            const toIso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;
            host.querySelectorAll("[data-tx-preset]").forEach((btn) => {
                btn.addEventListener("click", () => {
                    const preset = btn.dataset.txPreset;
                    const today = new Date();
                    if (preset === "clear") {
                        ledgerState.preset = "";
                        ledgerState.start_date = "";
                        ledgerState.end_date = "";
                        ledgerState.type = "";
                    } else if (preset === "month") {
                        ledgerState.preset = "month";
                        ledgerState.start_date = toIso(new Date(today.getFullYear(), today.getMonth(), 1));
                        ledgerState.end_date = toIso(today);
                    } else if (preset === "30d") {
                        const start = new Date(today);
                        start.setDate(start.getDate() - 30);
                        ledgerState.preset = "30d";
                        ledgerState.start_date = toIso(start);
                        ledgerState.end_date = toIso(today);
                    } else if (preset === "90d") {
                        const start = new Date(today);
                        start.setDate(start.getDate() - 90);
                        ledgerState.preset = "90d";
                        ledgerState.start_date = toIso(start);
                        ledgerState.end_date = toIso(today);
                    }
                    ledgerState.pages.transactions = 1;
                    loadLedgerTab();
                });
            });

            host.querySelector("#ledger-transaction-filter")?.addEventListener(
                "submit",
                (event) => {
                    event.preventDefault();
                    const form = event.currentTarget;
                    ledgerState.preset = "";
                    ledgerState.start_date = form.start_date.value;
                    ledgerState.end_date = form.end_date.value;
                    ledgerState.type = form.type?.value || "";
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
