@extends('layouts.campo')

@section('title', 'Financeiro')
@section('page-title', 'Financeiro')
@section('user-role', 'Prestador de Serviço')

@php
    $routeTenant = request()->route('tenant');
    $routeSlug = is_string($routeTenant) ? $routeTenant : (is_object($routeTenant) ? ($routeTenant->slug ?? null) : null);
    $tenantSlug = $currentTenant?->slug ?? session('tenant_slug') ?? $routeSlug ?? null;
@endphp

@php $bentoNavigation = \App\Support\PortalNavigation::make('provider', 'financial', $tenantSlug); @endphp

@section('content')
<div class="bento-grid provider-portal">

    @if(session('error'))
    <div class="bento-card col-span-full provider-notice provider-danger">
        <p class="provider-danger provider-value font-medium"><i data-lucide="alert-circle" class="size-4 inline align-text-bottom"></i> {{ session('error') }}</p>
    </div>
    @endif

    <!-- Resumo Financeiro -->
    <div class="bento-card col-span-full">
        <h2 class="font-bold mb-4 text-2xl">
            <i data-lucide="wallet" class="size-6 inline align-text-bottom"></i>
            Resumo Financeiro
        </h2>

        <div class="provider-summary">
            <div class="provider-metric provider-info">
                <div class="provider-summary-label">A Receber</div>
                <div class="provider-metric-value">
                    R$ {{ number_format($pending_receivable, 2, ',', '.') }}
                </div>
                <div class="text-xs text-ui-muted">
                    Cliente pagou, aguardando saque
                </div>
            </div>

            <div class="provider-metric provider-success">
                <div class="provider-summary-label">Disponível p/ Saque</div>
                <div class="provider-metric-value">
                    R$ {{ number_format($available_withdrawal, 2, ',', '.') }}
                </div>
                @if($pending_requests_total > 0)
                <div class="text-xs text-ui-muted">
                    R$ {{ number_format($pending_requests_total, 2, ',', '.') }} em análise
                </div>
                @else
                <div class="text-xs text-ui-muted">
                    Pode solicitar saque agora
                </div>
                @endif
            </div>

            <div class="provider-metric">
                <div class="provider-summary-label">Total Recebido</div>
                <div class="provider-metric-value">
                    R$ {{ number_format($total_received, 2, ',', '.') }}
                </div>
                <div class="text-xs text-ui-muted">
                    Todos os tempos
                </div>
            </div>
        </div>
    </div>

    <!-- Valores Disponíveis para Saque -->
    @if(!$pendingOrders->isEmpty())
    <div class="bento-card col-span-full">
        <div class="flex justify-between items-center mb-4 flex-wrap gap-4">
            <h2 class="font-bold text-xl">
                <i data-lucide="banknote" class="size-5 inline align-text-bottom"></i>
                Valores Disponíveis para Saque
            </h2>
            @if($available_withdrawal > 0)
            <span class="badge provider-success">
                R$ {{ number_format($available_withdrawal, 2, ',', '.') }} disponível
            </span>
            @endif
        </div>

        <div class="provider-notice provider-info mb-4">
            <p class="text-sm text-ui-secondary mb-2">
                <i data-lucide="info" class="size-4 inline align-text-bottom"></i>
                <strong>Como funciona:</strong>
            </p>
            <p class="text-sm text-ui-secondary">
                Após o cliente pagar pelo serviço, você pode solicitar o saque do seu valor. 
                Informe seus dados bancários, envie a solicitação e aguarde aprovação da administração. 
                O pagamento será creditado diretamente na sua conta.
            </p>
        </div>

        <div class="table-container">
            <table class="table">
                <thead>
                    <tr>
                        <th>Ordem</th>
                        <th>Serviço</th>
                        <th>Cliente</th>
                        <th>Data Execução</th>
                        <th>Valor Disponível</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                @foreach($pendingOrders as $order)
                    <tr>
                        <td class="font-semibold">{{ $order->number }}</td>
                        <td>{{ optional($order->service)->name ?? '-' }}</td>
                        <td>
                            @if($order->associate)
                                    {{ optional($order->associate->user)->name ?? $order->associate->property_name ?? "#{$order->associate->id}" }}
                                @else
                                @php
                                    preg_match('/\[PESSOA AVULSA\]\nNome:\s*(.+)/m', $order->notes ?? '', $matches);
                                @endphp
                                {{ $matches[1] ?? 'Avulso' }}
                            @endif
                        </td>
                        <td>{{ $order->execution_date?->format('d/m/Y') ?? '-' }}</td>
                        <td class="font-bold text-primary">R$ {{ number_format($order->provider_remaining, 2, ',', '.') }}</td>
                        <td>
                            @php
                                $hasPendingRequest = $pendingRequests->where('service_order_id', $order->id)->isNotEmpty();
                            @endphp
                            @if($hasPendingRequest)
                                <span class="badge badge-warning text-xs">Em análise</span>
                            @else
                                <a href="{{ route('provider.financial.request-payment', ['tenant' => $tenantSlug, 'order' => $order->id]) }}" class="btn btn-primary text-xs">
                                    <i data-lucide="send" class="size-3.5"></i>
                                    Solicitar Saque
                                </a>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="4" class="font-bold text-right">Total Disponível:</td>
                        <td class="font-bold text-primary">R$ {{ number_format($available_withdrawal, 2, ',', '.') }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
    @else
        <div class="bento-card col-span-full">
            <div class="text-center p-8">
                <i data-lucide="wallet" class="size-12 text-ui-muted mx-auto mb-4"></i>
                <p class="text-ui-muted text-lg mb-2 font-semibold">Nenhum valor disponível para saque</p>
                <p class="text-ui-muted text-sm">Complete ordens de serviço e aguarde o pagamento dos clientes</p>
            </div>
        </div>
    @endif

    <!-- Solicitações de Saque Pendentes -->
    @if(!$pendingRequests->isEmpty())
    <div class="bento-card col-span-full">
        <h2 class="font-bold mb-4 text-xl">
            <i data-lucide="clock" class="size-5 inline align-text-bottom"></i>
            Solicitações Pendentes de Aprovação
        </h2>

        <div class="table-container">
            <table class="table">
                <thead>
                    <tr>
                        <th>Data Solicitação</th>
                        <th>Ordem</th>
                        <th>Serviço</th>
                        <th>Valor</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($pendingRequests as $request)
                    <tr>
                        <td>{{ $request->request_date->format('d/m/Y H:i') }}</td>
                        <td class="font-semibold">{{ optional($request->serviceOrder)->number ?? '-' }}</td>
                        <td>{{ optional(optional($request->serviceOrder)->service)->name ?? '-' }}</td>
                        <td class="font-bold provider-warning provider-value">R$ {{ number_format($request->amount, 2, ',', '.') }}</td>
                        <td>
                            <span class="badge badge-warning">Aguardando Aprovação</span>
                        </td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="3" class="font-bold text-right">Total em Análise:</td>
                        <td class="font-bold provider-warning provider-value">R$ {{ number_format($pending_requests_total, 2, ',', '.') }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
    @endif

    <!-- Histórico de Pagamentos Recebidos -->
    <div class="bento-card col-span-full">
        <h2 class="font-bold mb-4 text-xl">
            <i data-lucide="history" class="size-5 inline align-text-bottom"></i>
            Pagamentos Recebidos
        </h2>

        @if($receivedPayments->isEmpty())
            <p class="text-muted text-center p-8">Nenhum pagamento recebido até o momento.</p>
        @else
        <div class="table-container">
            <table class="table">
                <thead>
                    <tr>
                        <th>Data</th>
                        <th>Ordem</th>
                        <th>Serviço</th>
                        <th>Valor</th>
                        <th>Método</th>
                        <th>Comprovante</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($receivedPayments as $payment)
                    <tr>
                        <td>{{ $payment->payment_date?->format('d/m/Y') }}</td>
                        <td>
                            <a href="{{ route('provider.orders.show', ['tenant' => $tenantSlug, 'order' => $payment->service_order_id]) }}" class="provider-info provider-value font-semibold">
                                {{ optional($payment->serviceOrder)->number ?? '-' }}
                            </a>
                        </td>
                        <td>{{ optional(optional($payment->serviceOrder)->service)->name ?? '-' }}</td>
                        <td class="font-bold text-primary">R$ {{ number_format($payment->amount, 2, ',', '.') }}</td>
                        <td>
                            <span class="badge text-xs">{{ $payment->payment_method?->getLabel() ?? '-' }}</span>
                        </td>
                        <td>
                            @if($payment->receipt_path)
                                <a href="{{ Storage::url($payment->receipt_path) }}" target="_blank" class="text-sm provider-info provider-value">
                                    <i data-lucide="file-text" class="size-3.5 inline align-text-bottom"></i>
                                    Ver
                                </a>
                            @else
                                -
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">
            {{ $receivedPayments->links() }}
        </div>
        @endif
    </div>

    <!-- Histórico de Saques Aprovados (Últimos 10) -->
    @if(!$approvedRequests->isEmpty())
    <div class="bento-card col-span-full">
        <h2 class="font-bold mb-4 text-xl">
            <i data-lucide="check-circle" class="size-5 inline align-text-bottom"></i>
            Saques Aprovados Recentes
        </h2>

        <div class="table-container">
            <table class="table">
                <thead>
                    <tr>
                        <th>Data Aprovação</th>
                        <th>Ordem</th>
                        <th>Valor</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($approvedRequests as $request)
                    <tr>
                        <td>{{ $request->approved_at?->format('d/m/Y H:i') ?? '-' }}</td>
                        <td class="font-semibold">{{ optional($request->serviceOrder)->number ?? '-' }}</td>
                        <td class="font-bold provider-success provider-value">R$ {{ number_format($request->amount, 2, ',', '.') }}</td>
                        <td>
                            <span class="badge badge-success">Aprovado</span>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif
</div>
@endsection

