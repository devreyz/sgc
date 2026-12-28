<h2>Encarte de mensalidades</h2>
<p>Imprima a lista de meses para recortar e grampear à carteira.</p>
<form action="{{ $bookletUrl }}" method="get" data-sgc-pdf-form="Encarte de mensalidades" target="_blank" class="ui-scope my-3 grid gap-3 sm:grid-cols-3">
    @if(isset($bookletAssociates))
        <label class="ui-field col-span-1">Sócio<select class="ui-select" name="associate" required>
            @foreach($bookletAssociates as $member)<option value="{{ $member->id }}">{{ $member->display_name }}</option>@endforeach
        </select></label>
    @endif
    <label class="ui-field col-span-1">Ano<input class="ui-input" type="number" name="year" min="2000" max="2099" value="{{ now('America/Sao_Paulo')->year }}" required></label>
    <label class="ui-field col-span-1">Meses<select class="ui-select" name="all_months">
        <option value="0">Mensalidades previstas (ou 12 meses em branco)</option>
        <option value="1">12 meses em branco</option>
    </select></label>
    <div class="self-end"><button class="ui-btn ui-btn--primary" type="submit"><i class="ph ph-printer" aria-hidden="true"></i> Abrir encarte</button></div>
</form>
