(() => {
    const form = document.querySelector('[data-member-photo]');
    if (!form) return;
    const canvas = form.querySelector('canvas');
    const controls = ['zoom', 'x', 'y'].map(key => form.querySelector(`[data-photo-${key}]`));
    const save = form.querySelector('[data-photo-save]');
    const status = form.querySelector('[data-photo-status]');
    let photo;
    function draw() {
        if (!photo) return;
        const [zoom, x, y] = controls.map(control => Number(control.value));
        const scale = Math.max(canvas.width / photo.width, canvas.height / photo.height) * zoom;
        const width = photo.width * scale;
        const height = photo.height * scale;
        canvas.getContext('2d').drawImage(photo, (canvas.width - width) * x, (canvas.height - height) * y, width, height);
    }
    controls.forEach(control => control.addEventListener('input', draw));
    form.querySelector('[data-photo-source]').addEventListener('change', async event => {
        const file = event.target.files[0];
        if (!file) return;
        save.disabled = true;
        if (file.size > 10 * 1024 * 1024) { status.textContent = 'Escolha uma imagem de até 10 MB.'; return; }
        try {
            const next = await createImageBitmap(file, { imageOrientation: 'from-image' });
            photo?.close(); photo = next;
            controls.forEach((control, index) => { control.value = index === 0 ? 1 : .5; });
            const current = form.querySelector('[data-photo-current]');
            if (current) current.hidden = true;
            canvas.hidden = false;
            draw(); save.disabled = false; status.textContent = '';
        } catch { status.textContent = 'Não foi possível abrir a imagem.'; }
    });
    form.addEventListener('submit', event => {
        event.preventDefault();
        if (!photo || save.disabled) return;
        save.disabled = true;
        canvas.toBlob(async blob => {
            try {
                const data = new FormData(form);
                data.set('photo', blob, 'photo.jpg');
                const response = await fetch(form.action, { method: 'POST', body: data, headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error('Upload failed');
                status.textContent = 'Fotografia atualizada.';
            } catch { status.textContent = 'Não foi possível salvar a fotografia. Tente novamente.'; }
            finally { save.disabled = false; }
        }, 'image/jpeg', .9);
    });
})();
