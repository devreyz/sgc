@extends('layouts.campo')
@section('title','Acessos da contabilidade')
@section('page-title','Portal Contábil')
@section('page-subtitle',$tenant->name)
@php $bentoNavigation=\App\Support\PortalNavigation::make('accounting','access',$tenant->slug); @endphp
@push('styles')@vite('resources/css/accounting-portal.css')@endpush
@section('content')
<main class="acc-shell">
 <header class="acc-topbar"><div class="acc-heading"><p class="acc-eyebrow">Segurança de acesso</p><h1>Projetos e documentos liberados</h1><p>Contadores veem somente os itens liberados. Tesouraria e administração mantêm acesso integral.</p></div></header>
 @if(session('success'))<div class="acc-alert">{{ session('success') }}</div>@endif
 <section class="acc-panel">
  <form method="POST" action="{{ route('accounting.access.store',['tenant'=>$tenant->slug]) }}" class="acc-settings-grid" data-accounting-access-form>@csrf
   <label class="acc-field"><span>Usuário da contabilidade</span><select class="acc-select" name="user_id" required><option value="">Selecione</option>@foreach($memberships as $membership)<option value="{{ $membership->user_id }}">{{ $membership->tenant_name ?: $membership->user?->name }} · {{ $membership->user?->email }}</option>@endforeach</select></label>
   <label class="acc-field"><span>O que liberar</span><select class="acc-select" name="scope_type" required><option value="project">Projeto específico</option><option value="project_type">Tipo de projeto</option><option value="customer_billing_receipt">Faturamento específico</option><option value="associate_receipt">Documento de origem específico</option></select></label>
   <label class="acc-field acc-span" data-scope-field="project"><span>Projeto</span><select class="acc-select" data-scope-select="project">@foreach($projects as $project)<option value="{{ $project->id }}">{{ $project->title }}{{ $project->code ? ' · '.$project->code : '' }}</option>@endforeach</select></label>
   <label class="acc-field acc-span" data-scope-field="project_type" hidden><span>Tipo de projeto</span><select class="acc-select" data-scope-value="project_type">@foreach($projectTypes as $type)<option value="{{ $type }}">{{ $type }}</option>@endforeach</select></label>
   <label class="acc-field acc-span" data-scope-field="customer_billing_receipt" hidden><span>Faturamento</span><select class="acc-select" data-scope-select="customer_billing_receipt">@foreach($billings as $billing)<option value="{{ $billing->id }}">#{{ $billing->id }} · {{ $billing->receipt_label ?: 'Faturamento' }}</option>@endforeach</select></label>
   <label class="acc-field acc-span" data-scope-field="associate_receipt" hidden><span>Documento de origem já usado em faturamento</span><select class="acc-select" data-scope-select="associate_receipt">@foreach($sourceReceipts as $source)<option value="{{ $source->id }}">#{{ $source->id }} · {{ $source->receipt_label ?: 'Comprovante' }}</option>@endforeach</select></label>
   <input type="hidden" name="scope_id" data-scope-id><input type="hidden" name="scope_value" data-scope-value-input>
   <div class="acc-span"><button class="acc-button acc-button-primary" type="submit"><i class="ph ph-shield-check" aria-hidden="true"></i> Liberar acesso</button></div>
  </form>
 </section>
 <section class="acc-panel"><div class="acc-section-heading"><div><span>Acessos atuais</span><h2>Liberações registradas</h2></div></div>
  @php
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
  <div class="acc-table-wrap acc-table-wrap--always"><table class="acc-table"><thead><tr><th>Usuário</th><th>Escopo</th><th>Estado</th><th></th></tr></thead><tbody>@forelse($scopes as $scope)<tr><td>{{ $userLabels->get((int) $scope->user_id, 'Usuário #'.$scope->user_id) }}</td><td>{{ $describeScope($scope) }}</td><td><span class="acc-badge {{ $scope->active ? 'acc-badge-success' : '' }}">{{ $scope->active ? 'Ativo' : 'Removido' }}</span></td><td>@if($scope->active)<form method="POST" action="{{ route('accounting.access.destroy',['tenant'=>$tenant->slug,'scope'=>$scope]) }}">@csrf @method('DELETE')<button class="acc-button acc-button-danger" type="submit">Remover</button></form>@endif</td></tr>@empty<tr><td colspan="4">Nenhum acesso específico foi liberado.</td></tr>@endforelse</tbody></table></div>
 </section>
</main>
@endsection
@push('scripts')<script>document.addEventListener('DOMContentLoaded',()=>{const f=document.querySelector('[data-accounting-access-form]');if(!f)return;const sync=()=>{const t=f.scope_type.value;f.querySelectorAll('[data-scope-field]').forEach(e=>e.hidden=e.dataset.scopeField!==t);const s=f.querySelector(`[data-scope-select="${t}"]`);const v=f.querySelector(`[data-scope-value="${t}"]`);f.querySelector('[data-scope-id]').value=s?.value||'';f.querySelector('[data-scope-value-input]').value=v?.value||''};f.addEventListener('change',sync);f.addEventListener('submit',sync);sync()})</script>@endpush
