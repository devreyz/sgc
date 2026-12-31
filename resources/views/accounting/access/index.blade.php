@extends('layouts.campo')

@section('title', 'Acessos da contabilidade')
@section('page-title', 'Acessos contábeis')
@section('page-subtitle', $tenant->name)
@section('user-role', 'Contabilidade')

@php
    $bentoNavigation = \App\Support\PortalNavigation::make('accounting', 'access', $tenant->slug);
    $activeScopesCount = $scopes->where('active', true)->count();
    $userLabels = $memberships->mapWithKeys(fn ($m) => [(int) $m->user_id => ($m->tenant_name ?: $m->user?->name ?: ('Usuário #'.$m->user_id))]);
    $projectLabels = $projects->mapWithKeys(fn ($p) => [(int) $p->id => 'Projeto: '.$p->title]);
    $billingLabels = $billings->mapWithKeys(fn ($b) => [(int) $b->id => 'Faturamento: '.($b->receipt_label ?: '#'.$b->id)]);
    $receiptLabels = $sourceReceipts->mapWithKeys(fn ($r) => [(int) $r->id => 'Comprovante: '.($r->receipt_label ?: '#'.$r->id)]);
    $describeScope = fn ($scope) => match ($scope->scope_type) {
        'project' => $projectLabels->get((int) $scope->scope_id, 'Projeto #'.$scope->scope_id),
        'project_type' => 'Tipo de projeto: '.strtoupper((string) $scope->scope_value),
        'customer_billing_receipt' => $billingLabels->get((int) $scope->scope_id, 'Faturamento #'.$scope->scope_id),
        'associate_receipt' => $receiptLabels->get((int) $scope->scope_id, 'Comprovante #'.$scope->scope_id),
        default => $scope->scope_key,
    };
@endphp

@push('styles')
    @vite('resources/css/accounting-portal.css')
@endpush

@section('content')
<main class="acc-shell">
    <header class="acc-topbar acc-topbar--stack">
        <div class="acc-hero-row">
            <div class="acc-heading">
                <p class="acc-eyebrow">Segurança de acesso</p>
                <h1>Projetos e documentos liberados</h1>
                <p>Contadores veem somente os itens liberados. Tesouraria e administração mantêm acesso integral.</p>
            </div>
            <div class="acc-inline-actions">
                <a class="acc-button" href="{{ route('accounting.index', ['tenant' => $tenant->slug]) }}">
                    <i class="ph ph-arrow-left" aria-hidden="true"></i> Central contábil
                </a>
            </div>
        </div>
        <div class="acc-hero-kpis">
            <div class="acc-hero-kpi"><span>Liberações ativas</span><strong>{{ $activeScopesCount }}</strong></div>
            <div class="acc-hero-kpi"><span>Total registradas</span><strong>{{ $scopes->count() }}</strong></div>
            <div class="acc-hero-kpi"><span>Contadores</span><strong>{{ $memberships->count() }}</strong></div>
            <div class="acc-hero-kpi"><span>Projetos</span><strong>{{ $projects->count() }}</strong></div>
        </div>
    </header>

    @if(session('success'))
        <div class="acc-alert" role="status">{{ session('success') }}</div>
    @endif

    <div class="acc-two-col-desktop--aside">
        <section class="acc-panel">
            <header class="acc-panel-head">
                <div>
                    <h2>Liberações registradas</h2>
                    <p>Escopos ativos e removidos para a equipe da contabilidade.</p>
                </div>
            </header>

            <div class="acc-desktop-table">
                <div class="acc-table-wrap acc-table-wrap--always">
                    <table class="acc-table">
                        <thead>
                            <tr>
                                <th>Usuário</th>
                                <th>Escopo</th>
                                <th>Estado</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($scopes as $scope)
                                <tr>
                                    <td><strong>{{ $userLabels->get((int) $scope->user_id, 'Usuário #'.$scope->user_id) }}</strong></td>
                                    <td>{{ $describeScope($scope) }}</td>
                                    <td>
                                        <span class="acc-badge {{ $scope->active ? 'acc-badge-success' : '' }}">
                                            {{ $scope->active ? 'Ativo' : 'Removido' }}
                                        </span>
                                    </td>
                                    <td>
                                        @if($scope->active)
                                            <form method="POST" action="{{ route('accounting.access.destroy', ['tenant' => $tenant->slug, 'scope' => $scope]) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button class="acc-button acc-button-danger" type="submit">Remover</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4">
                                        <div class="acc-empty-box">
                                            <i class="ph-duotone ph-shield-check" aria-hidden="true"></i>
                                            <strong>Nenhum acesso específico liberado</strong>
                                            <span>Use o formulário ao lado para conceder acesso a projetos ou documentos.</span>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="acc-mobile-cards">
                @forelse($scopes as $scope)
                    <article class="acc-mcard">
                        <div class="acc-mcard-head">
                            <div class="min-w-0">
                                <strong>{{ $userLabels->get((int) $scope->user_id, 'Usuário #'.$scope->user_id) }}</strong>
                                <small>{{ $describeScope($scope) }}</small>
                            </div>
                            <span class="acc-badge {{ $scope->active ? 'acc-badge-success' : '' }}">
                                {{ $scope->active ? 'Ativo' : 'Removido' }}
                            </span>
                        </div>
                        @if($scope->active)
                            <div class="acc-mcard-actions">
                                <form method="POST" action="{{ route('accounting.access.destroy', ['tenant' => $tenant->slug, 'scope' => $scope]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button class="acc-button acc-button-danger" type="submit">Remover</button>
                                </form>
                            </div>
                        @endif
                    </article>
                @empty
                    <div class="acc-empty-box">
                        <i class="ph-duotone ph-shield-check" aria-hidden="true"></i>
                        <strong>Nenhum acesso específico liberado</strong>
                    </div>
                @endforelse
            </div>
        </section>

        <section class="acc-panel">
            <header class="acc-panel-head">
                <div>
                    <h2>Liberar novo acesso</h2>
                    <p>Defina o usuário e o escopo que ele poderá consultar.</p>
                </div>
            </header>
            <div class="acc-panel-body">
                <form method="POST" action="{{ route('accounting.access.store', ['tenant' => $tenant->slug]) }}" class="grid gap-3" data-accounting-access-form>
                    @csrf
                    <label class="acc-field">
                        <span>Usuário da contabilidade</span>
                        <select class="acc-select" name="user_id" required>
                            <option value="">Selecione</option>
                            @foreach($memberships as $membership)
                                <option value="{{ $membership->user_id }}">{{ $membership->tenant_name ?: $membership->user?->name }} · {{ $membership->user?->email }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="acc-field">
                        <span>O que liberar</span>
                        <select class="acc-select" name="scope_type" required>
                            <option value="project">Projeto específico</option>
                            <option value="project_type">Tipo de projeto</option>
                            <option value="customer_billing_receipt">Faturamento específico</option>
                            <option value="associate_receipt">Documento de origem específico</option>
                        </select>
                    </label>
                    <label class="acc-field" data-scope-field="project">
                        <span>Projeto</span>
                        <select class="acc-select" data-scope-select="project">
                            @foreach($projects as $project)
                                <option value="{{ $project->id }}">{{ $project->title }}{{ $project->code ? ' · '.$project->code : '' }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="acc-field" data-scope-field="project_type" hidden>
                        <span>Tipo de projeto</span>
                        <select class="acc-select" data-scope-value="project_type">
                            @foreach($projectTypes as $type)
                                <option value="{{ $type }}">{{ $type }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="acc-field" data-scope-field="customer_billing_receipt" hidden>
                        <span>Faturamento</span>
                        <select class="acc-select" data-scope-select="customer_billing_receipt">
                            @foreach($billings as $billing)
                                <option value="{{ $billing->id }}">#{{ $billing->id }} · {{ $billing->receipt_label ?: 'Faturamento' }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="acc-field" data-scope-field="associate_receipt" hidden>
                        <span>Documento de origem já usado em faturamento</span>
                        <select class="acc-select" data-scope-select="associate_receipt">
                            @foreach($sourceReceipts as $source)
                                <option value="{{ $source->id }}">#{{ $source->id }} · {{ $source->receipt_label ?: 'Comprovante' }}</option>
                            @endforeach
                        </select>
                    </label>
                    <input type="hidden" name="scope_id" data-scope-id>
                    <input type="hidden" name="scope_value" data-scope-value-input>
                    <button class="acc-button acc-button-primary" type="submit">
                        <i class="ph ph-shield-check" aria-hidden="true"></i> Liberar acesso
                    </button>
                </form>
            </div>
        </section>
    </div>
</main>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const f = document.querySelector('[data-accounting-access-form]');
    if (!f) return;
    const sync = () => {
        const t = f.scope_type.value;
        f.querySelectorAll('[data-scope-field]').forEach(e => e.hidden = e.dataset.scopeField !== t);
        const s = f.querySelector(`[data-scope-select="${t}"]`);
        const v = f.querySelector(`[data-scope-value="${t}"]`);
        f.querySelector('[data-scope-id]').value = s?.value || '';
        f.querySelector('[data-scope-value-input]').value = v?.value || '';
    };
    f.addEventListener('change', sync);
    f.addEventListener('submit', sync);
    sync();
});
</script>
@endpush
