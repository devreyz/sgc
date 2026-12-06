@props(['title', 'subtitle', 'icon' => 'ph-identification-card'])

<header {{ $attributes->class(['relative isolate flex flex-wrap items-center justify-between gap-4 overflow-hidden rounded-[22px] bg-[var(--sgc-rail)] p-5 text-[var(--sgc-rail-text)] sm:p-6']) }}>
    <div class="pointer-events-none absolute -top-24 -right-20 -z-10 h-64 w-64 rounded-full border border-[var(--sgc-accent)] opacity-25" aria-hidden="true">
        <span class="absolute inset-6 rounded-full border border-current"></span><span class="absolute inset-12 rounded-full border border-current"></span>
    </div>
    <div class="flex min-w-0 items-center gap-3">
        <span class="grid size-12 shrink-0 place-items-center rounded-[14px] border border-[var(--sgc-rail-divider)] bg-white/5 text-[var(--sgc-accent)] text-2xl" aria-hidden="true">
            <i class="ph-duotone {{ $icon }}"></i>
        </span>
        <div class="min-w-0">
            <h1 class="m-0 break-words text-xl leading-tight font-bold tracking-tight sm:text-2xl">{{ $title }}</h1>
            <p class="mt-1 mb-0 break-words text-sm text-[var(--sgc-rail-muted)]">{{ $subtitle }}</p>
        </div>
    </div>
    {{ $slot }}
</header>
