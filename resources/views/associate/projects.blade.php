@extends('layouts.campo')

@section('title', 'Meus projetos')
@section('page-title', 'Meus projetos')
@section('user-role', 'Associado')

@include('associate._campo')

@section('content')
<main class="member-page ui-page" data-associate-page="projects">
    @include('associate._heading', ['headingTitle' => 'Meus projetos', 'headingIcon' => 'ph-folder-open', 'headingDescription' => 'Consulte os limites, preços e registros de cada projeto.'])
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
