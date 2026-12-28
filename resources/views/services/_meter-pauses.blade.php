    @once
    @endonce
    @php
        $pauseKey = 'meter_pauses_'.$meterStartField;
        $savedPauses = data_get($execution->values, $pauseKey, '[]');
    @endphp
    <fieldset class="sgc-meter-pauses" data-meter-pauses>
        <legend>Pausas do horímetro</legend>
        <p class="sgc-meter-pauses__hint">O intervalo entre a pausa e o retorno é descontado das horas do serviço.</p>
        <button type="button" data-add><i class="ph ph-plus" aria-hidden="true"></i> Adicionar pausa</button>
        <input type="hidden" name="values[{{ $pauseKey }}]" value="{{ ($restoreOld ?? true) ? old('values.'.$pauseKey, $savedPauses) : $savedPauses }}">
        <div class="sgc-meter-pauses__list" data-pause-list></div>
        <template>
            <div class="sgc-meter-pauses__row">
                <label>Leitura na pausa <input type="number" min="0" step="any" required></label>
                <label>Leitura no retorno <input type="number" min="0" step="any" required></label>
                <button type="button" data-remove>Remover pausa</button>
            </div>
        </template>
    </fieldset>
    <script>
    (() => {
        const box = document.currentScript.previousElementSibling;
        const list = box.querySelector('[data-pause-list]');
        const stored = box.querySelector('input[type=hidden]');
        function sync() {
            stored.value = JSON.stringify(Array.from(list.children, row => {
                const [stop, resume] = row.querySelectorAll('input');
                return {stop: stop.value, resume: resume.value};
            }));
            stored.dispatchEvent(new Event('input', {bubbles:true}));
        }
        function add(pause = {}) {
            const row = box.querySelector('template').content.firstElementChild.cloneNode(true);
            const [stop, resume] = row.querySelectorAll('input');
            stop.value = pause.stop ?? '';
            resume.value = pause.resume ?? '';
            row.querySelector('[data-remove]').onclick = () => { row.remove(); sync(); };
            list.append(row);
            return stop;
        }
        function restore() {
            list.replaceChildren();
            try {
                const pauses = JSON.parse(stored.value || '[]');
                if (Array.isArray(pauses)) pauses.forEach(add);
            } catch { stored.value = '[]'; }
        }
        stored.addEventListener('restore-pauses', restore);
        restore();
        list.addEventListener('input', sync);
        box.querySelector('[data-add]').onclick = () => {
            add().focus();
            sync();
        };
    })();
    </script>
