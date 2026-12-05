@extends('layouts.campo')
@section('title', 'Carteirinhas')
@section('page-title', 'Carteirinhas')
@include('associate._campo')

@section('content')
<div class="member-page">
    @include('associate._heading', ['headingTitle' => 'Carteirinhas', 'headingIcon' => 'ph-identification-card'])
    <section class="member-panel" aria-labelledby="associate-list">
        <div class="member-panel-heading"><h2 id="associate-list">Sócios da organização</h2><span>{{ $associates->total() }} encontrados</span></div>
        <form action="{{ route('member-card.index', $tenant->slug) }}" method="get" class="grid gap-3 sm:grid-cols-3">
            <label class="grid gap-1">Nome ou matrícula<input type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="Buscar sócio"></label>
            <label class="grid gap-1">Situação<select name="status">
                <option value="">Todas</option>
                <option value="active" @selected($status === 'active')>Carteira ativa</option>
                <option value="pending" @selected($status === 'pending')>Sem carteira ativa</option>
            </select></label>
            <div class="member-actions self-end">
                <button class="member-button" type="submit"><i class="ph ph-magnifying-glass" aria-hidden="true"></i> Buscar</button>
                @if($search || $status)<a class="member-text-link" href="{{ route('member-card.index', $tenant->slug) }}">Limpar filtros</a>@endif
            </div>
        </form>
    </section>
    <div class="member-panel grid gap-3">
        @forelse($associates as $associate)
            <a class="flex min-w-0 items-center justify-between gap-3 border-b pb-3 last:border-b-0" style="border-color:var(--member-line)" href="{{ route('member-card.admin', ['tenant' => $tenant->slug, 'associate' => $associate->id]) }}">
                <div class="min-w-0">
                    <strong class="break-words">{{ $associate->card_member_name ?: ($associate->nickname ?: 'Sócio sem nome') }}</strong>
                    <p class="text-sm">{{ \App\Services\MemberCardPdf::membershipNumber($associate) }} · {{ $associate->active_card_id ? 'Carteira ativa' : 'Sem carteira ativa' }}</p>
                </div>
                <i class="ph ph-caret-right shrink-0" aria-hidden="true"></i>
            </a>
        @empty
            <p>Nenhum sócio encontrado.</p>
        @endforelse
        {{ $associates->links() }}
    </div>
</div>
@endsection
