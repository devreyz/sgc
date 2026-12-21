@extends('layouts.campo')

@section('title', 'Carteirinhas')
@section('page-title', 'Carteirinhas')

@section('content')
<div class="col-span-full"><div class="ui-page mx-auto grid w-full max-w-6xl gap-4">
    <x-member-card.header title="Carteirinhas" :subtitle="$tenant->name" />

    <section class="ui-section" aria-labelledby="associate-list">
        <header class="ui-section__header">
            <div class="ui-section__heading">
                <span class="ui-icon-box" data-tone="success"><i class="ph-duotone ph-users" aria-hidden="true"></i></span>
                <div class="ui-section__copy"><h2 id="associate-list">Sócios da organização</h2><p>{{ $associates->total() }} {{ $associates->total() === 1 ? 'sócio encontrado' : 'sócios encontrados' }}</p></div>
            </div>
        </header>
        <form action="{{ route('member-card.index', $tenant->slug) }}" method="get" class="ui-section__body grid gap-3 border-b border-[var(--ui-color-border)] sm:grid-cols-[minmax(0,1fr)_minmax(0,.6fr)_auto]">
            <label class="ui-field col-span-1"><span class="ui-label">Nome ou matrícula</span><input class="ui-input" type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="Buscar sócio"></label>
            <label class="ui-field col-span-1"><span class="ui-label">Situação</span>
                <select class="ui-select" name="status">
                    <option value="">Todas</option>
                    <option value="active" @selected($status === 'active')>Carteira ativa</option>
                    <option value="pending" @selected($status === 'pending')>Sem carteira ativa</option>
                </select>
            </label>
            <div class="flex flex-wrap items-center gap-2 self-end">
                <button class="ui-btn ui-btn--primary" type="submit"><i class="ph ph-magnifying-glass" aria-hidden="true"></i> Buscar</button>
            @if(request()->anyFilled(['q','status']))
                <a href="{{ route('member-card.index', $tenant->slug) }}" class="ui-btn">Limpar filtros</a>
            @endif
                @if($search || $status)<a class="ui-btn ui-btn--ghost" href="{{ route('member-card.index', $tenant->slug) }}">Limpar</a>@endif
            </div>
        </form>

        <div class="divide-y divide-[var(--ui-color-border)]">
            @forelse($associates as $associate)
                @php($name = $associate->card_member_name ?: ($associate->nickname ?: 'Sócio sem nome'))
                <a class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-2 px-4 py-3 text-[var(--ui-color-text)] hover:bg-[var(--ui-color-surface-soft)] sm:flex-nowrap"
                    href="{{ route('member-card.admin', ['tenant' => $tenant->slug, 'associate' => $associate->id]) }}">
                    <x-campo-avatar class="size-10 shrink-0 rounded-xl text-sm" :name="$name" :seed="$associate->id" />
                    <div class="min-w-0 flex-1">
                        <strong class="block break-words text-sm">{{ $name }}</strong>
                        <span class="break-words text-xs text-[var(--ui-color-text-secondary)]">Matrícula {{ \App\Services\MemberCardPdf::membershipNumber($associate) }}</span>
                    </div>
                    <span class="ui-badge ui-badge--dot" data-tone="{{ $associate->active_card_id ? 'success' : 'neutral' }}">{{ $associate->active_card_id ? 'Carteira ativa' : 'Sem carteira ativa' }}</span>
                    <i class="ph ph-caret-right shrink-0" aria-hidden="true"></i>
                </a>
            @empty
                <p class="m-0 p-4 text-sm text-[var(--ui-color-text-secondary)]">Nenhum sócio encontrado.</p>
            @endforelse
        </div>
        @if($associates->hasPages())<footer class="ui-section__footer">{{ $associates->links() }}</footer>@endif
    </section>
</div></div>
@endsection
