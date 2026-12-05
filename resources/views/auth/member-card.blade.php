@extends('layouts.security-public')
@php($redirectAuthenticatedUsers = false)
@section('title', 'Acesso do associado')
@section('content')
<main class="mx-auto w-full max-w-md rounded-2xl border border-green-900/10 bg-white p-6 text-green-950 shadow-sm">
    @if($organization?->logo)<img class="mb-4 h-14 max-w-full object-contain" src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($organization->logo) }}" alt="{{ $organization->name }}">@endif
    <h1 class="text-xl font-bold">{{ $organization?->name ?? 'Acesso do associado' }}</h1>
    <p class="my-3 text-sm">Digite o código de oito números impresso no verso da sua carteirinha.</p>
    @if($errors->any())<p role="alert" class="mb-3 text-sm text-red-800">Não foi possível acessar. Confira a carteirinha e tente mais tarde.</p>@endif
    <form method="post" action="{{ route('member-card.login') }}" class="grid gap-4">
        @csrf
        @if($identifier)<input type="hidden" name="identifier" value="{{ $identifier }}">
        @else<label class="grid gap-1 text-sm">Identificador da carteirinha<input name="identifier" required pattern="[a-f0-9]{64}" maxlength="64" autocomplete="off" class="w-full rounded-lg border border-green-900/20 p-3 font-mono text-xs"></label>@endif
        <label class="grid gap-1 text-sm">Código de acesso<input name="code" type="password" inputmode="numeric" pattern="[0-9]{8}" maxlength="8" required autocomplete="off" class="w-full rounded-lg border border-green-900/20 p-3 text-xl tracking-widest"></label>
        <button class="min-h-12 rounded-xl bg-[#173c2e] p-3 font-bold text-white">Entrar no portal</button>
    </form>
    <p class="mt-4 text-xs">Guarde sua carteirinha. Quem possui a imagem dos dois lados pode consultar seus dados. Em caso de perda, peça a revogação à organização.</p>
    <a class="mt-5 inline-block text-sm underline" href="{{ route('login') }}">Entrar com Google, Yahoo ou Passkey</a>
</main>
@endsection
