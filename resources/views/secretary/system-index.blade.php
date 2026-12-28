@extends('layouts.campo')

@section('title', 'PDFs do sistema')
@section('page-title', 'PDFs do sistema')

@php
    $bentoNavigation = \App\Support\PortalNavigation::make('secretary', 'system', $tenant->slug);
    $groups = collect($definitions)->groupBy(function ($entry, $key) {
        if ($entry['type'] === 'receipt' || preg_match('/receipt|service_execution/', $key)) return 'Comprovantes e recibos';
        if ($entry['type'] === 'contract' || preg_match('/sheet|folha|term|service_order/', $key)) return 'Formulários e termos';
        return 'Relatórios e demonstrativos';
    }, preserveKeys: true);
@endphp

@section('content')
@include('secretary.workspace-style')
<main class="secretary-workspace mx-auto grid max-w-5xl gap-4">
    <header class="secretary-heading secretary-panel">
        <a class="secretary-heading-icon" href="{{ route('secretary.index', ['tenant' => $tenant->slug]) }}" aria-label="Voltar aos documentos da organização"><i class="ph ph-arrow-left" aria-hidden="true"></i></a>
        <div class="secretary-heading-main">
            <h1>Documentos do sistema</h1>
            <p>Relatórios, comprovantes e formulários gerados pelo Sinorb.</p>
        </div>
        <a class="secretary-action" href="{{ route('secretary.library.index', ['tenant' => $tenant->slug]) }}">
            <i class="ph ph-books" aria-hidden="true"></i> Biblioteca global
        </a>
    </header>
    <nav class="flex flex-wrap gap-2" aria-label="Categorias de PDFs">
        @foreach($groups as $label => $entries)
            <a class="secretary-action" href="#{{ \Illuminate\Support\Str::slug($label) }}">{{ $label }}</a>
        @endforeach
    </nav>
    @foreach($groups as $label => $entries)
        <section class="grid scroll-mt-24 gap-2" id="{{ \Illuminate\Support\Str::slug($label) }}">
            <h2 class="font-bold">{{ $label }}</h2>
            <div class="secretary-panel divide-y divide-[var(--color-border)]">
                @foreach($entries as $key => $definition)
                    @php $variants = $configured[$key] ?? collect(); @endphp
                    <article class="grid gap-2 p-4">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div class="min-w-0 flex-1">
                                <h3 class="text-sm font-semibold">{{ $definition['label'] }}</h3>
                                <p class="mt-1 text-sm text-[var(--color-text-secondary)]">{{ $definition['description'] }}</p>
                            </div>
                            @if($canManage)
                                <a class="secretary-action" href="{{ $variants->count() === 1 ? route('secretary.templates.edit', ['tenant' => $tenant->slug, 'template' => $variants->first()]) : route('secretary.system.edit', ['tenant' => $tenant->slug, 'key' => $key]) }}">
                                    <i class="ph ph-sliders-horizontal" aria-hidden="true"></i> {{ $variants->count() > 1 ? 'Nova configuração' : 'Configurar' }}
                                </a>
                            @endif
                        </div>
                        @if($canManage && $variants->count() > 1)
                            <ul class="flex flex-wrap gap-2">
                                @foreach($variants as $variant)
                                    <li><a class="rounded-lg bg-[var(--color-bg)] px-3 py-2 text-sm underline" href="{{ route('secretary.templates.edit', ['tenant' => $tenant->slug, 'template' => $variant]) }}">{{ $variant->name }}{{ $variant->project_type ? ' · '.$variant->project_type : '' }}{{ $variant->is_active ? '' : ' · Inativo' }}</a></li>
                                @endforeach
                            </ul>
                        @endif
                    </article>
                @endforeach
            </div>
        </section>
    @endforeach
</main>
@endsection
