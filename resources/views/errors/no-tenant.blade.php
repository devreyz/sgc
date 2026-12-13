@include('errors.campo', [
    'status' => 403,
    'heading' => 'Sem acesso à organização',
    'description' => $message ?? 'Sua conta precisa estar vinculada a uma organização para acessar este painel.',
])
