@extends('layouts.campo')

@section('title', 'Links de acesso')
@section('page-title', 'Links de acesso')
@section('user-role', 'Administração')

@push('head')
<meta name="referrer" content="no-referrer">
<meta name="robots" content="noindex,nofollow,noarchive">
@endpush

@php
        $totalInvitations = $invitations->count();

        $activeInvitations = $invitations
            ->whereIn('status', ['pending', 'claimed'])
            ->count();

        $consumedInvitations = $invitations
            ->whereNotNull('consumed_at')
            ->count();
    @endphp

@push('styles')
<style>
        .campo-invitations {
            --access-primary: var(--color-primary, var(--ui-color-primary));
            --access-primary-dark: var(--color-primary-dark, var(--ui-color-primary-strong));
            --access-primary-deep: var(--color-primary-deep, var(--ui-color-primary-deep));

            --access-surface: var(--color-surface, var(--ui-color-surface));
            --access-soft: var(--color-surface-soft, var(--ui-color-surface-soft));
            --access-muted: var(--color-surface-muted, var(--ui-color-surface-muted));

            --access-border: var(--color-border, var(--ui-color-border));
            --access-border-strong: var(--color-border-strong, var(--ui-color-border-strong));

            --access-text: var(--color-text, var(--ui-color-text));
            --access-secondary: var(--color-text-secondary, var(--ui-color-text-secondary));
            --access-faded: var(--color-text-muted, var(--ui-color-text-muted));

            --access-danger: var(--color-danger, var(--ui-color-danger));
            --access-danger-dark: var(--ui-color-danger-strong);
            --access-danger-soft: var(--ui-color-danger-soft);

            --access-warning: var(--color-warning, var(--ui-color-warning));
            --access-warning-soft: var(--ui-color-warning-soft);

            --access-info: var(--color-info, var(--ui-color-info));
            --access-info-soft: var(--ui-color-info-soft);

            --access-shadow-sm:
                var(--ui-shadow-sm);

            --access-shadow:
                var(--ui-shadow-sm);

            --access-shadow-lg:
                0 28px 82px rgba(8, 24, 15, .28);
        }

        .campo-invitations * {
            box-sizing: border-box;
        }

        .campo-invitations button,
        .campo-invitations input,
        .campo-invitations select,
        .campo-invitations textarea {
            font: inherit;
        }

        .campo-invitations button,
        .campo-invitations a,
        .campo-invitations input,
        .campo-invitations select {
            -webkit-tap-highlight-color: transparent;
        }

        .campo-invitations [hidden] {
            display: none !important;
        }

        .campo-invitations .access-page {
            position: relative;
            isolation: isolate;
            width: min(100% - 28px, 1020px);
            margin: 0 auto;
            padding:
                max(22px, env(safe-area-inset-top))
                0
                max(28px, env(safe-area-inset-bottom));
        }

        .campo-invitations .access-header {
            position: relative;
            display: grid;
            min-width: 0;
            grid-template-columns: auto minmax(0, 1fr) auto;
            gap: .78rem;
            align-items: center;
            padding: .8rem .85rem;
            overflow: hidden;
            border: 1px solid var(--access-border);
            border-left: 4px solid var(--access-primary-dark);
            border-radius: 15px;
            background:
                linear-gradient(
                    90deg,
                    color-mix(in srgb, var(--ui-color-primary-soft) 80%, transparent),
                    color-mix(in srgb, var(--ui-color-surface) 99%, transparent) 43%
                ),
                var(--access-surface);
            box-shadow: var(--access-shadow-sm);
        }

        .campo-invitations .access-header-icon {
            display: grid;
            width: 40px;
            height: 40px;
            place-items: center;
            border: 1px solid color-mix(in srgb, var(--ui-color-primary) 16%, transparent);
            border-radius: 11px;
            background: var(--ui-color-primary-soft);
            color: var(--access-primary-dark);
        }

        .campo-invitations .access-header-icon i {
            font-size: 1.15rem;
        }

        .campo-invitations .access-header-copy {
            min-width: 0;
        }

        .campo-invitations .access-kicker {
            display: flex;
            align-items: center;
            gap: .34rem;
            color: var(--access-primary-dark);
            font-size: .6rem;
            font-weight: 820;
            letter-spacing: .065em;
            text-transform: uppercase;
        }

        .campo-invitations .access-kicker i {
            font-size: .84rem;
        }

        .campo-invitations .access-header h1 {
            margin: .13rem 0 0;
            overflow: hidden;
            color: var(--access-text);
            font-size: clamp(1.02rem, 2vw, 1.28rem);
            font-weight: 870;
            letter-spacing: -.035em;
            line-height: 1.2;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .campo-invitations .access-header p {
            margin: .23rem 0 0;
            overflow: hidden;
            color: var(--access-secondary);
            font-size: .66rem;
            line-height: 1.42;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .campo-invitations .access-header-state {
            display: inline-flex;
            min-height: 34px;
            align-items: center;
            gap: .34rem;
            padding: .34rem .5rem;
            border: 1px solid color-mix(in srgb, var(--ui-color-primary) 19%, transparent);
            border-radius: 999px;
            background: var(--ui-color-primary-soft);
            color: var(--access-primary-deep);
            font-size: .56rem;
            font-weight: 810;
            white-space: nowrap;
        }

        .campo-invitations .access-header-state i {
            font-size: .82rem;
        }

        .campo-invitations .access-content {
            display: grid;
            gap: .75rem;
            margin-top: .75rem;
        }

        .campo-invitations .access-summary {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: .65rem;
        }

        .campo-invitations .summary-card {
            display: grid;
            min-width: 0;
            grid-template-columns: auto minmax(0, 1fr);
            gap: .6rem;
            align-items: center;
            padding: .68rem;
            border: 1px solid var(--access-border);
            border-radius: 13px;
            background: var(--access-surface);
            box-shadow: var(--access-shadow-sm);
        }

        .campo-invitations .summary-icon {
            display: grid;
            width: 38px;
            height: 38px;
            place-items: center;
            border-radius: 11px;
            background: var(--access-muted);
            color: var(--access-primary-dark);
        }

        .campo-invitations .summary-icon i {
            font-size: 1.12rem;
        }

        .campo-invitations .summary-card.is-active .summary-icon {
            background: var(--ui-color-primary-soft);
            color: var(--access-primary-dark);
        }

        .campo-invitations .summary-card.is-used .summary-icon {
            background: var(--access-info-soft);
            color: var(--access-info);
        }

        .campo-invitations .summary-copy {
            min-width: 0;
        }

        .campo-invitations .summary-copy span,
        .campo-invitations .summary-copy strong {
            display: block;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .campo-invitations .summary-copy span {
            color: var(--access-faded);
            font-size: .57rem;
            font-weight: 680;
        }

        .campo-invitations .summary-copy strong {
            margin-top: .1rem;
            color: var(--access-text);
            font-size: .74rem;
            font-weight: 840;
        }

        .campo-invitations .message {
            display: none;
            align-items: flex-start;
            gap: .48rem;
            padding: .65rem .7rem;
            border: 1px solid var(--access-border);
            border-radius: 11px;
            background: var(--access-soft);
            color: var(--access-secondary);
            font-size: .65rem;
            font-weight: 640;
            line-height: 1.5;
            box-shadow: var(--access-shadow-sm);
        }

        .campo-invitations .message.show {
            display: flex;
        }

        .campo-invitations .message i {
            flex: 0 0 auto;
            margin-top: .04rem;
            font-size: 1rem;
        }

        .campo-invitations .message.error {
            border-color: var(--ui-color-danger-border);
            background: var(--access-danger-soft);
            color: var(--ui-color-danger-strong);
        }

        .campo-invitations .message.success {
            border-color: var(--ui-color-success-border);
            background: var(--ui-color-primary-soft);
            color: var(--ui-color-success-strong);
        }

        .campo-invitations .message.warning {
            border-color: var(--ui-color-warning-border);
            background: var(--access-warning-soft);
            color: var(--ui-color-warning-strong);
        }

        .campo-invitations .access-section {
            overflow: hidden;
            border: 1px solid var(--access-border);
            border-radius: 15px;
            background: var(--access-surface);
            box-shadow: var(--access-shadow);
        }

        .campo-invitations .access-section-head {
            display: flex;
            min-height: 66px;
            align-items: center;
            justify-content: space-between;
            gap: .75rem;
            padding: .68rem .75rem;
            border-bottom: 1px solid var(--access-border);
            background:
                linear-gradient(
                    180deg,
                    var(--access-soft),
                    var(--access-surface)
                );
        }

        .campo-invitations .section-heading {
            display: flex;
            min-width: 0;
            align-items: center;
            gap: .58rem;
        }

        .campo-invitations .section-icon {
            display: grid;
            width: 38px;
            height: 38px;
            flex: 0 0 auto;
            place-items: center;
            border-radius: 11px;
            background: var(--ui-color-primary-soft);
            color: var(--access-primary-dark);
        }

        .campo-invitations .section-icon i {
            font-size: 1.13rem;
        }

        .campo-invitations .access-section-head h2 {
            margin: 0;
            color: var(--access-text);
            font-size: .86rem;
            font-weight: 840;
            letter-spacing: -.02em;
        }

        .campo-invitations .access-section-head p {
            margin: .14rem 0 0;
            color: var(--access-faded);
            font-size: .59rem;
            line-height: 1.42;
        }

        .campo-invitations .create-panel {
            display: flex;
            min-width: 0;
            align-items: flex-end;
            gap: .42rem;
        }

        .campo-invitations .field {
            min-width: 128px;
        }

        .campo-invitations .field label {
            display: block;
            margin-bottom: .27rem;
            color: var(--access-secondary);
            font-size: .57rem;
            font-weight: 760;
        }

        .campo-invitations .field select {
            width: 100%;
            min-height: 38px;
            padding: .42rem 2rem .42rem .58rem;
            border: 1px solid var(--access-border-strong);
            border-radius: 9px;
            outline: none;
            background-color: var(--access-surface);
            color: var(--access-text);
            font-size: .64rem;
            font-weight: 690;
            cursor: pointer;
            transition:
                border-color 150ms ease,
                box-shadow 150ms ease;
        }

        .campo-invitations .field select:focus {
            border-color: var(--access-primary);
            box-shadow:
                0 0 0 3px color-mix(in srgb, var(--ui-color-primary) 12%, transparent);
        }

        .campo-invitations .access-list {
            display: grid;
            gap: .42rem;
            padding: .58rem;
        }

        .campo-invitations .access-row {
            --row-tone: var(--access-primary-dark);
            --row-soft: var(--ui-color-primary-soft);

            display: grid;
            min-width: 0;
            grid-template-columns: auto minmax(0, 1fr) auto;
            gap: .62rem;
            align-items: center;
            padding: .64rem;
            border: 1px solid transparent;
            border-radius: 11px;
            background: var(--access-surface);
            transition:
                border-color 150ms ease,
                background 150ms ease,
                box-shadow 150ms ease;
        }

        .campo-invitations .access-row:hover {
            border-color: var(--access-border);
            background: var(--access-soft);
            box-shadow: 0 5px 15px rgba(15, 35, 24, .04);
        }

        .campo-invitations .access-row.status-consumed,
        .campo-invitations .access-row.status-used {
            --row-tone: var(--access-info);
            --row-soft: var(--access-info-soft);
        }

        .campo-invitations .access-row.status-revoked,
        .campo-invitations .access-row.status-expired {
            --row-tone: var(--access-danger);
            --row-soft: var(--ui-color-danger-soft);
        }

        .campo-invitations .access-row.status-claimed {
            --row-tone: var(--access-warning);
            --row-soft: var(--access-warning-soft);
        }

        .campo-invitations .row-icon {
            display: grid;
            width: 36px;
            height: 36px;
            place-items: center;
            border-radius: 10px;
            background: var(--row-soft);
            color: var(--row-tone);
        }

        .campo-invitations .row-icon i {
            font-size: 1rem;
        }

        .campo-invitations .row-copy {
            min-width: 0;
        }

        .campo-invitations .row-title-line {
            display: flex;
            min-width: 0;
            flex-wrap: wrap;
            align-items: center;
            gap: .34rem;
        }

        .campo-invitations .row-title-line strong {
            overflow: hidden;
            color: var(--access-text);
            font-size: .72rem;
            font-weight: 810;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .campo-invitations .row-copy > span {
            display: block;
            margin-top: .15rem;
            overflow: hidden;
            color: var(--access-faded);
            font-size: .59rem;
            line-height: 1.45;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .campo-invitations .status-badge {
            display: inline-flex;
            min-height: 21px;
            align-items: center;
            gap: .22rem;
            padding: .16rem .32rem;
            border-radius: 999px;
            background: var(--row-soft);
            color: var(--row-tone);
            font-size: .49rem;
            font-weight: 830;
            white-space: nowrap;
            text-transform: uppercase;
        }

        .campo-invitations .status-badge i {
            font-size: .66rem;
        }

        .campo-invitations .btn {
            display: inline-flex;
            min-height: 38px;
            align-items: center;
            justify-content: center;
            gap: .34rem;
            padding: .42rem .6rem;
            border: 1px solid var(--access-primary-dark);
            border-radius: 9px;
            background:
                linear-gradient(
                    135deg,
                    var(--access-primary),
                    var(--access-primary-dark)
                );
            color: var(--sgc-on-primary);
            cursor: pointer;
            font-size: .61rem;
            font-weight: 810;
            text-decoration: none;
            white-space: nowrap;
            box-shadow:
                0 7px 16px color-mix(in srgb, var(--ui-color-primary-strong) 14%, transparent);
            transition:
                border-color 150ms ease,
                background 150ms ease,
                color 150ms ease,
                box-shadow 150ms ease,
                transform 150ms ease,
                opacity 150ms ease;
        }

        .campo-invitations .btn:hover:not(:disabled),
        .campo-invitations .btn:focus-visible:not(:disabled) {
            color: var(--sgc-on-primary);
            outline: none;
            box-shadow:
                0 10px 21px color-mix(in srgb, var(--ui-color-primary-strong) 19%, transparent);
            transform: translateY(-1px);
        }

        .campo-invitations .btn i {
            font-size: .9rem;
        }

        .campo-invitations .btn.secondary {
            border-color: var(--access-border-strong);
            background: var(--access-surface);
            color: var(--access-text);
            box-shadow: none;
        }

        .campo-invitations .btn.secondary:hover:not(:disabled),
        .campo-invitations .btn.secondary:focus-visible:not(:disabled) {
            border-color: color-mix(in srgb, var(--ui-color-primary) 36%, transparent);
            background: var(--access-soft);
            color: var(--access-primary-dark);
            box-shadow: none;
        }

        .campo-invitations .btn.danger {
            border-color: var(--ui-color-danger-border);
            background: var(--access-surface);
            color: var(--access-danger);
            box-shadow: none;
        }

        .campo-invitations .btn.danger:hover:not(:disabled),
        .campo-invitations .btn.danger:focus-visible:not(:disabled) {
            border-color: var(--access-danger);
            background: var(--access-danger);
            color: var(--sgc-on-primary);
            box-shadow:
                0 8px 18px color-mix(in srgb, var(--ui-color-danger) 15%, transparent);
        }

        .campo-invitations .btn:disabled {
            cursor: not-allowed;
            opacity: .5;
            transform: none;
            box-shadow: none;
        }

        .campo-invitations .btn:focus-visible {
            outline: 3px solid color-mix(in srgb, var(--ui-color-primary) 16%, transparent);
            outline-offset: 2px;
        }

        .campo-invitations .empty {
            display: grid;
            min-height: 170px;
            place-items: center;
            padding: 1rem;
            border: 1px dashed var(--access-border-strong);
            border-radius: 11px;
            background: var(--access-soft);
            color: var(--access-secondary);
            text-align: center;
        }

        .campo-invitations .empty-icon {
            display: grid;
            width: 48px;
            height: 48px;
            place-items: center;
            margin: 0 auto .48rem;
            border-radius: 13px;
            background: var(--access-muted);
            color: var(--access-faded);
        }

        .campo-invitations .empty-icon i {
            font-size: 1.35rem;
        }

        .campo-invitations .empty strong {
            display: block;
            color: var(--access-text);
            font-size: .72rem;
            font-weight: 820;
        }

        .campo-invitations .empty p {
            max-width: 360px;
            margin: .16rem auto 0;
            color: var(--access-faded);
            font-size: .59rem;
            line-height: 1.45;
        }

        .campo-invitations .access-dialog {
            position: fixed;
            z-index: 2000;
            inset: 0;
            width: 100%;
            max-width: none;
            height: 100%;
            max-height: none;
            margin: 0;
            padding:
                max(16px, env(safe-area-inset-top))
                max(14px, env(safe-area-inset-right))
                max(16px, env(safe-area-inset-bottom))
                max(14px, env(safe-area-inset-left));
            overflow: auto;
            border: 0;
            background: transparent;
        }

        .campo-invitations .access-dialog:not([open]) {
            display: none;
        }

        .campo-invitations .access-dialog[open] {
            display: grid;
            place-items: center;
        }

        .campo-invitations .access-dialog::backdrop {
            background: rgba(8, 24, 15, .66);
            backdrop-filter: blur(4px);
        }

        .campo-invitations .dialog-panel {
            position: relative;
            width: min(100%, 530px);
            max-height: min(88dvh, 720px);
            overflow: auto;
            border: 1px solid color-mix(in srgb, var(--ui-color-border) 96%, transparent);
            border-radius: 16px;
            background: var(--access-surface);
            box-shadow: var(--access-shadow-lg);
            animation:
                dialog-enter
                190ms
                cubic-bezier(.2, .8, .2, 1)
                both;
        }

        .campo-invitations .dialog-panel::before {
            position: absolute;
            top: 0;
            right: 0;
            left: 0;
            height: 4px;
            background:
                linear-gradient(
                    90deg,
                    var(--access-primary),
                    var(--access-primary-dark)
                );
            content: "";
        }

        .campo-invitations .dialog-panel.is-danger::before {
            background:
                linear-gradient(
                    90deg,
                    var(--ui-color-danger),
                    var(--access-danger-dark)
                );
        }

        .campo-invitations .dialog-header {
            display: grid;
            grid-template-columns: auto minmax(0, 1fr) auto;
            gap: .62rem;
            align-items: center;
            padding: .82rem;
            border-bottom: 1px solid var(--access-border);
            background:
                linear-gradient(
                    180deg,
                    var(--access-soft),
                    var(--access-surface)
                );
        }

        .campo-invitations .dialog-icon {
            display: grid;
            width: 38px;
            height: 38px;
            place-items: center;
            border-radius: 11px;
            background: var(--ui-color-primary-soft);
            color: var(--access-primary-dark);
        }

        .campo-invitations .dialog-panel.is-danger .dialog-icon {
            background: var(--ui-color-danger-soft);
            color: var(--access-danger);
        }

        .campo-invitations .dialog-icon i {
            font-size: 1.15rem;
        }

        .campo-invitations .dialog-heading {
            min-width: 0;
        }

        .campo-invitations .dialog-heading h2 {
            margin: 0;
            color: var(--access-text);
            font-size: .84rem;
            font-weight: 840;
            letter-spacing: -.02em;
        }

        .campo-invitations .dialog-heading p {
            margin: .14rem 0 0;
            color: var(--access-faded);
            font-size: .59rem;
            line-height: 1.42;
        }

        .campo-invitations .dialog-close {
            display: grid;
            width: 34px;
            height: 34px;
            place-items: center;
            border: 1px solid var(--access-border);
            border-radius: 9px;
            background: var(--access-surface);
            color: var(--access-secondary);
            cursor: pointer;
        }

        .campo-invitations .dialog-close:hover,
        .campo-invitations .dialog-close:focus-visible {
            border-color: color-mix(in srgb, var(--ui-color-primary) 38%, transparent);
            color: var(--access-primary-dark);
            outline: none;
        }

        .campo-invitations .dialog-panel.is-danger .dialog-close:hover,
        .campo-invitations .dialog-panel.is-danger .dialog-close:focus-visible {
            border-color: var(--ui-color-danger-border);
            color: var(--access-danger);
        }

        .campo-invitations .dialog-close i {
            font-size: 1rem;
        }

        .campo-invitations .dialog-body {
            display: grid;
            gap: .62rem;
            padding: .82rem;
        }

        .campo-invitations .dialog-notice {
            display: flex;
            align-items: flex-start;
            gap: .42rem;
            padding: .62rem;
            border: 1px solid var(--ui-color-warning-border);
            border-radius: 10px;
            background: var(--access-warning-soft);
            color: var(--ui-color-warning-strong);
            font-size: .62rem;
            line-height: 1.5;
        }

        .campo-invitations .dialog-notice i {
            flex: 0 0 auto;
            margin-top: .03rem;
            font-size: .92rem;
        }

        .campo-invitations .dialog-warning {
            display: flex;
            align-items: flex-start;
            gap: .42rem;
            padding: .62rem;
            border: 1px solid var(--ui-color-danger-border);
            border-radius: 10px;
            background: var(--access-danger-soft);
            color: var(--ui-color-danger-strong);
            font-size: .62rem;
            line-height: 1.5;
        }

        .campo-invitations .dialog-warning i {
            flex: 0 0 auto;
            margin-top: .03rem;
            font-size: .92rem;
        }

        .campo-invitations .secret-card {
            display: grid;
            gap: .38rem;
            padding: .62rem;
            border: 1px solid var(--access-border);
            border-radius: 11px;
            background: var(--access-soft);
        }

        .campo-invitations .secret-card-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: .5rem;
        }

        .campo-invitations .secret-card-head strong {
            display: inline-flex;
            align-items: center;
            gap: .3rem;
            color: var(--access-text);
            font-size: .62rem;
            font-weight: 810;
        }

        .campo-invitations .secret-card-head i {
            color: var(--access-primary-dark);
            font-size: .85rem;
        }

        .campo-invitations .secret-card code {
            display: block;
            max-height: 112px;
            overflow: auto;
            padding: .52rem;
            border: 1px solid var(--access-border);
            border-radius: 9px;
            background: var(--access-surface);
            color: var(--access-text);
            font-family:
                ui-monospace,
                SFMono-Regular,
                Menlo,
                Monaco,
                Consolas,
                monospace;
            font-size: .65rem;
            line-height: 1.5;
            overflow-wrap: anywhere;
            user-select: all;
        }

        .campo-invitations .copy-button {
            display: inline-flex;
            min-height: 28px;
            align-items: center;
            justify-content: center;
            gap: .25rem;
            padding: .28rem .4rem;
            border: 1px solid var(--access-border);
            border-radius: 8px;
            background: var(--access-surface);
            color: var(--access-secondary);
            cursor: pointer;
            font-size: .54rem;
            font-weight: 760;
        }

        .campo-invitations .copy-button:hover,
        .campo-invitations .copy-button:focus-visible {
            border-color: color-mix(in srgb, var(--ui-color-primary) 38%, transparent);
            background: var(--ui-color-primary-soft);
            color: var(--access-primary-dark);
            outline: none;
        }

        .campo-invitations .copy-button i {
            font-size: .75rem;
        }

        .campo-invitations .dialog-actions {
            display: flex;
            flex-wrap: wrap;
            justify-content: flex-end;
            gap: .42rem;
            padding: .68rem .82rem .82rem;
            border-top: 1px solid var(--access-border);
            background: var(--access-soft);
        }

        .campo-invitations .loading {
            position: fixed;
            z-index: 3000;
            inset: 0;
            display: none;
            place-items: center;
            padding: 1rem;
            background: color-mix(in srgb, var(--ui-color-canvas) 82%, transparent);
            backdrop-filter: blur(5px);
        }

        .campo-invitations .loading.show {
            display: grid;
        }

        .campo-invitations .loading-card {
            display: grid;
            min-width: 160px;
            place-items: center;
            gap: .48rem;
            padding: .82rem 1rem;
            border: 1px solid var(--access-border);
            border-radius: 13px;
            background: var(--access-surface);
            color: var(--access-secondary);
            font-size: .65rem;
            font-weight: 760;
            box-shadow: var(--access-shadow);
            text-align: center;
        }

        .campo-invitations .loading-card i {
            color: var(--access-primary-dark);
            font-size: 1.5rem;
            animation: loading-spin .75s linear infinite;
        }

        @keyframes loading-spin {
            to {
                transform: rotate(360deg);
            }
        }

        @keyframes dialog-enter {
            from {
                opacity: 0;
                transform: translateY(8px) scale(.985);
            }

            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        @media (max-width: 820px) {
            .campo-invitations .access-summary {
                grid-template-columns: 1fr 1fr;
            }

            .campo-invitations .summary-card:last-child {
                grid-column: 1 / -1;
            }

            .campo-invitations .access-section-head {
                align-items: stretch;
                flex-direction: column;
            }

            .campo-invitations .create-panel {
                width: 100%;
            }

            .campo-invitations .field {
                flex: 1;
            }
        }

        @media (max-width: 620px) {
            .campo-invitations .access-page {
                width: min(100% - 20px, 1020px);
                padding-top:
                    max(10px, env(safe-area-inset-top));
            }

            .campo-invitations .access-header {
                grid-template-columns: auto minmax(0, 1fr);
                padding: .68rem;
                border-radius: 13px;
            }

            .campo-invitations .access-header-state {
                position: absolute;
                top: .64rem;
                right: .64rem;
                width: 34px;
                min-width: 34px;
                height: 34px;
                justify-content: center;
                padding: 0;
                border-radius: 10px;
            }

            .campo-invitations .access-header-state span {
                display: none;
            }

            .campo-invitations .access-header-copy {
                padding-right: 2.5rem;
            }

            .campo-invitations .access-header p {
                white-space: normal;
            }

            .campo-invitations .access-summary {
                grid-template-columns: 1fr;
            }

            .campo-invitations .summary-card:last-child {
                grid-column: auto;
            }

            .campo-invitations .create-panel {
                align-items: stretch;
                flex-direction: column;
            }

            .campo-invitations .field {
                width: 100%;
            }

            .campo-invitations .create-panel .btn {
                width: 100%;
            }

            .campo-invitations .access-list {
                padding: .5rem;
            }

            .campo-invitations .access-row {
                grid-template-columns: auto minmax(0, 1fr);
                align-items: start;
                padding: .58rem;
            }

            .campo-invitations .access-row > .btn {
                grid-column: 1 / -1;
                width: 100%;
            }

            .campo-invitations .row-copy > span {
                overflow: visible;
                text-overflow: clip;
                white-space: normal;
            }

            .campo-invitations .dialog-actions {
                align-items: stretch;
                flex-direction: column-reverse;
            }

            .campo-invitations .dialog-actions .btn {
                width: 100%;
            }
        }

        @media (max-width: 390px) {
            .campo-invitations .access-page {
                width: min(100% - 16px, 1020px);
            }

            .campo-invitations .access-header-icon {
                width: 37px;
                height: 37px;
            }

            .campo-invitations .access-header h1 {
                font-size: .98rem;
            }

            .campo-invitations .access-header p {
                font-size: .61rem;
            }

            .campo-invitations .dialog-header,
            .campo-invitations .dialog-body {
                padding: .7rem;
            }

            .campo-invitations .dialog-actions {
                padding: .62rem .7rem .7rem;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .campo-invitations *,
            .campo-invitations *::before,
            .campo-invitations *::after {
                scroll-behavior: auto !important;
                animation-duration: .01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: .01ms !important;
            }
        }

        .campo-invitations {
            grid-column: 1 / -1;
            min-width: 0;
}

        .campo-invitations .access-page {
            width: min(100%, 1020px);
            padding-top: 0;
}
</style>
@endpush

@section('content')
<div class="campo-invitations">
    <div
        class="loading"
        id="loading"
        role="status"
        aria-live="polite"
        aria-hidden="true"
    >
        <div class="loading-card">
            <i class="ph ph-spinner-gap" aria-hidden="true"></i>
            <span id="loading-label">Processando...</span>
        </div>
    </div>

    <div class="access-page">
        <header class="access-header">
            <span class="access-header-icon" aria-hidden="true">
                <i class="ph-duotone ph-link"></i>
            </span>

            <div class="access-header-copy">
                <div class="access-kicker">
                    <i class="ph-duotone ph-shield-check" aria-hidden="true"></i>
                    Convites protegidos
                </div>

                <h1>Links de acesso</h1>

                <p>{{ $targetLabel }}</p>
            </div>

            <span class="access-header-state">
                <i class="ph ph-lock-key" aria-hidden="true"></i>
                <span>Dados protegidos</span>
            </span>
        </header>

        <div class="access-content">
            <div
                class="message"
                id="message"
                role="status"
                aria-live="polite"
            >
                <i
                    class="ph ph-info"
                    id="message-icon"
                    aria-hidden="true"
                ></i>

                <span id="message-text"></span>
            </div>

            <section
                class="access-summary"
                aria-label="Resumo dos convites"
            >
                <article class="summary-card">
                    <span class="summary-icon" aria-hidden="true">
                        <i class="ph-duotone ph-files"></i>
                    </span>

                    <div class="summary-copy">
                        <span>Total emitido</span>
                        <strong>{{ $totalInvitations }}</strong>
                    </div>
                </article>

                <article class="summary-card is-active">
                    <span class="summary-icon" aria-hidden="true">
                        <i class="ph-duotone ph-clock-countdown"></i>
                    </span>

                    <div class="summary-copy">
                        <span>Ativos</span>
                        <strong>{{ $activeInvitations }}</strong>
                    </div>
                </article>

                <article class="summary-card is-used">
                    <span class="summary-icon" aria-hidden="true">
                        <i class="ph-duotone ph-check-circle"></i>
                    </span>

                    <div class="summary-copy">
                        <span>Consumidos</span>
                        <strong>{{ $consumedInvitations }}</strong>
                    </div>
                </article>
            </section>

            <section class="access-section">
                <header class="access-section-head">
                    <div class="section-heading">
                        <span class="section-icon" aria-hidden="true">
                            <i class="ph-duotone ph-user-plus"></i>
                        </span>

                        <div>
                            <h2>Convites emitidos</h2>

                            <p>
                                Gere um link temporário e acompanhe sua utilização.
                            </p>
                        </div>
                    </div>

                    <div class="create-panel">
                        <div class="field">
                            <label for="invite-ttl">Validade</label>

                            <select id="invite-ttl">
                                <option value="24" selected>
                                    24 horas
                                </option>

                                <option value="36">
                                    36 horas
                                </option>

                                <option value="48">
                                    48 horas
                                </option>
                            </select>
                        </div>

                        <button
                            type="button"
                            class="btn"
                            id="new-invite"
                        >
                            <i class="ph ph-plus" aria-hidden="true"></i>
                            Gerar link
                        </button>
                    </div>
                </header>

                <div class="access-list">
                    @forelse($invitations as $invitation)
                        @php
                            $status = strtolower(
                                (string) $invitation->status
                            );

                            $statusLabel = match ($status) {
                                'pending' => 'Pendente',
                                'claimed' => 'Reivindicado',
                                'consumed' => 'Consumido',
                                'used' => 'Utilizado',
                                'revoked' => 'Revogado',
                                'expired' => 'Expirado',
                                default => ucfirst($status),
                            };

                            $statusIcon = match ($status) {
                                'pending' => 'ph-clock-countdown',
                                'claimed' => 'ph-user-check',
                                'consumed', 'used' => 'ph-check-circle',
                                'revoked' => 'ph-prohibit',
                                'expired' => 'ph-hourglass-high',
                                default => 'ph-link',
                            };

                            $canRevoke = in_array(
                                $status,
                                ['pending', 'claimed'],
                                true
                            );
                        @endphp

                        <article
                            class="access-row status-{{ $status }}"
                            data-invitation="{{ $invitation->id }}"
                        >
                            <span class="row-icon" aria-hidden="true">
                                <i class="ph {{ $statusIcon }}"></i>
                            </span>

                            <div class="row-copy">
                                <div class="row-title-line">
                                    <strong>
                                        Convite de
                                        {{ $invitation->created_at->format('d/m/Y H:i') }}
                                    </strong>

                                    <span class="status-badge">
                                        <i
                                            class="ph {{ $statusIcon }}"
                                            aria-hidden="true"
                                        ></i>

                                        {{ $statusLabel }}
                                    </span>
                                </div>

                                <span>
                                    Criado por
                                    {{ $issuerNames[$invitation->issued_by_user_id]
                                        ?? 'Membro não identificado' }}

                                    · Expira em
                                    {{ $invitation->expires_at->format('d/m/Y H:i') }}

                                    @if($invitation->consumed_at)
                                        · Consumido em
                                        {{ $invitation->consumed_at->format('d/m/Y H:i') }}
                                    @endif
                                </span>
                            </div>

                            @if($canRevoke)
                                <button
                                    type="button"
                                    class="btn secondary danger revoke"
                                    data-id="{{ $invitation->id }}"
                                    data-label="Convite de {{ $invitation->created_at->format('d/m/Y H:i') }}"
                                >
                                    <i class="ph ph-prohibit" aria-hidden="true"></i>
                                    Revogar
                                </button>
                            @endif
                        </article>
                    @empty
                        <div class="empty">
                            <div>
                                <span class="empty-icon" aria-hidden="true">
                                    <i class="ph-duotone ph-link-break"></i>
                                </span>

                                <strong>Nenhum convite emitido</strong>

                                <p>
                                    Selecione a validade e gere um link temporário
                                    para iniciar o acesso.
                                </p>
                            </div>
                        </div>
                    @endforelse
                </div>
            </section>
        </div>
    </div>

    <dialog
        class="access-dialog"
        id="invite-modal"
        aria-labelledby="invite-modal-title"
    >
        <div class="dialog-panel">
            <header class="dialog-header">
                <span class="dialog-icon" aria-hidden="true">
                    <i class="ph-duotone ph-link-simple"></i>
                </span>

                <div class="dialog-heading">
                    <h2 id="invite-modal-title">Convite criado</h2>

                    <p>
                        Copie e envie as duas informações com segurança.
                    </p>
                </div>

                <button
                    type="button"
                    class="dialog-close"
                    id="invite-modal-close"
                    aria-label="Fechar"
                >
                    <i class="ph ph-x" aria-hidden="true"></i>
                </button>
            </header>

            <div class="dialog-body">
                <div class="dialog-notice">
                    <i class="ph ph-warning-circle" aria-hidden="true"></i>

                    <span>
                        Envie o link e o código por canais diferentes.
                        Por segurança, estes dados não poderão ser exibidos
                        novamente após fechar esta janela.
                    </span>
                </div>

                <section class="secret-card">
                    <header class="secret-card-head">
                        <strong>
                            <i class="ph ph-link" aria-hidden="true"></i>
                            Link de acesso
                        </strong>

                        <button
                            type="button"
                            class="copy-button"
                            id="copy-link"
                        >
                            <i class="ph ph-copy" aria-hidden="true"></i>
                            Copiar
                        </button>
                    </header>

                    <code id="invite-link"></code>
                </section>

                <section class="secret-card">
                    <header class="secret-card-head">
                        <strong>
                            <i class="ph ph-password" aria-hidden="true"></i>
                            Código de confirmação
                        </strong>

                        <button
                            type="button"
                            class="copy-button"
                            id="copy-code"
                        >
                            <i class="ph ph-copy" aria-hidden="true"></i>
                            Copiar
                        </button>
                    </header>

                    <code id="invite-code"></code>
                </section>
            </div>

            <footer class="dialog-actions">
                <button
                    type="button"
                    class="btn secondary"
                    id="share-link"
                >
                    <i class="ph ph-share-network" aria-hidden="true"></i>
                    Enviar link
                </button>

                <button
                    type="button"
                    class="btn"
                    id="close-modal"
                >
                    <i class="ph ph-check" aria-hidden="true"></i>
                    Concluir
                </button>
            </footer>
        </div>
    </dialog>

    <dialog
        class="access-dialog"
        id="revoke-modal"
        aria-labelledby="revoke-modal-title"
    >
        <div class="dialog-panel is-danger">
            <header class="dialog-header">
                <span class="dialog-icon" aria-hidden="true">
                    <i class="ph-duotone ph-warning"></i>
                </span>

                <div class="dialog-heading">
                    <h2 id="revoke-modal-title">Revogar convite</h2>

                    <p id="revoke-modal-subtitle">
                        Confirme a revogação deste link de acesso.
                    </p>
                </div>

                <button
                    type="button"
                    class="dialog-close"
                    id="revoke-modal-close"
                    aria-label="Fechar"
                >
                    <i class="ph ph-x" aria-hidden="true"></i>
                </button>
            </header>

            <div class="dialog-body">
                <div class="dialog-warning">
                    <i class="ph ph-warning-circle" aria-hidden="true"></i>

                    <span>
                        O link deixará de funcionar imediatamente.
                        Esta ação não pode ser desfeita.
                    </span>
                </div>
            </div>

            <footer class="dialog-actions">
                <button
                    type="button"
                    class="btn secondary"
                    id="cancel-revoke"
                >
                    Manter convite
                </button>

                <button
                    type="button"
                    class="btn danger"
                    id="confirm-revoke"
                >
                    <i class="ph ph-prohibit" aria-hidden="true"></i>
                    Revogar convite
                </button>
            </footer>
        </div>
    </dialog>
</div>
@endsection

@push('scripts')
<script>
        (() => {
            const csrf =
                document
                    .querySelector('meta[name="csrf-token"]')
                    ?.content || '';

            const inviteModal =
                document.getElementById('invite-modal');

            const revokeModal =
                document.getElementById('revoke-modal');

            const loading =
                document.getElementById('loading');

            const loadingLabel =
                document.getElementById('loading-label');

            const message =
                document.getElementById('message');

            const messageIcon =
                document.getElementById('message-icon');

            const messageText =
                document.getElementById('message-text');

            const inviteLink =
                document.getElementById('invite-link');

            const inviteCode =
                document.getElementById('invite-code');

            const revokeSubtitle =
                document.getElementById('revoke-modal-subtitle');

            let currentInvitationId = null;
            let selectedInvitationId = null;

            const invitationUrl = id =>
                @json($sentUrlTemplate)
                    .replace('__ID__', id);

            function busy(value, label = 'Processando...') {
                loading.classList.toggle('show', value);
                loading.setAttribute(
                    'aria-hidden',
                    value ? 'false' : 'true'
                );

                loadingLabel.textContent = label;
            }

            function showMessage(
                text,
                type = 'error'
            ) {
                const iconClass = {
                    error: 'ph-warning-circle',
                    success: 'ph-check-circle',
                    warning: 'ph-warning',
                    info: 'ph-info',
                }[type] || 'ph-info';

                message.className = `message show ${type}`;
                messageIcon.className = `ph ${iconClass}`;
                messageText.textContent =
                    text
                    || 'Não foi possível concluir a operação.';

                message.scrollIntoView({
                    behavior: 'smooth',
                    block: 'nearest',
                });
            }

            function clearMessage() {
                message.className = 'message';
                messageText.textContent = '';
            }

            async function readJson(response) {
                const raw = await response.text();

                if (!raw) {
                    return {};
                }

                try {
                    return JSON.parse(raw);
                } catch {
                    return {};
                }
            }

            async function copyText(
                value,
                successMessage
            ) {
                if (!value) {
                    throw new Error(
                        'Não há conteúdo disponível para copiar.'
                    );
                }

                if (
                    navigator.clipboard
                    && window.isSecureContext
                ) {
                    await navigator.clipboard.writeText(value);
                } else {
                    const textarea =
                        document.createElement('textarea');

                    textarea.value = value;
                    textarea.setAttribute('readonly', '');
                    textarea.style.position = 'fixed';
                    textarea.style.opacity = '0';

                    document.body.appendChild(textarea);
                    textarea.select();

                    const copied =
                        document.execCommand('copy');

                    textarea.remove();

                    if (!copied) {
                        throw new Error(
                            'O navegador não permitiu copiar automaticamente.'
                        );
                    }
                }

                showMessage(successMessage, 'success');
            }

            function closeInviteAndReload() {
                if (inviteModal.open) {
                    inviteModal.close();
                }

                window.location.reload();
            }

            document
                .getElementById('new-invite')
                .addEventListener(
                    'click',
                    async () => {
                        busy(true, 'Gerando link de acesso...');
                        clearMessage();

                        try {
                            const response = await fetch(
                                @json($storeUrl),
                                {
                                    method: 'POST',
                                    credentials: 'same-origin',
                                    headers: {
                                        Accept: 'application/json',
                                        'Content-Type': 'application/json',
                                        'X-CSRF-TOKEN': csrf,
                                        'X-Requested-With': 'XMLHttpRequest',
                                    },
                                    body: JSON.stringify({
                                        expires_in_hours: Number(
                                            document
                                                .getElementById('invite-ttl')
                                                .value
                                        ),
                                    }),
                                }
                            );

                            const data = await readJson(response);

                            if (!response.ok) {
                                const firstValidationError =
                                    Object
                                        .values(data.errors || {})
                                        .flat()
                                        .find(Boolean);

                                throw new Error(
                                    data.message
                                    || firstValidationError
                                    || 'Não foi possível criar o convite.'
                                );
                            }

                            if (
                                !data.id
                                || !data.link
                                || !data.code
                            ) {
                                throw new Error(
                                    'O servidor não retornou todos os dados do convite.'
                                );
                            }

                            currentInvitationId = data.id;
                            inviteLink.textContent = data.link;
                            inviteCode.textContent = data.code;

                            inviteModal.showModal();
                        } catch (error) {
                            showMessage(error.message, 'error');
                        } finally {
                            busy(false);
                        }
                    }
                );

            document
                .getElementById('copy-link')
                .addEventListener(
                    'click',
                    async () => {
                        try {
                            await copyText(
                                inviteLink.textContent.trim(),
                                'Link copiado.'
                            );
                        } catch (error) {
                            showMessage(error.message, 'error');
                        }
                    }
                );

            document
                .getElementById('copy-code')
                .addEventListener(
                    'click',
                    async () => {
                        try {
                            await copyText(
                                inviteCode.textContent.trim(),
                                'Código copiado.'
                            );
                        } catch (error) {
                            showMessage(error.message, 'error');
                        }
                    }
                );

            document
                .getElementById('share-link')
                .addEventListener(
                    'click',
                    async () => {
                        const link =
                            inviteLink.textContent.trim();

                        try {
                            if (navigator.share) {
                                await navigator.share({
                                    title:
                                        'Link de acesso ao SGC',

                                    text:
                                        'Use este link para iniciar seu acesso. '
                                        + 'O código será enviado separadamente.',

                                    url: link,
                                });
                            } else {
                                await copyText(
                                    link,
                                    'Compartilhamento indisponível. O link foi copiado.'
                                );
                            }

                            if (currentInvitationId) {
                                const response = await fetch(
                                    invitationUrl(
                                        currentInvitationId
                                    ),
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

                                if (!response.ok) {
                                    /*
                                     * O compartilhamento já ocorreu.
                                     * A falha ao registrar o envio não deve
                                     * apagar os dados exibidos ao usuário.
                                     */
                                }
                            }
                        } catch (error) {
                            if (error.name !== 'AbortError') {
                                showMessage(
                                    'Não foi possível compartilhar o link.',
                                    'error'
                                );
                            }
                        }
                    }
                );

            document
                .getElementById('close-modal')
                .addEventListener(
                    'click',
                    closeInviteAndReload
                );

            document
                .getElementById('invite-modal-close')
                .addEventListener(
                    'click',
                    closeInviteAndReload
                );

            document
                .querySelectorAll('.revoke')
                .forEach(button => {
                    button.addEventListener(
                        'click',
                        () => {
                            selectedInvitationId =
                                button.dataset.id || null;

                            const label =
                                button.dataset.label
                                || 'este convite';

                            revokeSubtitle.textContent =
                                `Você está prestes a revogar ${label}.`;

                            revokeModal.showModal();
                        }
                    );
                });

            document
                .getElementById('revoke-modal-close')
                .addEventListener(
                    'click',
                    () => revokeModal.close()
                );

            document
                .getElementById('cancel-revoke')
                .addEventListener(
                    'click',
                    () => revokeModal.close()
                );

            document
                .getElementById('confirm-revoke')
                .addEventListener(
                    'click',
                    async () => {
                        if (!selectedInvitationId) {
                            revokeModal.close();

                            showMessage(
                                'Não foi possível identificar o convite.',
                                'error'
                            );

                            return;
                        }

                        busy(true, 'Revogando convite...');

                        const url =
                            @json($revokeUrlTemplate)
                                .replace(
                                    '__ID__',
                                    selectedInvitationId
                                );

                        try {
                            const response = await fetch(
                                url,
                                {
                                    method: 'DELETE',
                                    credentials: 'same-origin',
                                    headers: {
                                        Accept: 'application/json',
                                        'X-CSRF-TOKEN': csrf,
                                        'X-Requested-With': 'XMLHttpRequest',
                                    },
                                }
                            );

                            const data = await readJson(response);

                            if (!response.ok) {
                                throw new Error(
                                    data.message
                                    || 'Não foi possível revogar o convite.'
                                );
                            }

                            window.location.reload();
                        } catch (error) {
                            busy(false);
                            revokeModal.close();
                            showMessage(error.message, 'error');
                        }
                    }
                );

            revokeModal.addEventListener(
                'close',
                () => {
                    selectedInvitationId = null;
                }
            );

            inviteModal.addEventListener(
                'cancel',
                event => {
                    event.preventDefault();
                    closeInviteAndReload();
                }
            );

            revokeModal.addEventListener(
                'cancel',
                event => {
                    event.preventDefault();
                    revokeModal.close();
                }
            );
        })();
    </script>
@endpush
