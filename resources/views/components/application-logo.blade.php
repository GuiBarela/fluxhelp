{{-- Logo da marca: o enviado em Administração → Marca ou, sem ele, o símbolo padrão com o nome do produto. Defina a altura pela classe (ex.: h-9). --}}
@php($logoUrl = \App\Support\Brand::logoUrl())
<span {{ $attributes->class('inline-flex items-center') }}>
    @if ($logoUrl)
        <img src="{{ $logoUrl }}" alt="{{ \App\Support\Brand::name() }}" class="h-full w-auto">
    @else
        <svg viewBox="0 0 64 64" class="h-full w-auto shrink-0" aria-hidden="true">
            <rect width="64" height="64" rx="14" class="fill-indigo-500" />
            <rect x="14" y="17" width="36" height="7" rx="3.5" fill="rgb(var(--brand-contrast))" />
            <rect x="14" y="29" width="26" height="7" rx="3.5" fill="rgb(var(--brand-contrast))" opacity=".85" />
            <rect x="14" y="41" width="16" height="7" rx="3.5" fill="rgb(var(--brand-contrast))" opacity=".7" />
        </svg>
        <span class="ms-2 whitespace-nowrap text-xl font-bold leading-none tracking-tight text-gray-800">{{ \App\Support\Brand::name() }}</span>
    @endif
</span>
