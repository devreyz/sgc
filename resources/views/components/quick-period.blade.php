@props(['start', 'end'])
<div data-quick-period data-start="{{ $start }}" data-end="{{ $end }}" data-today="{{ today('America/Sao_Paulo')->toDateString() }}" class="quick-tools" role="group" aria-label="Preencher período" hidden>
    <button type="button" data-period="today">Hoje</button>
    <button type="button" data-period="week">Últimos 7 dias</button>
    <button type="button" data-period="month">Este mês</button>
    <button type="button" data-period="clear">Limpar datas</button>
</div>
