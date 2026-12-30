@extends('layouts.campo')

@section('title', 'Meus projetos')
@section('page-title', 'Meus projetos')
@section('user-role', 'Associado')

@include('associate._campo')

@section('content')
<main class="member-page ui-page" data-associate-page="projects">
    <header class="ledger-hero">
        <div class="ledger-hero-main">
            <span class="ledger-hero-icon" aria-hidden="true">
                <i class="ph-duotone ph-folder-open"></i>
            </span>
            <div class="ledger-hero-copy">
                <span class="ledger-hero-eyebrow">Projetos de venda</span>
                <h1>Meus projetos</h1>
                <p>Consulte seus limites, gráficos, entregas, preços e comprovantes em cada projeto.</p>
            </div>
        </div>
        <div class="ledger-hero-actions">
            <a class="ledger-hero-btn" href="{{ route('associate.deliveries', $portalRoute) }}">
                <i class="ph ph-package" aria-hidden="true"></i>
                Minhas entregas
            </a>
            <a class="ledger-hero-btn" href="{{ route('associate.ledger', $portalRoute) }}">
                <i class="ph ph-wallet" aria-hidden="true"></i>
                Meu extrato
            </a>
        </div>
    </header>
    <form class="member-panel member-filter" data-project-filters method="GET" action="{{ route('associate.projects', $portalRoute) }}">
        <label>Buscar projeto<input type="search" name="search" maxlength="80" placeholder="Nome do projeto ou cliente"></label>
        <label>Situação
            <select name="status">
                @foreach(['active' => 'Em andamento', 'history' => 'Histórico', 'all' => 'Todos', 'suspended' => 'Suspensos', 'deliveries_closed' => 'Entregas encerradas', 'completed' => 'Concluídos', 'cancelled' => 'Cancelados', 'archived' => 'Arquivados'] as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <button class="member-button" type="submit">Buscar</button>
        <button class="member-button member-button--quiet" type="button" data-project-clear>Limpar</button>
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
