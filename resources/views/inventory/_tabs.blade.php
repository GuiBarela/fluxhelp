{{-- Abas da área de Inventário. Uso: @include('inventory._tabs') --}}
@php
    // Só as abas liberadas no setor da pessoa (inventario / infraestrutura).
    $tabs = array_filter([
        ['Ativos', 'assets.index', 'assets.*', 'inventario'],
        ['Estoque', 'stock.index', 'stock.*', 'inventario'],
        ['Licenças', 'licenses.index', 'licenses.*', 'inventario'],
        ['Contratos', 'contracts.index', 'contracts.*', 'inventario'],
        ['Servidores e domínios', 'infra.index', ['infra.*', 'servers.*', 'domains.*'], 'infraestrutura'],
    ], fn ($tab) => Gate::allows($tab[3]));
@endphp

<div class="border-b border-gray-200">
    <nav class="-mb-px flex gap-6 overflow-x-auto" aria-label="Abas do inventário">
        @foreach ($tabs as [$label, $route, $pattern])
            @php($active = request()->routeIs(...(array) $pattern))
            <a href="{{ route($route) }}" @class([
                'whitespace-nowrap border-b-2 px-1 py-3 text-sm font-medium',
                'border-indigo-500 text-indigo-600' => $active,
                'border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-700' => ! $active,
            ]) @if($active) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
</div>
