@extends('layouts.campo')

@section('title', 'Preferências de notificação')
@section('page-title', 'Preferências de notificação')
@section('user-role', 'Administração')

@push('styles')
<style>
    .notify-settings { grid-column: 1 / -1; width: min(100%, 1060px); margin-inline: auto; }
    .notify-settings form, .notify-settings section { display: grid; gap: .75rem; }
    .notify-settings h2 { margin: .6rem 0 0; font-size: 1.02rem; font-weight: 750; }
    .notify-settings .notify-event { display: grid; grid-template-columns: minmax(0, 1.5fr) minmax(0, 1fr); gap: .7rem 1rem; padding: 1rem; border: 1px solid var(--ui-color-border); border-radius: .85rem; background: var(--ui-color-surface); }
    .notify-settings h3 { margin: 0; font-size: .95rem; font-weight: 700; }
    .notify-settings .notify-event p { margin: .2rem 0 0; color: var(--ui-color-text-secondary); font-size: .8rem; }
    .notify-settings .notify-event-controls { display: flex; flex-wrap: wrap; align-items: center; gap: .6rem .8rem; }
    .notify-settings label { display: inline-flex; align-items: center; gap: .35rem; font-size: .82rem; }
    .notify-settings input[type=checkbox] { width: 1.05rem; height: 1.05rem; accent-color: var(--ui-color-primary); }
    .notify-settings select { min-height: 39px; padding: .35rem .55rem; border: 1px solid var(--ui-color-border); border-radius: .5rem; background: var(--ui-color-surface-soft); color: var(--ui-color-text); }
    .notify-settings fieldset { grid-column: 1 / -1; min-width: 0; border: 0; padding: 0; }
    .notify-settings legend { padding: 0; margin-bottom: .3rem; color: var(--ui-color-text-secondary); font-size: .8rem; }
    .notify-settings .notify-roles { display: flex; flex-wrap: wrap; gap: .4rem; }
    .notify-settings .notify-roles label { padding: .32rem .5rem; border: 1px solid var(--ui-color-border); border-radius: .5rem; background: var(--ui-color-surface-soft); }
    .notify-settings .notify-save { display: flex; justify-content: flex-end; margin-top: .4rem; }
    .notify-settings .notify-save button { min-height: 44px; border: 0; padding: .6rem .95rem; border-radius: .6rem; background: var(--ui-color-primary); color: var(--sgc-on-primary); font-weight: 750; }
    @media (max-width: 700px) { .notify-settings .notify-event { grid-template-columns: minmax(0, 1fr); } }
</style>
@endpush

@section('content')
<div class="notify-settings">
    <header class="notify-settings-head">
        <div>
            <h1>Preferências de notificação</h1>
            <p>Escolha quais eventos aparecem na central, chegam ao app Android e para quais funções são enviados.</p>
        </div>
        <a class="sgc-filter-toggle-btn" href="{{ route('notifications.index', ['tenant' => $tenant]) }}" style="text-decoration:none;">
            <i class="ph ph-arrow-left" aria-hidden="true"></i>
            <span>Central de avisos</span>
        </a>
    </header>
    <form method="POST" action="{{ route('notifications.settings.update', ['tenant' => $tenant]) }}">
        @csrf
        @method('PUT')
        @foreach(collect($catalog)->groupBy('group') as $group => $events)
            <section aria-labelledby="event-group-{{ $loop->index }}">
                <h2 id="event-group-{{ $loop->index }}">{{ $group }}</h2>
                @foreach($events as $key => $event)
                    @php($saved = $preferences->get($key))
                    <article class="notify-event">
                        <div><h3>{{ $event['label'] }}</h3><p>{{ $event['description'] }}</p></div>
                        <div class="notify-event-controls">
                            <label><input type="hidden" name="events[{{ $key }}][database_enabled]" value="0">
                                <input type="checkbox" name="events[{{ $key }}][database_enabled]" value="1" @checked($saved?->database_enabled ?? $event['databaseDefault'])> Central
                            </label>
                            <label title="{{ $event['pushAllowed'] ? 'Enviar ao aplicativo Android' : 'Envio ao Android indisponível para este evento' }}">
                                <input type="hidden" name="events[{{ $key }}][push_enabled]" value="0">
                                <input type="checkbox" name="events[{{ $key }}][push_enabled]" value="1" @checked($event['pushAllowed'] && ($saved?->push_enabled ?? $event['pushDefault'])) @disabled(!$event['pushAllowed'])> Android
                            </label>
                            <select name="events[{{ $key }}][priority]" aria-label="Prioridade de {{ $event['label'] }}">
                                @foreach(\App\Support\NotificationEventCatalog::PRIORITIES as $priority)
                                    <option value="{{ $priority }}" @selected(($saved?->priority ?? $event['priority']) === $priority)>{{ ucfirst($priority) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <fieldset>
                            <legend>Destinatários</legend>
                            <div class="notify-roles">
                                @foreach($roleOptions as $role => $label)
                                    <label><input type="checkbox" name="events[{{ $key }}][roles][]" value="{{ $role }}" @checked(in_array($role, $saved?->recipient_roles ?? $event['roles'], true))>{{ $label }}</label>
                                @endforeach
                            </div>
                        </fieldset>
                    </article>
                @endforeach
            </section>
        @endforeach
        <div class="notify-save"><button type="submit"><i class="ph ph-check" aria-hidden="true"></i> Salvar preferências</button></div>
    </form>
</div>
@endsection
