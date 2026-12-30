@extends('layouts.campo')
@section('title', 'Comparar tabelas')
@section('page-title', 'Comparar tabelas')
@include('product-prices.appearance')
@section('content')
@php
    $bentoNavigation = \App\Support\PortalNavigation::make('product-prices', 'tables', $tenant->slug);
@endphp
<div class="price-portal">
    <header class="price-hero">
        <div class="price-hero-row">
            <div>
                <a class="ui-btn ui-btn--soft" style="min-height:32px;padding:0 11px;font-size:.78rem;margin-bottom:.5rem" href="{{ route('product-prices.show', [$tenant, $record]) }}"><i class="ph ph-arrow-left" aria-hidden="true"></i> Voltar à tabela</a>
                <h1>Comparar tabelas</h1>
                <p>Base: {{ $record->name }} @if($other) × {{ $other->name }} @endif</p>
            </div>
        </div>
        @if($other)
            <div class="price-hero-kpis">
                <div class="price-hero-kpi"><span>Aumentaram</span><strong>{{ $compareStats['higher'] }}</strong></div>
                <div class="price-hero-kpi"><span>Reduziram</span><strong>{{ $compareStats['lower'] }}</strong></div>
                <div class="price-hero-kpi"><span>Sem alteração</span><strong>{{ $compareStats['equal'] }}</strong></div>
                <div class="price-hero-kpi"><span>Exclusivos</span><strong>{{ $compareStats['only_a'] + $compareStats['only_b'] }}</strong></div>
            </div>
        @endif
    </header>

    <form method="get" class="price-panel">
        <div class="flex flex-wrap items-end gap-2">
            <label class="grid gap-1 text-xs font-bold flex-1 min-w-[200px]" style="color:var(--pp-muted)">Tabela para comparar
                <select name="other" class="ui-input" data-campo-select data-campo-label="Tabela de comparação" required>
                    <option value="">Selecione a tabela</option>
                    @foreach($alternatives as $option)
                        <option value="{{ $option->id }}" @selected($other?->id === $option->id)>{{ $option->name }}</option>
                    @endforeach
                </select>
            </label>
            <button class="ui-btn ui-btn--primary"><i class="ph ph-scales" aria-hidden="true"></i> Comparar</button>
        </div>
    </form>

    @if($other)
        @php
            $chartRows = $rows->filter(fn ($r) => $r['diff_percent'] !== null)->sortByDesc(fn ($r) => abs((float) $r['diff_percent']))->take(10);
            $maxAbsPct = max(1, (float) $chartRows->max(fn ($r) => abs((float) $r['diff_percent'])));
        @endphp
        @if($chartRows->isNotEmpty())
            <section class="price-panel">
                <div class="pp-panel-head">
                    <div>
                        <h2><i class="ph-fill ph-chart-bar" aria-hidden="true"></i> Maiores variações (%)</h2>
                        <p>Comparando {{ $other->name }} em relação a {{ $record->name }}.</p>
                    </div>
                </div>
                <div class="pp-bar-list">
                    @foreach($chartRows as $cr)
                        @php $isUp = (float) $cr['diff_percent'] > 0; $isDown = (float) $cr['diff_percent'] < 0; @endphp
                        <div class="pp-bar-row">
                            <div class="pp-bar-meta">
                                <span>{{ $cr['name'] }} ({{ $cr['unit'] }})</span>
                                <strong style="color:{{ $isUp ? 'var(--pp-danger)' : ($isDown ? 'var(--pp-success)' : 'var(--pp-muted)') }}">{{ $isUp ? '+' : '' }}{{ number_format($cr['diff_percent'], 1, ',', '.') }}%</strong>
                            </div>
                            <div class="pp-bar-track">
                                <span class="pp-bar-fill" style="width:{{ max(4, round((abs((float) $cr['diff_percent']) / $maxAbsPct) * 100, 1)) }}%;background:{{ $isUp ? 'var(--pp-danger)' : ($isDown ? 'var(--pp-success)' : 'var(--pp-info)') }}"></span>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        <section class="price-panel">
            <div class="pp-panel-head">
                <div>
                    <h2><i class="ph-fill ph-list-bullets" aria-hidden="true"></i> Detalhamento completo ({{ $rows->count() }} itens ativos)</h2>
                    <p>Comparação direta entre itens ativos nas duas tabelas.</p>
                </div>
            </div>

            {{-- Cards responsivos no mobile (sem corte horizontal nem unidade quebrada) --}}
            <div class="pp-compare-mobile">
                @foreach($rows as $row)
                    @php $d = $row['difference'] !== null ? (float) $row['difference'] : null; @endphp
                    <article class="pp-compare-card">
                        <div class="pp-compare-card-head">
                            <span class="flex items-center gap-2 min-w-0">
                                <x-campo-product-icon :product="$row['product']" :size="32" />
                                <span class="min-w-0">
                                    <strong class="block truncate">{{ $row['name'] }}</strong>
                                    <span class="pp-unit-pill">{{ $row['unit'] }}</span>
                                </span>
                            </span>
                            @if($row['diff_percent'] !== null)
                                <span class="pp-badge {{ $row['diff_percent'] > 0 ? 'is-off' : ($row['diff_percent'] < 0 ? 'is-high' : 'is-medium') }}">{{ $row['diff_percent'] > 0 ? '+' : '' }}{{ number_format($row['diff_percent'], 1, ',', '.') }}%</span>
                            @else
                                <span class="pp-badge">{{ $row['a'] !== null ? 'Só base' : 'Só comparada' }}</span>
                            @endif
                        </div>
                        <div class="pp-compare-grid">
                            <div class="pp-compare-cell">
                                <small>{{ $record->name }}</small>
                                <strong>{{ $row['a'] !== null ? 'R$ '.number_format((float) $row['a'], 4, ',', '.') : '—' }}</strong>
                            </div>
                            <div class="pp-compare-cell">
                                <small>{{ $other->name }}</small>
                                <strong>{{ $row['b'] !== null ? 'R$ '.number_format((float) $row['b'], 4, ',', '.') : '—' }}</strong>
                            </div>
                        </div>
                        @if($d !== null)
                            <small style="color:var(--pp-muted);font-variant-numeric:tabular-nums">Diferença: <strong>{{ $d > 0 ? '+' : '' }}R$ {{ number_format($d, 4, ',', '.') }}</strong></small>
                        @endif
                    </article>
                @endforeach
            </div>

            {{-- Tabela completa no desktop --}}
            <div class="pp-compare-desktop">
                <table class="w-full text-sm" style="border-collapse:collapse;min-width:640px">
                    <thead>
                        <tr style="border-bottom:1px solid var(--pp-line);color:var(--pp-muted);font-size:.75rem;text-transform:uppercase">
                            <th class="text-left p-2.5">Produto</th>
                            <th class="text-right p-2.5">{{ $record->name }}</th>
                            <th class="text-right p-2.5">{{ $other->name }}</th>
                            <th class="text-right p-2.5">Diferença</th>
                            <th class="text-right p-2.5">Variação</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rows as $row)
                            @php $d = $row['difference'] !== null ? (float) $row['difference'] : null; @endphp
                            <tr style="border-bottom:1px solid var(--pp-line)">
                                <td class="p-2.5">
                                    <span class="flex items-center gap-2">
                                        <x-campo-product-icon :product="$row['product']" :size="28" />
                                        <strong>{{ $row['name'] }}</strong>
                                        <span class="pp-unit-pill">{{ $row['unit'] }}</span>
                                    </span>
                                </td>
                                <td class="p-2.5 text-right" style="font-variant-numeric:tabular-nums;white-space:nowrap">{{ $row['a'] !== null ? 'R$ '.number_format((float) $row['a'], 4, ',', '.') : '—' }}</td>
                                <td class="p-2.5 text-right" style="font-variant-numeric:tabular-nums;white-space:nowrap">{{ $row['b'] !== null ? 'R$ '.number_format((float) $row['b'], 4, ',', '.') : '—' }}</td>
                                <td class="p-2.5 text-right" style="font-variant-numeric:tabular-nums;white-space:nowrap">{{ $d !== null ? ($d > 0 ? '+' : '').'R$ '.number_format($d, 4, ',', '.') : '—' }}</td>
                                <td class="p-2.5 text-right" style="white-space:nowrap">
                                    @if($row['diff_percent'] !== null)
                                        <span class="pp-badge {{ $row['diff_percent'] > 0 ? 'is-off' : ($row['diff_percent'] < 0 ? 'is-high' : 'is-medium') }}">{{ $row['diff_percent'] > 0 ? '+' : '' }}{{ number_format($row['diff_percent'], 1, ',', '.') }}%</span>
                                    @else — @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</div>
@endsection
