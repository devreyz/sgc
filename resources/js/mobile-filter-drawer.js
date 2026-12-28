/**
 * Sinorb Campo + Esmeralda — Gaveta reutilizável de filtros mobile e chips de atalho.
 *
 * Contrato de marcação:
 *   [data-mobile-filters]                  container (recebe .is-filters-open no mobile)
 *     [data-mobile-filters-toggle]         botão que abre/fecha no mobile
 *     [data-mobile-filters-count]          badge opcional com quantidade de filtros ativos
 *     [data-mobile-filters-body]           conteúdo colapsável (display: contents no desktop)
 *     [data-mobile-filters-close]          botão opcional para fechar manualmente
 *   [data-filter-chip-target="selector"]   chip de filtro rápido que altera um input/select
 *   [data-filter-chip-value="..."]         valor aplicado ao alvo ao clicar no chip
 */
(() => {
    const mobileQuery = window.matchMedia('(max-width: 767px)');

    function countActiveFields(scope) {
        if (!scope) return 0;
        let count = 0;
        const fields = scope.querySelectorAll('input, select, textarea');
        fields.forEach((field) => {
            if (field.disabled || field.hasAttribute('data-mobile-filters-ignore')) return;
            const type = (field.type || '').toLowerCase();
            if (['hidden', 'submit', 'button', 'reset', 'image', 'file'].includes(type)) return;
            if (type === 'checkbox' || type === 'radio') {
                if (field.checked) count += 1;
                return;
            }
            if (String(field.value ?? '').trim() !== '') {
                count += 1;
            }
        });
        return count;
    }

    function updateBadge(container) {
        const badge = container.querySelector('[data-mobile-filters-count]');
        const body = container.querySelector('[data-mobile-filters-body]');
        if (!badge || !body) return;
        const total = countActiveFields(body);
        badge.textContent = String(total);
        badge.hidden = total === 0;
        container.classList.toggle('has-active-filters', total > 0);
    }

    function setOpen(container, open) {
        container.classList.toggle('is-filters-open', open);
        container.querySelectorAll('[data-mobile-filters-toggle]').forEach((btn) => {
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    }

    function syncChips(container) {
        const chips = container.querySelectorAll('[data-filter-chip-target]');
        chips.forEach((chip) => {
            const target = container.querySelector(chip.dataset.filterChipTarget);
            const expected = String(chip.dataset.filterChipValue ?? '');
            const active = target ? String(target.value ?? '') === expected : false;
            chip.setAttribute('aria-pressed', active ? 'true' : 'false');
            chip.classList.toggle('is-active', active);
        });
    }

    function initContainer(container) {
        if (container.dataset.mobileFiltersReady === '1') return;
        container.dataset.mobileFiltersReady = '1';

        const body = container.querySelector('[data-mobile-filters-body]');
        const toggles = container.querySelectorAll('[data-mobile-filters-toggle]');
        if (body && !body.id) {
            body.id = `sgc-filters-${Math.random().toString(36).slice(2, 9)}`;
        }
        toggles.forEach((btn) => {
            if (body) btn.setAttribute('aria-controls', body.id);
            btn.setAttribute('aria-expanded', container.classList.contains('is-filters-open') ? 'true' : 'false');
            btn.addEventListener('click', (event) => {
                event.preventDefault();
                setOpen(container, !container.classList.contains('is-filters-open'));
            });
        });

        container.querySelectorAll('[data-mobile-filters-close]').forEach((btn) => {
            btn.addEventListener('click', () => setOpen(container, false));
        });

        container.querySelectorAll('[data-filter-chip-target]').forEach((chip) => {
            chip.addEventListener('click', () => {
                const target = container.querySelector(chip.dataset.filterChipTarget);
                if (!target) return;
                target.value = String(chip.dataset.filterChipValue ?? '');
                target.dispatchEvent(new Event('input', { bubbles: true }));
                target.dispatchEvent(new Event('change', { bubbles: true }));
                syncChips(container);
                updateBadge(container);
            });
        });

        const refresh = () => {
            updateBadge(container);
            syncChips(container);
        };

        container.addEventListener('input', refresh);
        container.addEventListener('change', refresh);
        container.addEventListener('reset', () => setTimeout(refresh, 0));

        const form = container.matches('form') ? container : container.querySelector('form');
        if (form) {
            form.addEventListener('submit', () => {
                if (mobileQuery.matches) {
                    setTimeout(() => setOpen(container, false), 0);
                }
                setTimeout(refresh, 0);
            });
        }

        container.querySelectorAll('[data-clear-filters], [data-clear]').forEach((btn) => {
            btn.addEventListener('click', () => {
                setTimeout(() => {
                    refresh();
                    if (mobileQuery.matches) setOpen(container, false);
                }, 0);
            });
        });

        // Quando URL já traz filtros ativos em um link compartilhado, o badge reflete após DOM pronto
        refresh();
        setTimeout(refresh, 150);
    }

    function initAll() {
        try {
            document.querySelectorAll('[data-mobile-filters]').forEach(initContainer);
        } catch (error) {
            console.error('SGC MobileFilterDrawer init failed', error);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll, { once: true });
    } else {
        initAll();
    }

    window.addEventListener('sgc:page-loaded', initAll);
})();
