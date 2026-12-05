<section class="booklet"><div class="caption">Encarte anual · recorte e grampeie à carteira</div><div class="strip">
        <span class="ring ring-a"></span><span class="ring ring-b"></span>
        <div class="strip-header"><h2>Mensalidades · {{ $year }}</h2><p style="font-size:{{ mb_strlen($name)>55 ? '1.8mm' : '2.1mm' }}">{{ $name }} · Matrícula {{ $number }}</p></div>
        <table>@foreach($yearDates->chunk(2) as $row)<tr>@foreach($row as $due)<td>{{ $due->format('m/y') }} <span class="rubric-line"></span></td>@endforeach @if($row->count() === 1)<td></td>@endif</tr>@endforeach</table>
        <p class="note">Rubrica manual após confirmação do pagamento. Consulte o portal para a situação atualizada.</p>
    </div></section>
