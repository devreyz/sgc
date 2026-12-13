(() => {
    const messages = {
        403: ['Acesso restrito', 'Sua conta não tem permissão para concluir esta ação.'],
        419: ['Sua sessão expirou', 'Entre novamente antes de continuar.'],
        429: ['Muitas solicitações seguidas', 'Aguarde um momento antes de tentar novamente.'],
        503: ['Serviço temporariamente indisponível', 'Confira se sua conexão está ativa e aguarde um momento. Se você estava salvando algo, confira o registro antes de tentar novamente.'],
    };
    const serverError = ['Ocorreu um erro no servidor', 'Não conseguimos concluir a operação. Se você estava salvando algo, confira o registro antes de tentar novamente.'];

    function register() {
        window.Livewire.hook('request', ({ fail }) => {
            fail(({ status, preventDefault }) => {
                const message = messages[status] ?? (status >= 500 ? serverError : null);
                const dialog = document.getElementById('campo-filament-error');
                if (!message || typeof dialog?.showModal !== 'function') return;

                dialog.querySelector('[data-campo-error-code]').textContent = 'Erro ' + status;
                dialog.querySelector('#campo-filament-error-title').textContent = message[0];
                dialog.querySelector('#campo-filament-error-description').textContent = message[1];
                dialog.querySelector('[data-campo-error-login]').hidden = status !== 419;
                if (!dialog.open) dialog.showModal();
                preventDefault();
            });
        });
    }

    if (window.Livewire) register();
    else document.addEventListener('livewire:init', register, { once: true });
})();
