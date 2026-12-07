@if(session('status'))
    <p role="status" class="rounded-lg bg-[var(--ui-color-primary-soft)] p-3 text-sm">{{ session('status') }}</p>
@endif
@if($errors->any())
    <ul role="alert" class="rounded-lg bg-[var(--ui-color-danger-soft)] p-3 text-sm">
        @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
@endif

