@extends('layouts.campo')

@section('title', 'Meus projetos')
@section('page-title', 'Meus projetos')
@section('user-role', 'Associado')

@include('associate._campo')

@section('content')
@php
    $projectStatuses = [
        'active' => 'Em andamento',
        'all' => 'Todos',
        'completed' => 'Concluídos',
        'history' => 'Histórico',
        'deliveries_closed' => 'Entregas encerradas',
        'suspended' => 'Suspensos',
        'cancelled' => 'Cancelados',
        'archived' => 'Arquivados',
    ];
@endphp
<main class="member-page ui-page" data-associate-page="projects">
    <header class="ledger-hero">
        <div class="ledger-hero-main">
            <span class="ledger-hero-icon" aria-hidden="true">
                <i class="ph-duotone ph-folder-open"></i>
            </span>
            <div class="ledger-hero-copy">
                <span class="ledger-hero-eyebrow">Projetos de venda</span>
                <h1>Meus projetos</h1>
                <p>Limites, entregas, preços e comprovantes em um só lugar.</p>
            </div>
        </div>
        <div class="ledger-hero-actions">
            <a class="ledger-hero-btn" href="{{ route('associate.deliveries', $portalRoute) }}">
                <i class="ph ph-package" aria-hidden="true"></i>
                <span>Minhas entregas</span>
            </a>
            <a class="ledger-hero-btn" href="{{ route('associate.ledger', $portalRoute) }}">
                <i class="ph ph-wallet" aria-hidden="true"></i>
                <span>Meu extrato</span>
            </a>
        </div>
    </header>

    <form class="member-panel projects-filter-card" data-project-filters method="GET" action="{{ route('associate.projects', $portalRoute) }}">
        <div class="projects-search-row">
            <div class="projects-search-field">
                <i class="ph ph-magnifying-glass" aria-hidden="true"></i>
                <input
                    type="search"
                    name="search"
                    maxlength="80"
                    autocomplete="off"
                    placeholder="Buscar projeto ou cliente…"
                    aria-label="Buscar projeto ou cliente"
                >
                <button
                    type="button"
                    class="projects-search-clear-inline"
                    data-project-search-clear
                    aria-label="Limpar busca"
                    hidden
                >
                    <i class="ph ph-x" aria-hidden="true"></i>
                </button>
            </div>
            <button class="member-button projects-search-submit" type="submit">
                Buscar
            </button>
        </div>

        <select name="status" hidden aria-hidden="true" tabindex="-1">
            @foreach($projectStatuses as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </select>

        <div class="projects-filter-footer">
            <div class="projects-status-chips" role="group" aria-label="Filtrar por situação">
                @foreach($projectStatuses as $value => $label)
                    <button
                        type="button"
                        @class(['projects-status-chip', 'is-active' => $value === 'active'])
                        data-project-status-chip="{{ $value }}"
                        aria-pressed="{{ $value === 'active' ? 'true' : 'false' }}"
                    >
                        {{ $label }}
                    </button>
                @endforeach
            </div>
            <button
                class="member-button member-button--quiet projects-clear-pill"
                type="button"
                data-project-clear
                hidden
            >
                <i class="ph ph-arrow-counter-clockwise" aria-hidden="true"></i>
                Limpar
            </button>
        </div>
    </form>

    <section class="member-panel">
        <header class="member-panel-heading">
            <h2 data-project-filter-label>Projetos em execução</h2>
            <span class="member-chip projects-result-count" aria-live="polite"></span>
        </header>
        <div data-project-results aria-live="polite"><div class="portal-skeleton"></div></div>
    </section>
</main>
@include('associate._ajax', ['dataUrl' => route('associate.data.projects', $portalRoute)])
@endsection
