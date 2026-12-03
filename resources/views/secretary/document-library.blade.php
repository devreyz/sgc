@extends('layouts.campo')

@section('title', 'Biblioteca global de documentos')
@section('page-title', 'Biblioteca global')

@php($bentoNavigation = \App\Support\PortalNavigation::make('secretary', 'system', $tenant->slug))

@section('content')
@include('secretary.workspace-style')
@php($control = 'min-w-0 rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-2 text-sm')
<main class="secretary-workspace mx-auto grid max-w-5xl gap-4">
    <header class="secretary-heading secretary-panel">
        <a class="secretary-heading-icon" href="{{ route('secretary.system.index', $tenant->slug) }}" aria-label="Voltar aos PDFs do sistema"><i class="ph ph-arrow-left" aria-hidden="true"></i></a>
        <div class="secretary-heading-main"><h1>Biblioteca global</h1><p>Ative modelos por tipo de documento na organização ou em um projeto.</p></div>
    </header>

    @if(session('status'))<p role="status" class="secretary-panel p-3">{{ session('status') }}</p>@endif
    @if($errors->any())<p role="alert" class="secretary-panel p-3">{{ $errors->first() }}</p>@endif

    <section class="secretary-panel grid gap-3 p-4" aria-labelledby="active-presets">
        <h2 id="active-presets" class="font-bold">Modelos ativos</h2>
        @forelse($activations as $activation)
            @php($projectId = $activation->scope === 'organization' ? null : (int) substr($activation->scope, 8))
            @php($scope = $projectId ? ($projectNames[$projectId] ?? 'Projeto indisponível') : 'Organização')
            @php($update = ($updates[$activation->preset->code.':'.$activation->type_key] ?? collect())->first(fn ($version) => $version->version > $activation->preset->version))
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-[var(--color-border)] pt-3">
                <div><strong>{{ $activation->preset->name }}</strong> <span class="text-sm">v{{ $activation->preset->version }} · {{ $scope }}</span></div>
                @if($canManage)
                    <div class="flex flex-wrap gap-2">
                        @if($update && (! $projectId || isset($projectNames[$projectId])))
                            <form method="POST" action="{{ route('secretary.library.activate', [$tenant->slug, $update->id]) }}">
                                @csrf <input type="hidden" name="project_id" value="{{ $projectId }}">
                                <button class="secretary-action" type="submit">Atualizar para v{{ $update->version }}</button>
                            </form>
                        @endif
                        <form method="POST" action="{{ route('secretary.library.deactivate', [$tenant->slug, $activation->id]) }}">
                            @csrf @method('DELETE')
                            <button class="secretary-action" type="submit">Desativar</button>
                        </form>
                    </div>
                @endif
            </div>
        @empty
            <p class="text-sm text-[var(--color-text-secondary)]">Nenhum modelo global ativo.</p>
        @endforelse
        <a class="text-sm underline" href="{{ route('secretary.system.index', $tenant->slug) }}">Gerenciar configurações da organização</a>
    </section>

    <section class="grid gap-3" aria-labelledby="published-presets">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="published-presets" class="font-bold">Modelos publicados</h2>
            <form class="flex flex-wrap gap-2" method="GET">
                <input class="{{ $control }}" name="q" value="{{ $search }}" type="search" maxlength="100" aria-label="Nome ou categoria" placeholder="Nome ou categoria">
                <button class="secretary-action" type="submit">Buscar</button>
            </form>
        </div>
        <div class="secretary-panel divide-y divide-[var(--color-border)]">
            @forelse($presets as $preset)
                <article class="grid gap-2 p-4">
                    <h3 class="font-semibold">{{ $preset->name }} <span class="text-sm font-normal">v{{ $preset->version }}</span></h3>
                    <p class="text-sm text-[var(--color-text-secondary)]">{{ $preset->category }} · {{ $definitions[$preset->type_key]['label'] ?? $preset->type_key }}</p>
                    @if($preset->description)<p class="text-sm">{{ $preset->description }}</p>@endif
                    <div class="flex flex-wrap gap-2">
                        @if(in_array($preset->type_key, $previewable, true))
                            <a class="secretary-action" data-sgc-pdf href="{{ route('secretary.library.preview', [$tenant->slug, $preset->id]) }}">Prévia</a>
                        @endif
                        @if($canManage)
                            <form class="flex flex-wrap gap-2" method="POST" action="{{ route('secretary.library.activate', [$tenant->slug, $preset->id]) }}">
                                @csrf
                                <select class="{{ $control }}" name="project_id" aria-label="Aplicar em">
                                    <option value="">Organização inteira</option>
                                    @foreach($projects as $project)<option value="{{ $project->id }}">{{ $project->title }}</option>@endforeach
                                </select>
                                <button class="secretary-action" type="submit">Ativar como padrão</button>
                            </form>
                        @endif
                    </div>
                </article>
            @empty
                <p class="p-4 text-sm text-[var(--color-text-secondary)]">Nenhum modelo publicado encontrado.</p>
            @endforelse
        </div>
        {{ $presets->links() }}
    </section>
</main>
@endsection
