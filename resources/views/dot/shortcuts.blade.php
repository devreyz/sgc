<template data-lume-shortcuts>
    @foreach($commands as $label => $command)
        <button type="button" data-dot-start="{{ $command }}">{{ $label }}</button>
    @endforeach
</template>
