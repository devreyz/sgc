@extends('layouts.campo')

@section('title', 'Conferência documental')
@section('page-title', 'Conferência documental')

@php
    $bentoNavigation = \App\Support\PortalNavigation::make('accounting', 'processes', $tenant->slug);
    $isInvoice = $snapshot['source'] === 'xml';
    $format = $isInvoice ? 'XML' : 'PDF';
    $externalProducts = collect($snapshot['external']['rows'])->unique(fn ($row) => ($row['code'] ?? '')."\n".$row['product']);
    $localProducts = collect($snapshot['report']['members'])->pluck('rows')->collapse()->unique('product_id')->sortBy('product');
    $labels = ['matched' => 'Coincidente', 'divergent' => 'Divergência', 'ambiguous' => 'Produto ambíguo', 'identity_mismatch' => 'CPF inválido', 'missing_external' => 'Ausente no '.$format, 'missing_internal' => 'Ausente no Sinorb'];
    $display = static function ($value) {
        if (is_array($value)) {
            $scale = max(4, strlen(rtrim(explode('.', $value['quantity'], 2)[1] ?? '', '0')));
            return \App\Services\Documents\ProgramDeliveryReport::decimal($value['quantity'], $scale).' '.$value['unit']
                .' · R$ '.\App\Services\Documents\ProgramDeliveryReport::decimal($value['gross'], 2);
        }
        return $value !== null && $value !== '' ? (string) $value : '—';
    };
@endphp

@section('content')
<main class="col-span-full mx-auto grid w-full max-w-5xl gap-4 pb-5">
    <a class="w-fit text-sm underline" href="{{ route('accounting.program-documents.index', $tenant->slug) }}">Voltar aos documentos de fornecimento</a>
    @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    <section class="grid gap-2 rounded-xl border border-[var(--color-border)] bg-[var(--color-surface)] p-4">
        <h2 class="font-semibold">{{ $document->title }}</h2>
        <p class="text-sm">{{ $isInvoice ? 'Nota '.$snapshot['external']['number'].' · série '.$snapshot['external']['series'] : $snapshot['external']['cpr'] }} · {{ $matched }} coincidentes · {{ $differences }} divergências</p>
        @if($isInvoice)
            <p class="text-sm">{{ $snapshot['external']['issuer']['name'] }} → {{ $snapshot['external']['recipient']['name'] }}</p>
            <p class="text-sm">Conferência interna. A situação fiscal deve ser consultada na SEFAZ.</p>
        @elseif(filled($snapshot['external']['delivery_code']))
            <p class="text-sm">Código da entrega {{ $snapshot['external']['delivery_code'] }}</p>
        @endif
        @if(! $isInvoice && filled($snapshot['external']['organization'] ?? null))
            <p class="text-sm">{{ $snapshot['external']['organization'] }}</p>
        @endif
        <a class="w-fit text-sm underline" href="{{ route('accounting.program-documents.file', [$tenant->slug, $document->id]) }}">Baixar {{ $format }} original</a>
        @if($document->status === 'approved')
            <p role="status" class="text-sm">Conferência aprovada.</p>
        @elseif($document->status === 'cancelled')
            <p role="status" class="text-sm">Conferência cancelada · {{ $document->document_settings['reason'] }}</p>
        @elseif($canManage && $differences === 0)
            <form method="POST" action="{{ route('accounting.program-documents.approve', [$tenant->slug, $document->id]) }}">
                @csrf <button class="campo-button campo-button--accent" type="submit">Aprovar conferência</button>
            </form>
        @endif
        @if($canManage && $document->status === 'review' && $differences > 0)
            <details class="text-sm">
                <summary class="cursor-pointer">Relacionar produto do {{ $format }} ao Sinorb</summary>
                <form method="POST" class="mt-2 grid gap-2" action="{{ route('accounting.program-documents.map-product', [$tenant->slug, $document->id]) }}">
                    @csrf
                    <label class="grid gap-1">Produto no {{ $format }}
                        <select class="rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] p-2" name="external_row" required>
                            @foreach($externalProducts as $index => $line)<option value="{{ $index }}">{{ $line['product'] }} {{ isset($line['code']) ? '· '.$line['code'] : '' }}</option>@endforeach
                        </select>
                    </label>
                    <label class="grid gap-1">Produto no projeto
                        <select class="rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] p-2" name="product_id" required>
                            @foreach($localProducts as $line)<option value="{{ $line['product_id'] }}">{{ $line['product'] }} · #{{ $line['product_id'] }}</option>@endforeach
                        </select>
                    </label>
                    <label class="grid gap-1">Motivo <input class="rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] p-2" name="reason" maxlength="500" required></label>
                    <button class="campo-button w-fit" type="submit">Salvar vínculo</button>
                </form>
            </details>
        @endif
        @if(!empty($snapshot['product_mapping_history']))
            <details class="text-sm">
                <summary class="cursor-pointer">Histórico de vínculos de produtos</summary>
                <ul class="mt-2 grid gap-2">
                    @foreach(array_reverse($snapshot['product_mapping_history']) as $entry)
                        <li><strong>{{ $entry['external_name'] }} → {{ $entry['internal_name'] }}</strong> · {{ $entry['reason'] }}</li>
                    @endforeach
                </ul>
            </details>
        @endif
        @if($canManage && in_array($document->status, ['review', 'approved'], true))
            <details class="text-sm">
                <summary class="cursor-pointer">Cancelar conferência</summary>
                <form class="mt-2 grid gap-2" method="POST" action="{{ route('accounting.program-documents.cancel', [$tenant->slug, $document->id]) }}">
                    @csrf
                    <label class="grid gap-1">Motivo <input class="rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] p-2" name="reason" maxlength="500" required></label>
                    <button type="submit" class="campo-button w-fit">Confirmar cancelamento</button>
                </form>
            </details>
        @endif
    </section>
    <nav class="flex flex-wrap gap-3 text-sm" aria-label="Filtrar resultado">
        @foreach(['all' => 'Todos', 'differences' => 'Divergências', 'matched' => 'Coincidentes'] as $key => $label)
            <a class="underline" @if($key === $filter) aria-current="page" @endif href="{{ route('accounting.program-documents.review', [$tenant->slug, $document->id, 'filter' => $key]) }}">{{ $label }}</a>
        @endforeach
    </nav>
    <div class="overflow-x-auto rounded-xl border border-[var(--color-border)] bg-[var(--color-surface)]">
        <table class="w-full text-left text-sm">
            <thead><tr><th class="p-3">Registro</th><th class="p-3">Sinorb</th><th class="p-3">{{ $format }}</th><th class="p-3">Resultado</th></tr></thead>
            <tbody>
            @forelse($results as $item)
                <tr class="border-t border-[var(--color-border)]">
                    <th scope="row" class="p-3 font-medium">{{ $item['label'] }}
                        @if(! $isInvoice && is_array($item['expected'] ?? $item['actual']) && isset(($item['expected'] ?? $item['actual'])['cpf']))
                            <small class="block font-normal">CPF {{ \App\Support\DocumentMask::forDisplay(($item['expected'] ?? $item['actual'])['cpf']) }}</small>
                        @endif
                        @if(!empty($item['expected']['distribution_ids']) && is_array($item['expected']))<small class="block font-normal">Distribuições {{ implode(', ', $item['expected']['distribution_ids']) }}</small>@endif
                        @if(!empty($item['actual']['sources']) && is_array($item['actual']))
                            <small class="block font-normal">{{ $format }} · {{ implode(', ', $item['actual']['sources']) }}</small>
                        @endif
                    </th>
                    <td class="p-3">{{ $display($item['expected']) }}</td>
                    <td class="p-3">{{ $display($item['actual']) }}</td>
                    <td class="p-3">{{ $labels[$item['status']] }}</td>
                </tr>
            @empty
                <tr><td class="p-3" colspan="4">Nenhum registro para este filtro.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $results->links() }}
</main>
@endsection
