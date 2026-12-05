@extends('layouts.security-public')
@php($redirectAuthenticatedUsers = false)
@php($cardPalette = \App\Support\MemberCardPalette::for($tenant))
@section('title', 'Portal do associado')
@section('content')
<main class="mx-auto grid w-full max-w-3xl gap-4 p-3 text-green-950">
    <header class="rounded-2xl p-5" style="background:{{ $cardPalette['primary'] }};color:{{ $cardPalette['onPrimary'] }}"><p class="text-sm">{{ $tenant->name }}</p><h1 class="text-xl font-bold">{{ $associate->display_name }}</h1><p class="text-xs">Portal de consulta do associado</p></header>
    <nav class="flex flex-wrap gap-2" aria-label="Consultas do associado">
        @foreach(['overview' => 'Resumo', 'contributions' => 'Contribuições', 'deliveries' => 'Entregas', 'services' => 'Serviços', 'payments' => 'Recebimentos', 'receipts' => 'Comprovantes', 'history' => 'Histórico', 'card' => 'Carteirinha'] as $key => $label)
            @continue($key === 'contributions' && ! app(\App\Services\AssociativeContributions::class)->visibleToMember($tenant->id, $associate->id))
            <a href="{{ route('member-card.portal', ['section' => $key]) }}" @if($section === $key) aria-current="page" @endif class="rounded-lg border border-green-900/20 bg-white px-3 py-2 text-sm">{{ $label }}</a>
        @endforeach
    </nav>
    <section class="grid gap-3 rounded-2xl bg-white p-5">
    @if($section === 'overview')
        <x-contributions.upcoming :charges="$contributionDue" :url="route('member-card.portal', ['section' => 'contributions'])" />
        @foreach(['paid' => 'Recebido', 'receivable' => 'A receber', 'unbilled' => 'Aguardando emissão'] as $key => $label)
            <div class="flex flex-wrap justify-between gap-2 border-b border-green-900/10 py-2"><span>{{ $label }}</span><strong>R$ {{ number_format($summary[$key], 2, ',', '.') }}</strong></div>
        @endforeach
    @elseif($section === 'contributions')
        <x-contributions.charges :charges="$items" />
    @elseif($section === 'card')
        @php($photo = app(\App\Services\MemberCardPdf::class)->photo($associate, $associate->user))
        <div class="flex items-start gap-4">
            @if($photo)<img src="{{ $photo }}" alt="Foto do associado" class="w-24 max-w-full rounded-lg" style="aspect-ratio:3/4;object-fit:contain">@endif
            <div class="min-w-0 break-words"><h2 class="text-lg font-bold">{{ $associate->display_name }}</h2><p>Matrícula {{ \App\Services\MemberCardPdf::membershipNumber($associate) }}</p><p>{{ \App\Support\DocumentMask::forCardOwner($associate->cpf_cnpj) }}</p><p>{{ $associate->district }}</p><p>{{ $associate->city }} / {{ $associate->state }}</p><p>{{ $associate->admission_date?->format('d/m/Y') }}</p></div>
        </div>
    @else
        @forelse($items as $item)
            <article class="grid gap-1 border-b border-green-900/10 py-3 text-sm">
                @if($section === 'services')
                    <h2 class="font-bold">{{ $item['name'] }} · {{ $item['number'] }}</h2><p>{{ $item['date'] }} · {{ $item['state'] }} · {{ $item['payment'] }}</p>
                    @if($item['amounts'])<p>Total R$ {{ number_format($item['amounts']['total']/100,2,',','.') }} · Pago R$ {{ number_format($item['amounts']['paid']/100,2,',','.') }} · Em aberto R$ {{ number_format($item['amounts']['due']/100,2,',','.') }}</p>@endif
                @elseif($section === 'deliveries')
                    <h2 class="font-bold">{{ $item->product?->name }}</h2><p>{{ $item->delivery_date?->format('d/m/Y') }} · {{ number_format((float) $item->quantity, 3, ',', '.') }} {{ $item->product?->unit }}</p>
                @elseif($section === 'payments')
                    <h2 class="font-bold">Recebimento</h2><p>{{ $item->payment_date?->format('d/m/Y') }} · R$ {{ number_format((float) $item->amount,2,',','.') }}</p>
                @elseif($section === 'receipts')
                    <h2 class="font-bold">Comprovante {{ $item->formatted_number }}</h2><p>{{ $item->issued_at?->format('d/m/Y') }} · R$ {{ number_format((float) $item->total_net,2,',','.') }}</p>
                @else
                    <h2 class="font-bold">{{ $item->description }}</h2><p>{{ $item->transaction_date?->format('d/m/Y') }} · R$ {{ number_format((float) $item->amount,2,',','.') }}</p>
                @endif
            </article>
        @empty<p>Nenhum registro disponível.</p>@endforelse
        @if($items instanceof \Illuminate\Contracts\Pagination\Paginator)<div>{{ $items->appends(['section' => $section])->links() }}</div>@endif
    @endif
    </section>
    <footer class="flex flex-wrap items-center justify-between gap-3 text-sm">
        <a href="{{ route('login') }}" class="underline">Acesso operacional com Google, Yahoo ou Passkey</a>
        <form method="post" action="{{ route('member-card.logout') }}">@csrf<button class="rounded-lg border border-green-900/30 px-4 py-2">Sair</button></form>
    </footer>
</main>
<script>window.addEventListener('pageshow', event => { if (event.persisted) window.location.reload(); });</script>
@endsection
