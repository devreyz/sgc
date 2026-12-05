@extends('layouts.security-public', ['redirectAuthenticatedUsers' => false])
@section('title', 'Portal do associado')
@section('brand-description', 'Consulta do associado')
@section('heading')
    <h1>{{ $organizationName }}</h1>
    <p>Portal de consulta do associado · Somente leitura</p>
@endsection
@section('content')
@php
    $money = static fn ($value) => 'R$ '.number_format((float)$value,2,',','.');
    $sections = ['overview'=>'Resumo','contributions'=>'Contribuições','deliveries'=>'Entregas','services'=>'Serviços','payments'=>'Recebimentos','receipts'=>'Comprovantes','history'=>'Histórico','card'=>'Identificação'];
@endphp
<div class="grid gap-4 min-w-0">
    <div class="relative overflow-hidden rounded-2xl bg-[#17392c] p-4 text-white">
        <span aria-hidden="true" class="pointer-events-none absolute -right-12 -top-16 h-40 w-40 rounded-full border border-white/20"></span>
        <span aria-hidden="true" class="pointer-events-none absolute -right-16 -top-20 h-56 w-56 rounded-full border border-white/20"></span>
        <p class="text-xs text-white/80">Matrícula {{ $member['number'] }}</p>
        <h2 class="mt-1 break-words text-xl font-bold">Olá, {{ explode(' ',trim($member['name']))[0] }}</h2>
    </div>
    <nav class="flex gap-2 overflow-x-auto pb-1" aria-label="Consultas do associado">
        @foreach($sections as $key => $label)
            @continue($key === 'contributions' && !$showContributions)
            <a href="{{ route('member-card.portal',['section'=>$key]) }}" @if($section===$key) aria-current="page" @endif class="shrink-0 whitespace-nowrap rounded-xl border px-3 py-2 text-sm font-semibold" style="{{ $section===$key ? 'background:#d6f477;color:#17392c;border-color:transparent;' : 'border-color:var(--security-border);color:var(--security-text);' }}">{{ $label }}</a>
        @endforeach
    </nav>
    @if($section==='overview')
        <div class="grid gap-2 sm:grid-cols-3">
            @foreach(['paid'=>'Recebido','receivable'=>'A receber','unbilled'=>'Aguardando emissão'] as $key=>$label)
                <article class="rounded-xl border p-3" style="border-color:var(--security-border)"><p class="text-xs" style="color:var(--security-text-muted)">{{ $label }}</p><strong class="mt-1 block text-lg">{{ $money($summary[$key] ?? 0) }}</strong></article>
            @endforeach
        </div>
        @if($contributionDue->isNotEmpty())
            <section class="grid gap-2 rounded-xl border p-3" style="border-color:var(--security-border)">
                <div class="flex items-center justify-between gap-2"><h2 class="font-bold">Contribuições a pagar</h2><a href="{{ route('member-card.portal',['section'=>'contributions']) }}">Ver todas</a></div>
                @foreach($contributionDue as $charge)
                    <p class="flex flex-wrap justify-between gap-2 text-sm"><span>Vencimento {{ $charge->due_on->format('d/m/Y') }}</span><strong>{{ $money($charge->balanceCents()/100) }}</strong></p>
                @endforeach
            </section>
        @endif
    @elseif($section==='card')
        <dl class="campo-verification-details">
            <div><dt>Nome</dt><dd>{{ $member['name'] }}</dd></div>
            <div><dt>Matrícula</dt><dd>{{ $member['number'] }}</dd></div>
            <div><dt>CPF / CNPJ protegido</dt><dd>{{ $member['document'] }}</dd></div>
            <div><dt>Admissão</dt><dd>{{ $member['admission'] ?? '—' }}</dd></div>
        </dl>
        <p class="text-xs">Para consultar dados cadastrais completos ou emitir uma nova carteira, utilize o acesso forte ou procure a organização.</p>
    @else
        <section class="grid gap-2">
            <h2 class="text-base font-bold">{{ $sections[$section] }}</h2>
            @forelse($items as $item)
                <article class="grid gap-1 rounded-xl border p-3 text-sm" style="border-color:var(--security-border)">
                    @if($section==='contributions')
                        <strong>Contribuição associativa</strong><p>Vencimento {{ $item->due_on->format('d/m/Y') }} · {{ $item->status_label }}</p>
                        <div class="grid grid-cols-3 gap-2 text-xs"><span>Valor<strong class="block">{{ $money($item->amount_cents/100) }}</strong></span><span>Pago<strong class="block">{{ $money($item->paidCents()/100) }}</strong></span><span>Em aberto<strong class="block">{{ $money($item->balanceCents()/100) }}</strong></span></div>
                    @elseif($section==='services')
                        <strong>{{ $item['name'] }}</strong><p>{{ $item['date'] }} · {{ $item['state'] }} · {{ $item['payment'] }}</p>
                        @if($item['amounts'])<p>Total {{ $money($item['amounts']['total']/100) }} · Pago {{ $money($item['amounts']['paid']/100) }} · Em aberto {{ $money($item['amounts']['due']/100) }}</p>@endif
                    @elseif($section==='deliveries')
                        <strong>{{ $item->product?->name }}</strong><p>{{ $item->delivery_date?->format('d/m/Y') }} · {{ number_format((float)$item->quantity,3,',','.') }} {{ $item->product?->unit }}</p>
                    @elseif($section==='payments')
                        <strong>Recebimento</strong><p>{{ $item->payment_date?->format('d/m/Y') }} · {{ $money($item->amount) }}</p>
                    @elseif($section==='receipts')
                        <strong>Comprovante {{ $item->formatted_number }}</strong><p>{{ $item->issued_at?->format('d/m/Y') }} · {{ $money($item->total_net) }}</p>
                    @else
                        <strong>Movimentação</strong><p>{{ $item->transaction_date?->format('d/m/Y') }} · {{ $money($item->amount) }}</p>
                    @endif
                </article>
            @empty<p class="text-sm">Nenhum registro disponível.</p>@endforelse
            @if($items instanceof \Illuminate\Contracts\Pagination\Paginator)<div>{{ $items->appends(['section'=>$section])->links() }}</div>@endif
        </section>
    @endif
    <footer class="grid gap-2 border-t pt-3" style="border-color:var(--security-border)">
        <a href="{{ route('login') }}" class="text-sm">Entrar com autenticação forte</a>
        <form method="post" action="{{ route('member-card.logout') }}">@csrf<button class="btn secondary" type="submit">Sair</button></form>
    </footer>
</div>
@push('scripts')<script>window.addEventListener('pageshow',e=>{if(e.persisted)location.reload()});</script>@endpush
@endsection
