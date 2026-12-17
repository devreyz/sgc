<div class="dot-shortcuts col-span-full flex flex-wrap items-center gap-2" role="group" aria-label="Atalhos do DOT" hidden>
    <span aria-hidden="true"><i class="ph ph-waveform"></i> DOT</span>
    @foreach($commands as $label => $command)
        <button type="button" data-dot-start="{{ $command }}">{{ $label }}</button>
    @endforeach
</div>
