@php
    $money = fn ($value, int $places = 2) => 'R$ '.number_format((float) $value, $places, ',', '.');
@endphp
<div class="space-y-3 text-sm">
    <p>{{ $report['rows']->count() }} divergência(s) · {{ $report['eligible']->count() }} elegível(is)</p>
    @if (!$canCorrect)
        <p>O projeto precisa estar em execução ou com entregas encerradas para corrigir os preços.</p>
    @endif
    @if ($report['eligible']->isNotEmpty())
        <p>Bruto das distribuições elegíveis: {{ $money($report['before']) }} → {{ $money($report['after']) }}</p>
    @endif
    @if ($report['receipts']->isNotEmpty())
        <p>{{ $report['receipts']->count() }} comprovante(s) precisarão ser regenerados antes da impressão.</p>
    @endif
    <div class="max-h-96 overflow-auto">
        <table class="w-full text-left">
            <thead>
                <tr>
                    <th class="p-2">Distribuição</th>
                    <th class="p-2">Cliente</th>
                    <th class="p-2">Preço gravado</th>
                    <th class="p-2">Preço vigente</th>
                    <th class="p-2">Situação</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report['rows'] as $row)
                    @php($delivery = $row['delivery'])
                    <tr class="border-t">
                        <td class="p-2">#{{ $delivery->id }} · {{ $delivery->delivery_date?->format('d/m/Y') }}</td>
                        <td class="p-2">{{ $delivery->destination_name }}</td>
                        <td class="p-2">{{ $money($delivery->unit_price, 4) }}</td>
                        <td class="p-2">{{ $money($delivery->current_price, 4) }}</td>
                        <td class="p-2">
                            {{ $row['blocked'] ?? 'Pode corrigir' }}
                            @if ($row['receipt'] && !$row['blocked'])
                                · Regenerar comprovante {{ $row['receipt']->formatted_number }}
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
