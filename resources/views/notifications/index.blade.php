@extends('layouts.campo')

@section('title', 'Notificações')
@section('page-title', 'Notificações')
@section('user-role', 'Central de avisos')

@php
    $pageUnreadCount = $notifications
        ->getCollection()
        ->whereNull('read_at')
        ->count();
@endphp

@section('content')
<style>
    .notifications-shell {
        --notify-green: var(--color-primary, var(--ui-color-primary));
        --notify-green-dark: var(--color-primary-dark, var(--ui-color-primary-strong));
        --notify-surface: var(--color-surface, var(--ui-color-surface));
        --notify-soft: var(--color-surface-soft, var(--ui-color-surface-soft));
        --notify-muted: var(--color-surface-muted, var(--ui-color-surface-muted));
        --notify-border: var(--color-border, var(--ui-color-border));
        --notify-border-strong: var(--color-border-strong, var(--ui-color-border-strong));
        --notify-text: var(--color-text, var(--ui-color-text));
        --notify-secondary: var(--color-text-secondary, var(--ui-color-text-secondary));
        --notify-faded: var(--color-text-muted, var(--ui-color-text-muted));
        --notify-danger: var(--color-danger, var(--ui-color-danger));
        --notify-warning: var(--color-warning, var(--ui-color-warning));
        --notify-info: var(--color-info, var(--ui-color-info));

        display: grid;
        width: min(100%, 1040px);
        min-width: 0;
        grid-column: 1 / -1;
        gap: .78rem;
        margin: 0 auto;
        padding-bottom: 1.25rem;
        color: var(--notify-text);
    }

    .notifications-shell *,
    .notifications-shell *::before,
    .notifications-shell *::after {
        box-sizing: border-box;
    }

    .notifications-list-card {
        border: 1px solid var(--notify-border);
        background: var(--notify-surface);
    }

    .notifications-button,
    .notification-filter,
    .notification-open {
        font: inherit;
    }

    .notifications-actions {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: .25rem;
        padding: .5rem clamp(.5rem, 2vw, 1rem);
        border-bottom: 1px solid var(--notify-border);
    }

    .notifications-shell [hidden] { display: none; }

    .notification-filter,
    .notifications-button {
        display: inline-flex;
        flex: 0 0 auto;
        min-height: 44px;
        align-items: center;
        justify-content: center;
        gap: .35rem;
        padding: .25rem .55rem;
        border: 1px solid transparent;
        border-radius: var(--ui-radius-sm);
        background: transparent;
        color: var(--notify-secondary);
        cursor: pointer;
        font-size: .82rem;
        font-weight: 650;
        white-space: nowrap;
    }

    .notification-filter svg,
    .notifications-button svg {
        width: 14px;
        height: 14px;
    }

    .notification-filter:hover,
    .notifications-button:hover {
        border-color: var(--notify-border);
        background: var(--notify-soft);
        color: var(--notify-text);
    }

    .notification-filter:focus-visible,
    .notifications-button:focus-visible {
        outline: 2px solid var(--ui-color-focus);
        outline-offset: 2px;
    }

    .notification-filter.active {
        border-color: var(--ui-color-primary-border);
        background: var(--ui-color-primary-soft);
        color: var(--ui-color-primary-strong);
    }

    .notification-filter-count {
        display: inline-grid;
        min-width: 19px;
        height: 19px;
        place-items: center;
        padding: 0 .23rem;
        border-radius: 999px;
        background: var(--notify-muted);
        color: var(--notify-secondary);
        font-size: .68rem;
        font-weight: 700;
    }

    .notification-filter.active .notification-filter-count {
        background: var(--notify-surface);
        color: inherit;
    }

    .notifications-button {
        min-width: 44px;
    }

    .notifications-button:disabled {
        cursor: not-allowed;
        opacity: .5;
    }

    .notifications-list-card {
        min-width: 0;
        border-radius: var(--ui-radius-lg);
    }

    .notifications-list-head {
        display: flex;
        min-height: 62px;
        align-items: center;
        justify-content: space-between;
        gap: .7rem;
        padding: .65rem clamp(.65rem, 2vw, 1rem);
        border-bottom: 1px solid var(--notify-border);
    }

    .notifications-head-actions {
        display: flex;
        flex: 0 0 auto;
        gap: .15rem;
    }

    .notifications-list-title {
        display: flex;
        min-width: 0;
        align-items: center;
        gap: .58rem;
    }

    .notifications-list-icon {
        display: grid;
        width: 36px;
        height: 36px;
        flex: 0 0 auto;
        place-items: center;
        border-radius: 10px;
        background: var(--ui-color-primary-soft);
        color: var(--notify-green-dark);
    }

    .notifications-list-icon svg {
        width: 17px;
        height: 17px;
    }

    .notifications-list-head h2 {
        margin: 0;
        color: var(--notify-text);
        font-size: 1rem;
        font-weight: 750;
        letter-spacing: -.02em;
    }

    .notifications-list-head p {
        margin: .14rem 0 0;
        color: var(--notify-faded);
        font-size: .78rem;
    }

    .notifications-list {
        display: grid;
        padding: 0 clamp(.65rem, 2vw, 1rem);
    }

    .notification-item {
        --notification-tone: var(--notify-info);
        --notification-soft: var(--ui-color-info-soft);

        position: relative;
        display: grid;
        min-width: 0;
        grid-template-columns: auto minmax(0, 1fr) auto;
        gap: .68rem;
        align-items: start;
        padding: .85rem .25rem;
        border-bottom: 1px solid var(--notify-border);
    }

    .notification-item:last-of-type {
        border-bottom: 0;
    }

    .notification-item.unread {
        background: color-mix(in srgb, var(--ui-color-primary-soft) 32%, transparent);
    }

    .notification-item.unread .notification-icon::after {
        position: absolute;
        top: -.15rem;
        right: -.15rem;
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: var(--notification-tone);
        content: "";
        box-shadow: 0 0 0 4px color-mix(
            in srgb,
            var(--notification-tone) 11%,
            transparent
        );
    }

    .notification-item.priority-critical,
    .notification-item.priority-high {
        --notification-tone: var(--notify-danger);
        --notification-soft: var(--ui-color-danger-soft);
    }

    .notification-item.type-payment,
    .notification-item.type-financial,
    .notification-item.type-wallet {
        --notification-tone: var(--ui-color-violet-strong);
        --notification-soft: var(--ui-color-violet-soft);
    }

    .notification-item.type-delivery,
    .notification-item.type-distribution,
    .notification-item.type-project {
        --notification-tone: var(--notify-green-dark);
        --notification-soft: var(--ui-color-primary-soft);
    }

    .notification-item.type-security,
    .notification-item.type-permission,
    .notification-item.type-approval,
    .notification-item.type-request {
        --notification-tone: var(--notify-warning);
        --notification-soft: var(--ui-color-warning-soft);
    }

    .notification-item.type-document,
    .notification-item.type-report {
        --notification-tone: var(--ui-color-text-secondary);
        --notification-soft: var(--ui-color-surface-muted);
    }

    .notification-icon {
        position: relative;
        display: grid;
        width: 38px;
        height: 38px;
        place-items: center;
        border-radius: 11px;
        background: var(--notification-soft);
        color: var(--notification-tone);
    }

    .notification-icon svg {
        width: 18px;
        height: 18px;
    }

    .notification-copy {
        min-width: 0;
        padding-right: .25rem;
    }

    .notification-copy h3 {
        margin: 0;
        overflow: hidden;
        color: var(--notify-text);
        font-size: .9rem;
        font-weight: 720;
        line-height: 1.35;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .notification-copy p {
        display: -webkit-box;
        margin: .22rem 0 0;
        overflow: hidden;
        color: var(--notify-secondary);
        font-size: .82rem;
        line-height: 1.48;
        -webkit-box-orient: vertical;
        -webkit-line-clamp: 2;
    }

    .notification-meta {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: .3rem .48rem;
        margin-top: .45rem;
        color: var(--notify-faded);
        font-size: .72rem;
        font-weight: 650;
    }

    .notification-meta > span {
        display: inline-flex;
        align-items: center;
        gap: .25rem;
    }

    .notification-meta svg {
        width: 11px;
        height: 11px;
    }

    .notification-priority {
        padding: .16rem .3rem;
        border-radius: 999px;
        background: var(--notification-soft);
        color: var(--notification-tone);
        font-size: .5rem;
        font-weight: 840;
        letter-spacing: .035em;
        text-transform: uppercase;
    }

    .notification-delivery {
        padding: .16rem .34rem;
        border-radius: 999px;
        background: var(--notify-muted);
    }

    .notification-delivery.is-delivered { color: var(--notify-green-dark); }
    .notification-delivery.is-failed,
    .notification-delivery.is-no_device { color: var(--notify-danger); }
    .notification-delivery.is-pending { color: var(--notify-warning); }

    .notification-retry {
        border: 0;
        background: transparent;
        color: inherit;
        cursor: pointer;
        font: inherit;
        font-weight: 800;
        text-decoration: underline;
    }

    .notification-open {
        display: inline-flex;
        min-height: 34px;
        align-items: center;
        justify-content: center;
        gap: .28rem;
        align-self: center;
        padding: .38rem .48rem;
        border: 1px solid color-mix(
            in srgb,
            var(--notification-tone) 23%,
            var(--notify-border)
        );
        border-radius: 9px;
        background: var(--notify-surface);
        color: var(--notification-tone);
        font-size: .75rem;
        font-weight: 650;
        text-decoration: none;
        white-space: nowrap;
    }

    .notification-open:hover,
    .notification-open:focus-visible {
        background: var(--notification-tone);
        color: var(--sgc-on-primary);
        outline: none;
    }

    .notification-open svg {
        width: 13px;
        height: 13px;
    }

    .notifications-empty,
    .notifications-filter-empty {
        display: grid;
        min-height: 220px;
        place-items: center;
        padding: 1.8rem .9rem;
        color: var(--notify-secondary);
        text-align: center;
    }

    .notifications-empty-icon {
        display: grid;
        width: 52px;
        height: 52px;
        place-items: center;
        margin: 0 auto .58rem;
        border-radius: 15px;
        background: var(--notify-muted);
        color: var(--notify-faded);
    }

    .notifications-empty-icon svg {
        width: 24px;
        height: 24px;
    }

    .notifications-empty strong,
    .notifications-filter-empty strong {
        display: block;
        color: var(--notify-text);
        font-size: .95rem;
        font-weight: 700;
    }

    .notifications-empty p,
    .notifications-filter-empty p {
        max-width: 340px;
        margin: .2rem auto 0;
        color: var(--notify-faded);
        font-size: .82rem;
        line-height: 1.5;
    }

    .notifications-filter-empty {
        min-height: 180px;
        border: 1px dashed var(--notify-border-strong);
        border-radius: 11px;
        background: var(--notify-soft);
    }

    .notifications-pagination {
        padding: 0 .68rem .68rem;
    }

    @media (max-width: 620px) {
        .notifications-shell {
            gap: .66rem;
        }

        .notification-item {
            grid-template-columns: auto minmax(0, 1fr);
            gap: .58rem;
            padding: .64rem;
        }

        .notification-open {
            grid-column: 2;
            justify-self: start;
        }

        .notifications-pagination {
            padding: 0 .58rem .58rem;
        }
    }

    @media (prefers-reduced-motion: reduce) {
        .notifications-shell *,
        .notifications-shell *::before,
        .notifications-shell *::after {
            animation-duration: .01ms !important;
            animation-iteration-count: 1 !important;
            scroll-behavior: auto !important;
            transition-duration: .01ms !important;
        }
    }
</style>

<div class="notifications-shell">
    <section class="notifications-list-card" aria-labelledby="notification-title">
        <header class="notifications-list-head">
            <div class="notifications-list-title">
                <span class="notifications-list-icon" aria-hidden="true">
                    <i data-lucide="bell"></i>
                </span>
                <div>
                    <h2 id="notification-title">Avisos recentes</h2>
                    <p>{{ $notifications->total() }} {{ $notifications->total() === 1 ? 'aviso' : 'avisos' }}</p>
                </div>
            </div>
            <div class="notifications-head-actions">
                @if($pageUnreadCount > 0)
                    <button type="button" class="notifications-button" id="mark-all-read"
                        aria-label="Marcar todos como lidos" title="Marcar todos como lidos">
                        <i data-lucide="check-check" aria-hidden="true"></i>
                    </button>
                @endif
                <button type="button" class="notifications-button" data-notification-device-settings
                    aria-haspopup="dialog" aria-label="Preferências neste dispositivo" title="Preferências neste dispositivo" hidden>
                    <i data-lucide="settings-2" aria-hidden="true"></i>
                </button>
            </div>
        </header>
        <div
            class="notifications-actions"
            role="group"
            aria-label="Filtrar notificações"
        >
            <button
                type="button"
                class="notification-filter active"
                data-notification-filter="all"
                aria-pressed="true"
            >
                Todas

                <span class="notification-filter-count">
                    {{ $notifications->total() }}
                </span>
            </button>

            <button
                type="button"
                class="notification-filter"
                data-notification-filter="unread"
                aria-pressed="false"
            >
                Não lidas

                <span
                    class="notification-filter-count"
                    id="unread-filter-count"
                >
                    {{ $pageUnreadCount }}
                </span>
            </button>

            <button type="button" class="notification-filter" data-notification-filter="important" aria-pressed="false">
                Importantes
            </button>

            <button type="button" class="notification-filter" data-notification-filter="read" aria-pressed="false">
                Lidas
            </button>
        </div>

        <div
            class="notifications-list"
            id="notification-list"
            aria-live="polite"
        >
            @forelse($notifications as $notification)
                @php
                    $data = $notification->data ?? [];
                    $rawType = strtolower((string) (
                        $data['type']
                        ?? $data['category']
                        ?? $data['display_icon']
                        ?? 'default'
                    ));

                    $notificationType = preg_replace(
                        '/[^a-z0-9_-]+/',
                        '-',
                        $rawType
                    ) ?: 'default';

                    $priority = strtolower(
                        (string) ($data['priority'] ?? 'normal')
                    );

                    $priorityLabel = match ($priority) {
                        'critical' => 'Crítica',
                        'high' => 'Alta',
                        'low' => 'Baixa',
                        default => 'Normal',
                    };

                    $action = match (true) {
                        in_array($notificationType, ['approval', 'request', 'permission'], true)
                            => ['label' => 'Revisar', 'icon' => 'clipboard-check'],

                        in_array($notificationType, ['delivery', 'truck', 'distribution'], true)
                            => ['label' => 'Ver entrega', 'icon' => 'truck'],

                        in_array($notificationType, ['payment', 'financial', 'wallet'], true)
                            => ['label' => 'Ver detalhes', 'icon' => 'wallet-cards'],

                        in_array($notificationType, ['document', 'file-text', 'report'], true)
                            => ['label' => 'Abrir documento', 'icon' => 'file-text'],

                        in_array($notificationType, ['security', 'key-round', 'shield-alert'], true)
                            => ['label' => 'Ver segurança', 'icon' => 'shield-check'],

                        in_array($notificationType, ['project', 'folder-kanban'], true)
                            => ['label' => 'Ver projeto', 'icon' => 'folder-kanban'],

                        default
                            => ['label' => 'Abrir', 'icon' => 'arrow-up-right'],
                    };

                    if (filled($data['action_label'] ?? null)) {
                        $action['label'] = $data['action_label'];
                    }
                    if (filled($data['action_icon'] ?? null)) {
                        $action['icon'] = $data['action_icon'];
                    }
                @endphp

                <article
                    class="
                        notification-item
                        {{ $notification->read_at ? '' : 'unread' }}
                        type-{{ $notificationType }}
                        priority-{{ $priority }}
                    "
                    data-notification-id="{{ $notification->id }}"
                    data-notification-state="{{ $notification->read_at ? 'read' : 'unread' }}"
                    data-notification-priority="{{ $priority }}"
                >
                    <span class="notification-icon" aria-hidden="true">
                        <i data-lucide="{{ $data['display_icon'] ?? 'bell' }}"></i>
                    </span>

                    <div class="notification-copy">
                        <h3>
                            {{ $data['title'] ?? 'Notificação' }}
                        </h3>

                        <p>
                            {{ $data['body'] ?? '' }}
                        </p>

                        <div class="notification-meta">
                            <span>
                                <i data-lucide="clock-3"></i>
                                {{ $notification->created_at->diffForHumans() }}
                            </span>

                            @if($priority !== 'normal')
                                <span class="notification-priority">
                                    {{ $priorityLabel }}
                                </span>
                            @endif

                        </div>
                    </div>

                    <a
                        class="notification-open"
                        href="{{ route('notifications.open', [
                            'tenant' => $tenant,
                            'notification' => $notification->id,
                        ]) }}"
                        aria-label="{{ $action['label'] }}: {{ $data['title'] ?? 'Notificação' }}"
                    >
                        <i data-lucide="{{ $action['icon'] }}"></i>
                        {{ $action['label'] }}
                    </a>
                </article>
            @empty
                <section class="notifications-empty">
                    <div>
                        <span class="notifications-empty-icon">
                            <i data-lucide="bell-off"></i>
                        </span>

                        <strong>Nenhuma notificação</strong>

                        <p>
                            Os avisos importantes da organização aparecerão aqui.
                        </p>
                    </div>
                </section>
            @endforelse

            <section
                class="notifications-filter-empty"
                id="notification-filter-empty"
                hidden
            >
                <div>
                    <strong>Nenhum aviso neste filtro</strong>
                </div>
            </section>
        </div>

        @if($notifications->hasPages())
            <div class="notifications-pagination">
                {{ $notifications->links('vendor.pagination.bento') }}
            </div>
        @endif
    </section>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const list = document.getElementById('notification-list');
    const markAllButton = document.getElementById('mark-all-read');
    const unreadCount = document.getElementById('unread-filter-count');
    const filterEmpty = document.getElementById('notification-filter-empty');
    const filters = Array.from(
        document.querySelectorAll('[data-notification-filter]')
    );

    const csrf =
        document.querySelector('meta[name="csrf-token"]')?.content || '';

    function toast(message, type = 'success') {
        if (window.appToast) {
            window.appToast(message, type);
        }
    }

    function unreadItems() {
        return Array.from(
            document.querySelectorAll(
                '.notification-item[data-notification-state="unread"]'
            )
        );
    }

    function updateUnreadCount() {
        const count = unreadItems().length;

        if (unreadCount) {
            unreadCount.textContent = String(count);
        }

        window.dispatchEvent(
            new CustomEvent('notifications:changed', {
                detail: {
                    count,
                },
            })
        );

        return count;
    }

    function applyFilter(filter) {
        let visible = 0;

        document
            .querySelectorAll('.notification-item')
            .forEach(item => {
                const show =
                    filter === 'all'
                    || (filter === 'unread' && item.dataset.notificationState === 'unread')
                    || (filter === 'read' && item.dataset.notificationState === 'read')
                    || (filter === 'important' && ['high', 'critical'].includes(item.dataset.notificationPriority));

                item.hidden = !show;

                if (show) {
                    visible += 1;
                }
            });

        filters.forEach(button => {
            const active =
                button.dataset.notificationFilter === filter;

            button.classList.toggle('active', active);
            button.setAttribute(
                'aria-pressed',
                active ? 'true' : 'false'
            );
        });

        if (filterEmpty) {
            filterEmpty.hidden =
                !['unread', 'read', 'important'].includes(filter)
                || visible > 0;
        }
    }

    filters.forEach(button => {
        button.addEventListener('click', () => {
            applyFilter(button.dataset.notificationFilter);
        });
    });

    markAllButton?.addEventListener(
        'click',
        async function () {
            const originalContent = this.innerHTML;

            this.disabled = true;
            this.setAttribute('aria-busy', 'true');
            this.innerHTML = '<i data-lucide="loader-circle" aria-hidden="true"></i>';

            window.lucide?.createIcons();

            try {
                const response = await fetch(
                    @json(route('notifications.read-all', [
                        'tenant' => $tenant,
                    ])),
                    {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': csrf,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                    }
                );

                const body = await response
                    .json()
                    .catch(() => ({}));

                if (!response.ok) {
                    throw new Error(
                        body.message
                        || 'Não foi possível atualizar as notificações.'
                    );
                }

                unreadItems().forEach(item => {
                    item.classList.remove('unread');
                    item.dataset.notificationState = 'read';
                });

                updateUnreadCount();
                this.remove();

                const activeFilter =
                    document.querySelector(
                        '[data-notification-filter].active'
                    )?.dataset.notificationFilter || 'all';

                applyFilter(activeFilter);

                toast('Notificações marcadas como lidas.');
            } catch (error) {
                this.disabled = false;
                this.removeAttribute('aria-busy');
                this.innerHTML = originalContent;
                window.lucide?.createIcons();

                toast(error.message, 'error');
            }
        }
    );

    updateUnreadCount();
})();
</script>
@endpush
