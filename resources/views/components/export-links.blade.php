@props(['route'])

{{-- Baixa a listagem atual (com os filtros aplicados na tela) como planilha. --}}
<div {{ $attributes->merge(['class' => 'flex items-center gap-2 text-sm text-gray-500']) }}>
    <span>Exportar:</span>
    <a href="{{ route($route, ['format' => 'xlsx'] + request()->query()) }}" class="link">Excel</a>
    <span aria-hidden="true">·</span>
    <a href="{{ route($route, ['format' => 'csv'] + request()->query()) }}" class="link">CSV</a>
</div>
