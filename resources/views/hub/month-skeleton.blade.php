<div class="home-month-skeleton" data-month-skeleton hidden aria-hidden="true">
    @foreach([35, 64, 45, 82, 57, 95, 70, 48] as $height)
        <span style="--bar-height: {{ $height }}%"></span>
    @endforeach
</div>
