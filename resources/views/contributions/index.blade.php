@extends('layouts.campo')
@section('title', 'Contribuições da organização')
@section('page-title', 'Contribuições da organização')
@include('associate._campo')
@push('styles')
<style>
    .contributions-page { width:min(100%,72rem); margin-inline:auto; }
    .contribution-hero { position: relative; overflow: hidden; padding: 1.35rem 1.45rem; border-radius: var(--ui-radius-hero, 1.5rem); border: 1px solid color-mix(in srgb, var(--theme-accent, var(--ui-color-accent)) 18%, transparent); background: var(--theme-gradient-hero, var(--ui-color-primary)); color: var(--theme-hero-text, var(--ui-color-surface)); box-shadow: var(--ui-shadow-primary, var(--ui-shadow-sm)); }
    .contribution-hero h1 { margin: 0; font-size: clamp(1.35rem, 4vw, 2rem); font-weight: 800; letter-spacing: -.03em; line-height: 1.2; color: inherit; }
    .contribution-hero p { margin: .45rem 0 0; color: color-mix(in srgb, var(--theme-hero-text, var(--ui-color-surface)) 80%, transparent); font-size: .86rem; }
    .contribution-nav { display:flex; gap:.45rem; overflow-x:auto; padding-block:.2rem; }
    .contribution-nav a { flex:none; }
    .contribution-tools { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:.75rem; }
    .contributions-page label { display:grid; gap:.3rem; font-size:.85rem; font-weight:650; }
    .contributions-page :is(input,select) { width:100%; min-width:0; }
    .contributions-page :is(input:not([type=hidden]),select) { min-height:2.75rem; padding:.45rem .65rem; border:1px solid var(--ui-color-border); border-radius:var(--ui-radius-sm); background:var(--ui-color-surface-soft); color:var(--ui-color-text); }
    .contributions-page :is(input,select,summary):focus-visible { outline:2px solid var(--ui-color-focus); outline-offset:2px; }
    .contributions-page dialog { width:min(95vw,540px); max-height:85dvh; overflow-y:auto; padding:1.2rem; border:1px solid var(--ui-color-border); border-radius:18px; background:var(--ui-color-surface); color:var(--ui-color-text); }
    .contributions-page dialog::backdrop { background:rgb(0 0 0 / .45); }
    .contributions-page dialog > form { display:grid; gap:.8rem; }
    .contributions-page .contribution-row { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:.75rem; padding-block:.85rem; border-bottom:1px solid var(--ui-color-border); }
    .contribution-row p { margin:.25rem 0 0; color:var(--ui-color-text-secondary); font-size:.82rem; }
    .contribution-amounts { display:flex; flex-wrap:wrap; gap:.3rem .85rem; }
    .contribution-amounts strong { color:var(--ui-color-text); font-variant-numeric:tabular-nums; }
    .contributions-page section[id] { scroll-margin-block-start:5rem; }
    .contributions-page summary { cursor:pointer; }
</style>
@endpush
@section('content')
@php($params = ['tenant' => $tenant->slug])
<div class="member-page contributions-page col-span-full">
    <header class="contribution-hero">
        <h1>Contribuições da organização</h1>
        <p>{{ $tenant->name }}</p>
    </header>
    @if(session('status'))<p role="status" class="member-panel">{{ session('status') }}</p>@endif
    @if($errors->any())<div role="alert" class="member-panel">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <nav class="contribution-nav" aria-label="Seções de contribuições">
        <a class="ui-btn ui-btn--soft" href="#cobrancas"><i class="ph-duotone ph-receipt" aria-hidden="true"></i> Cobranças</a>
        <a class="ui-btn ui-btn--soft" href="#adesoes"><i class="ph-duotone ph-users" aria-hidden="true"></i> Adesões</a>
        <a class="ui-btn ui-btn--soft" href="#planos"><i class="ph-duotone ph-list-bullets" aria-hidden="true"></i> Planos</a>
        <a class="ui-btn ui-btn--soft" href="#encartes"><i class="ph-duotone ph-printer" aria-hidden="true"></i> Encartes</a>
        @if($canManageCards)<a class="ui-btn ui-btn--soft" href="{{ route('member-card.index', $params) }}"><i class="ph-duotone ph-identification-card" aria-hidden="true"></i> Sócios e carteiras</a>@endif
    </nav>
    <section class="member-panel contribution-tools">
        <span class="ui-badge ui-badge--dot" data-tone="{{ $enabled ? 'success' : 'neutral' }}">{{ $enabled ? 'Cobranças ativas' : 'Cobranças desativadas' }}</span>
        <form method="post" action="{{ route('contributions.settings', $params) }}">@csrf<input type="hidden" name="enabled" value="{{ $enabled ? 0 : 1 }}"><button class="ui-btn {{ $enabled ? 'ui-btn--ghost' : 'ui-btn--primary' }}">{{ $enabled ? 'Desativar novas cobranças' : 'Ativar contribuições' }}</button></form>
    </section>
    @if($enabled)
        <nav class="member-actions" aria-label="Gestão de contribuições">
            @foreach(['plan' => 'Criar plano', 'enroll' => 'Vincular membro', 'generate' => 'Gerar cobranças'] as $id => $label)
                <button type="button" class="member-button" data-contribution-dialog="contribution-{{ $id }}">{{ $label }}</button>
            @endforeach
        </nav>
        <dialog id="contribution-plan" aria-labelledby="plan-title">
            <form method="post" action="{{ route('contributions.plan', $params) }}">@csrf
                <h2 id="plan-title">Novo plano</h2>
                <label>Início da vigência<input type="date" name="effective_on" value="{{ today('America/Sao_Paulo')->toDateString() }}" required></label>
                <label>Nome<input name="name" required maxlength="120" placeholder="Mensalidade da associação"></label>
                <label>Valor por parcela (R$)<input name="amount" type="number" min="0.01" max="9999999.99" step="0.01" required></label>
                <label>Periodicidade<select name="interval_months"><option value="1">Mensal</option><option value="3">Trimestral</option><option value="6">Semestral</option><option value="12">Anual</option></select></label>
                <label>Quantidade de parcelas<input name="installments" type="number" min="1" max="600" placeholder="Em branco para cobrança contínua"></label>
                <p class="text-sm">Para uma contribuição temporária de 12 meses, use periodicidade mensal e 12 parcelas. Para alterar valores futuramente, crie outro plano.</p>
                <div class="member-actions"><button class="member-button">Salvar plano</button><button type="button" class="member-button member-button--quiet" data-contribution-close>Cancelar</button></div>
            </form>
        </dialog>
        <dialog id="contribution-enroll" aria-labelledby="enroll-title">
            <form method="post" action="{{ route('contributions.enroll', $params) }}">@csrf
                <h2 id="enroll-title">Vincular membro</h2>
                <label>Plano<select name="plan_id" required>@foreach($plans->where('active', true) as $plan)<option value="{{ $plan->id }}">{{ $plan->name }} · R$ {{ number_format($plan->amount_cents/100,2,',','.') }}</option>@endforeach</select></label>
                <label>Membro<select data-campo-search="Buscar associado" name="associate_id" required>@foreach($associates as $associate)<option value="{{ $associate->id }}">{{ $associate->display_name }}</option>@endforeach</select></label>
                <label>Primeiro vencimento<input name="first_due_on" type="date" required></label>
                <label>Último dia de cobrança, se houver<input name="end_on" type="date"></label>
                <p class="text-sm">As datas partem do primeiro vencimento. Em meses curtos, o vencimento usa o último dia do mês.</p>
                <div class="member-actions"><button class="member-button">Registrar adesão</button><button type="button" class="member-button member-button--quiet" data-contribution-close>Cancelar</button></div>
            </form>
        </dialog>
        <dialog id="contribution-generate" aria-labelledby="generate-title">
            <form method="post" action="{{ route('contributions.generate', $params) }}">@csrf
                <h2 id="generate-title">Gerar cobranças</h2>
                <label>Gerar vencimentos até<input type="date" name="through" value="{{ now('America/Sao_Paulo')->endOfMonth()->toDateString() }}" required></label>
                <p class="text-sm">O sistema respeita o prazo de cada adesão e preserva as parcelas já geradas.</p>
                <div class="member-actions"><button class="member-button">Gerar</button><button type="button" class="member-button member-button--quiet" data-contribution-close>Cancelar</button></div>
            </form>
        </dialog>
    @endif
    <section class="member-panel" id="cobrancas">
        <div class="member-panel-heading"><h2>Cobranças</h2><span class="member-chip">{{ $charges->total() }} encontradas</span></div>
        <form method="get" action="{{ route('contributions.index', $params) }}#cobrancas" class="my-3 grid gap-2 sm:grid-cols-3">
            <label>Membro<select data-campo-search="Buscar associado" name="associate"><option value="">Todos</option>@foreach($associates as $associate)<option value="{{ $associate->id }}" @selected(request('associate') == $associate->id)>{{ $associate->display_name }}</option>@endforeach</select></label>
            <label>Plano<select name="plan"><option value="">Todos</option>@foreach($plans as $plan)<option value="{{ $plan->id }}" @selected(request('plan') == $plan->id)>{{ $plan->name }}</option>@endforeach</select></label>
            <label>Mês de vencimento<input type="month" name="month" value="{{ request('month') }}"></label>
            <label>Situação<select name="status">
                <option value="">Todas</option>
                @foreach(['open' => 'Com saldo em aberto', 'overdue' => 'Vencidas com saldo', 'paid' => 'Pagas', 'waived' => 'Dispensadas'] as $value => $label)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                @endforeach
            </select></label>
            <div class="member-actions"><button class="member-button" type="submit">Filtrar cobranças</button>
                @if(request()->anyFilled(['associate', 'plan', 'month', 'status']))
                    <a class="member-text-link" href="{{ route('contributions.index', $params) }}#cobrancas">Limpar filtros</a>
                @endif
            </div>
        </form>
        @forelse($charges as $charge)
            <article class="contribution-row">
                <div>
                    <h3 class="font-bold">{{ $charge->enrollment->associate?->display_name }} · {{ $charge->description }}</h3>
                    <p>{{ $charge->due_on->format('d/m/Y') }} · {{ $charge->status_label }}</p>
                    <p class="contribution-amounts">
                        <span>Valor <strong>R$ {{ number_format($charge->amount_cents/100,2,',','.') }}</strong></span>
                        <span>Pago <strong>R$ {{ number_format($charge->paidCents()/100,2,',','.') }}</strong></span>
                        <span>Em aberto <strong>R$ {{ number_format($charge->balanceCents()/100,2,',','.') }}</strong></span>
                    </p>
                </div>
                <button type="button" class="member-button member-button--quiet" data-contribution-dialog="charge-{{ $charge->id }}">Ver cobrança</button>
            </article>
            <dialog id="charge-{{ $charge->id }}" aria-label="Cobrança {{ $charge->description }}">
                <header class="member-panel-heading"><h2>{{ $charge->description }}</h2><button class="member-button member-button--quiet" type="button" data-contribution-close>Fechar</button></header>
                @if($charge->balanceCents() > 0 && $accounts->isNotEmpty())
                    <form method="post" action="{{ route('contributions.receive', $params) }}">@csrf<input type="hidden" name="charge_id" value="{{ $charge->id }}"><input type="hidden" name="operation_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                        <h3 class="font-bold">Registrar recebimento</h3>
                        <label>Valor recebido (R$)<input type="number" name="amount" min="0.01" step="0.01" max="{{ \App\Services\Services\ServiceMoney::decimal($charge->balanceCents()) }}" value="{{ \App\Services\Services\ServiceMoney::decimal($charge->balanceCents()) }}" required></label>
                        <label>Data<input type="date" name="received_on" value="{{ today('America/Sao_Paulo')->toDateString() }}" required></label>
                        <label>Conta<select name="bank_account_id">@foreach($accounts as $account)<option value="{{ $account->id }}">{{ $account->name }}</option>@endforeach</select></label>
                        <label>Forma<select name="payment_method">@foreach(\App\Enums\PaymentMethod::cases() as $method)<option value="{{ $method->value }}">{{ $method->getLabel() }}</option>@endforeach</select></label>
                        <button class="member-button">Receber e emitir recibo</button>
                    </form>
                @elseif($charge->balanceCents() > 0)<p>Cadastre uma conta financeira ativa para receber.</p>@endif
                @foreach($charge->payments as $payment)
                    <div class="my-4 grid gap-2 border-t border-[var(--ui-color-border)] pt-3"><p>{{ $payment->receipt->formatted_number }} · R$ {{ number_format((float)$payment->receipt->total_amount,2,',','.') }} · {{ $payment->receipt->isIssued() ? 'Confirmado' : 'Estornado' }}</p>
                        <a class="member-text-link" href="{{ route('financial-receipts.print', $payment->receipt->id) }}" data-sgc-pdf>Abrir recibo</a>
                        @if($payment->receipt->isIssued())<form method="post" action="{{ route('contributions.reverse', $params) }}">@csrf<input type="hidden" name="payment_id" value="{{ $payment->id }}"><label>Motivo do estorno<input name="reason" minlength="10" maxlength="500" required></label><button class="member-button member-button--quiet">Estornar recebimento</button></form>@endif
                    </div>
                @endforeach
                @if(!$charge->waived_at && $charge->paidCents() === 0)
                    <form class="mt-4" method="post" action="{{ route('contributions.waive', $params) }}">@csrf<input type="hidden" name="charge_id" value="{{ $charge->id }}"><label>Motivo da dispensa<input name="reason" minlength="5" maxlength="500" required></label><button class="member-button member-button--quiet">Dispensar cobrança</button></form>
                @endif
            </dialog>
        @empty
            <p>Nenhuma cobrança encontrada.</p>
        @endforelse
        {{ $charges->fragment('cobrancas')->links() }}
    </section>
    <section class="member-panel" id="planos">
        <h2>Planos cadastrados</h2>
        @forelse($plans as $plan)
            <p class="text-sm">Vigência: {{ $plan->effective_on?->format('d/m/Y') ?? 'Já vigente' }} {{ $plan->effective_on?->isFuture() ? '· Agendado' : '' }}</p>
            @if($plan->canRevise())
                <button type="button" class="member-button member-button--quiet" data-contribution-dialog="plan-edit-{{ $plan->id }}">Editar ou excluir</button>
                <dialog id="plan-edit-{{ $plan->id }}"><form method="post" action="{{ route('contributions.revise', $params) }}">@csrf
                    <input type="hidden" name="plan_id" value="{{ $plan->id }}"><h2>Editar plano antes da vigência</h2>
                    <label>Nome<input name="name" value="{{ $plan->name }}" required maxlength="120"></label>
                    <label>Valor por parcela<input name="amount" type="number" min="0.01" step="0.01" value="{{ number_format($plan->amount_cents/100,2,'.','') }}" required></label>
                    <label>Início da vigência<input name="effective_on" type="date" value="{{ $plan->effective_on->toDateString() }}" required></label>
                    <label>Periodicidade<select name="interval_months">@foreach([1,3,6,12] as $months)<option value="{{ $months }}" @selected($plan->interval_months === $months)>{{ $months }} mês(es)</option>@endforeach</select></label>
                    <label>Quantidade de parcelas<input name="installments" type="number" min="1" max="600" value="{{ $plan->installments }}"></label>
                    <div class="member-actions"><button class="member-button">Salvar</button><button type="button" data-contribution-close class="member-button">Cancelar</button></div>
                </form><form method="post" action="{{ route('contributions.revise', $params) }}" class="mt-4">@csrf<input type="hidden" name="plan_id" value="{{ $plan->id }}"><input type="hidden" name="remove" value="1"><p>Excluir remove também as adesões de preparação deste plano.</p><button class="member-button member-button--quiet">Excluir plano e adesões</button></form></dialog>
            @endif
            <div class="contribution-row"><div><strong>{{ $plan->name }}</strong><p>R$ {{ number_format($plan->amount_cents/100,2,',','.') }} a cada {{ $plan->interval_months }} mês(es) · {{ $plan->installments ? $plan->installments.' parcelas' : 'Contínuo' }}</p></div>
                @if($plan->active)<button type="button" class="member-button member-button--quiet" data-contribution-dialog="plan-close-{{ $plan->id }}">Encerrar plano</button>@else<span>Encerrado</span>@endif
            </div>
            <dialog id="plan-close-{{ $plan->id }}" aria-label="Encerrar plano"><form method="post" action="{{ route('contributions.close', $params) }}">@csrf<input type="hidden" name="plan_id" value="{{ $plan->id }}"><h2>Encerrar {{ $plan->name }}</h2><p>Interrompe novas adesões e parcelas para todos os membros deste plano. As cobranças já emitidas continuam no histórico.</p><div class="member-actions"><button class="member-button">Confirmar encerramento</button><button type="button" class="member-button member-button--quiet" data-contribution-close>Cancelar</button></div></form></dialog>
        @empty<p>Nenhum plano cadastrado.</p>@endforelse
    </section>
    <section class="member-panel" id="encartes">
        @include('member-card._booklet-form', ['bookletUrl' => route('contributions.card.booklet', $params), 'bookletAssociates' => $associates])
        <details class="mt-4">
        <summary>Outras opções de impressão de carteira</summary>
        <form method="get" data-sgc-pdf-form="Carteirinha do membro" data-sgc-pdf-browser action="{{ route('contributions.card', $params) }}" target="_blank" class="grid gap-3 sm:grid-cols-3">
            <input type="hidden" name="preview" value="1">
            <label>Membro<select data-campo-search="Buscar associado" name="associate" required>@foreach($associates as $associate)<option value="{{ $associate->id }}">{{ $associate->display_name }}</option>@endforeach</select></label>
            <label>Ano do encarte<input type="number" name="year" min="2000" max="2099" value="{{ today('America/Sao_Paulo')->year }}"></label>
            <button class="member-button self-end">Prévia sem código de acesso</button>
        </form>
        <form method="post" data-sgc-pdf-form="Carteirinha com acesso" data-sgc-pdf-browser target="_blank" action="{{ route('contributions.card.issue', [...$params, 'preview' => 1]) }}" class="mt-4 grid gap-3">@csrf
            <label>Membro<select data-campo-search="Buscar associado" name="associate" required>@foreach($associates as $associate)<option value="{{ $associate->id }}">{{ $associate->display_name }}</option>@endforeach</select></label>
            <label>Ano do encarte<input type="number" name="year" min="2000" max="2099" value="{{ today('America/Sao_Paulo')->year }}"></label>
            <p class="text-sm">Reimprime a carteira ativa com o mesmo código. Se ainda não houver carteira ativa, emite a primeira via.</p>
            <button class="member-button">Abrir ou emitir carteira com acesso</button>
        </form>
        </details>
    </section>
    <section class="member-panel" id="adesoes">
        <h2>Adesões</h2>
        @foreach($enrollments as $enrollment)
            <div class="contribution-row"><div><strong>{{ $enrollment->associate?->display_name }}</strong><p>{{ $enrollment->plan->name }} · Primeiro vencimento {{ $enrollment->first_due_on->format('d/m/Y') }}{{ $enrollment->end_on ? ' · Até '.$enrollment->end_on->format('d/m/Y') : '' }}</p></div>
                @if($enrollment->stopped_at)<span>Encerrada</span>@else<button class="member-button member-button--quiet" type="button" data-contribution-dialog="stop-{{ $enrollment->id }}">Encerrar adesão</button>@endif
            </div>
            <dialog id="stop-{{ $enrollment->id }}" aria-label="Encerrar adesão"><form method="post" action="{{ route('contributions.stop', $params) }}">@csrf<input type="hidden" name="enrollment_id" value="{{ $enrollment->id }}"><h2>Encerrar adesão</h2><p>Impede novas parcelas. As cobranças já emitidas continuam no histórico.</p><label>Motivo<input name="reason" minlength="5" maxlength="500" required></label><div class="member-actions"><button class="member-button">Confirmar encerramento</button><button type="button" class="member-button member-button--quiet" data-contribution-close>Cancelar</button></div></form></dialog>
        @endforeach
        {{ $enrollments->withQueryString()->links() }}
    </section>
</div>
@endsection
@push('scripts')
<script>
document.querySelector('.contributions-page')?.addEventListener('click', event => {
    const open = event.target.closest('[data-contribution-dialog]');
    if (open) document.getElementById(open.dataset.contributionDialog).showModal();
    if (event.target.closest('[data-contribution-close]')) event.target.closest('dialog').close();
});
</script>
@endpush
