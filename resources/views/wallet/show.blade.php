@extends('layouts.campo')

@section('title', 'Minha carteirinha')
@section('page-title', 'Minha carteirinha')
@section('user-role', 'Associado')

@section('content')
<div class="col-span-full"><div class="ui-page mx-auto grid w-full max-w-5xl gap-4">
    <x-member-card.header title="Minha carteirinha" :subtitle="$tenant->name" />

    @if($associate)
        @php
            $params = ['tenant' => $tenant->slug];
            $photo = app(\App\Services\MemberCardPdf::class)->photo($associate, $user);
            if (! $photo && $user->avatar) {
                $photo = \Illuminate\Support\Str::startsWith($user->avatar, ['http://', 'https://']) ? $user->avatar : Storage::url($user->avatar);
            }
            $document = \App\Support\DocumentMask::forCardOwner($associate->cpf_cnpj);
            $documentLabel = strlen(preg_replace('/\D/', '', $document)) === 14 ? 'CNPJ' : 'CPF';
        @endphp
        <div class="grid min-w-0 gap-4 lg:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)] lg:items-start">
            <section class="ui-section" aria-labelledby="member-card-preview">
                <header class="ui-section__header">
                    <div class="ui-section__heading">
                        <span class="ui-icon-box" data-tone="success"><i class="ph-duotone ph-identification-card" aria-hidden="true"></i></span>
                        <div class="ui-section__copy"><h2 id="member-card-preview">Prévia da carteirinha</h2><p>Cópia para identificação</p></div>
                    </div>
                </header>
                <div class="ui-section__body bg-[var(--ui-color-surface-soft)]">
                    <article class="relative isolate mx-auto grid min-w-0 max-w-md overflow-hidden rounded-2xl border border-[var(--ui-color-border)] bg-[#fffefa] text-[#20382c] shadow-sm">
                        <div class="bg-[#173c2e] px-4 py-3 text-sm leading-tight font-bold text-white">{{ $tenant->name }}</div>
                        <div class="grid grid-cols-[auto_minmax(0,1fr)] items-start gap-3 p-4">
                            @if($photo)
                                <img src="{{ $photo }}" alt="" class="aspect-[3/4] w-14 rounded-md object-cover sm:w-20">
                            @else
                                <span class="grid aspect-[3/4] w-14 place-items-center rounded-md bg-[#eaf0e7] text-xl text-[#315844] sm:w-20"><i class="ph-duotone ph-user" aria-hidden="true"></i></span>
                            @endif
                            <div class="min-w-0">
                                <p class="m-0 text-xs text-[#526958]">Nome do associado</p>
                                <h3 class="m-0 break-words text-base leading-tight font-bold">{{ $memberDisplayName }}</h3>
                                <div class="mt-3 grid grid-cols-[minmax(0,1fr)_clamp(3rem,16vw,5rem)] items-end gap-2">
                                    <dl class="m-0 min-w-0"><dt class="text-xs text-[#526958]">Matrícula</dt><dd class="m-0 break-words text-sm font-semibold">{{ $membershipCard['member_number'] }}</dd></dl>
                                    <img src="{{ \App\Support\CampoDot::image(\App\Support\CampoDot::DISPLAY_CODE) }}" alt="" class="w-full">
                                </div>
                            </div>
                        </div>
                    </article>
                </div>
                <footer class="ui-section__footer flex flex-wrap items-center gap-2">
                    <a class="ui-btn ui-btn--primary" data-sgc-pdf data-sgc-pdf-browser target="_blank" rel="noopener" href="{{ route('wallet.print-card', $params) }}">
                        <i class="ph ph-printer" aria-hidden="true"></i> Abrir PDF para impressão
                    </a>
                    <a class="ui-btn ui-btn--ghost" data-sgc-pdf data-sgc-pdf-browser target="_blank" rel="noopener" href="{{ route('wallet.print-card', $params + ['cut_marks' => 0]) }}">Sem marcas de recorte</a>
                </footer>
            </section>

            <section class="ui-section" aria-labelledby="member-card-details">
                <header class="ui-section__header">
                    <div class="ui-section__heading">
                        <span class="ui-icon-box" data-tone="info"><i class="ph-duotone ph-user-circle" aria-hidden="true"></i></span>
                        <div class="ui-section__copy"><h2 id="member-card-details">Dados de identificação</h2></div>
                    </div>
                </header>
                <div class="ui-section__body">
                    <dl class="m-0 grid grid-cols-2 gap-x-3 gap-y-4 text-sm">
                        @foreach(array_filter([
                            'Matrícula' => $membershipCard['member_number'],
                            $documentLabel => $document,
                            'Admissão' => $membershipCard['member_since'] ? \Illuminate\Support\Carbon::parse($membershipCard['member_since'])->format('d/m/Y') : null,
                            'Nascimento' => $associate->birth_date?->format('d/m/Y'),
                            'RG' => $associate->rg,
                            'Município' => implode(' / ', array_filter([$associate->city, $associate->state])),
                            'CAF / DAP' => $associate->dap_caf,
                            'Propriedade' => $associate->property_name,
                        ]) as $label => $value)
                            <div class="min-w-0"><dt class="text-xs text-[var(--ui-color-text-secondary)]">{{ $label }}</dt><dd class="m-0 break-words font-semibold">{{ $value }}</dd></div>
                        @endforeach
                    </dl>
                    <p class="mt-4 mb-0 flex gap-2 rounded-xl bg-[var(--ui-color-surface-soft)] p-3 text-sm text-[var(--ui-color-text-secondary)]">
                        <i class="ph ph-info mt-0.5" aria-hidden="true"></i> Esta via serve para identificação. Para entrar pela carteirinha, use a via emitida pela organização.
                    </p>
                </div>
            </section>
        </div>
    @else
        <section class="ui-section ui-section__body">Nenhuma carteirinha vinculada a esta conta nesta organização.</section>
    @endif
</div></div>
@endsection
