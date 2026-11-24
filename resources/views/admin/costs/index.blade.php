@php
    $brl = fn (?float $v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $sectorMax = max(1, (float) ($bySector->max() ?? 0));
@endphp

<x-app-layout>
    <x-slot name="title">Custos de TI</x-slot>
    <x-slot name="header">
        <div>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Custos de TI</h2>
            <p class="mt-1 text-sm text-gray-500">Calculado a partir das licenças, contratos e equipamentos do inventário. Mantenha os valores atualizados lá.</p>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto space-y-8 px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-5">
                @foreach ([
                    ['Custo mensal recorrente', $brl($monthly), 'text-gray-900', 'licenças + contratos'],
                    ['Por ano', $brl($yearly), 'text-gray-900', 'no ritmo atual'],
                    ['Vagas de licença sem uso', $brl($unusedMonthly), $unusedMonthly > 0 ? 'text-amber-600' : 'text-gray-400', 'por mês'],
                    ["Compras em {$purchases['year']}", $brl($purchases['total']), 'text-gray-900', $purchases['count'].' item(ns)'],
                    ['Equipamentos em uso', $brl($assetValue), 'text-gray-900', 'valor de compra'],
                ] as [$label, $value, $color, $hint])
                    <div class="card rounded-lg p-5">
                        <div class="text-sm text-gray-500">{{ $label }}</div>
                        <div class="mt-1 whitespace-nowrap text-xl font-semibold tabular-nums {{ $color }}">{{ $value }}</div>
                        <div class="text-xs text-gray-400">{{ $hint }}</div>
                    </div>
                @endforeach
            </div>

            <div class="grid gap-6 lg:grid-cols-2">
                <section class="card rounded-lg p-5">
                    <h3 class="font-semibold text-gray-800">Por setor (mensal)</h3>
                    <p class="mb-4 text-xs text-gray-500">Cada vaga de licença em uso conta para o setor de quem usa. Contratos são da empresa toda.</p>
                    @forelse ($bySector as $name => $value)
                        <div class="grid grid-cols-[minmax(6rem,12rem)_1fr] items-center gap-3 py-1 text-sm">
                            <span @class(['truncate', 'text-amber-700' => $name === 'Vagas de licença sem uso', 'text-gray-700' => $name !== 'Vagas de licença sem uso'])>{{ $name }}</span>
                            <span class="flex items-center gap-2">
                                <span class="h-3 rounded-e" style="width: {{ max(1, $value / $sectorMax * 75) }}%; background: {{ $name === 'Vagas de licença sem uso' ? '#f59e0b' : 'var(--chart-1)' }}"></span>
                                <span class="whitespace-nowrap font-medium tabular-nums text-gray-900">{{ $brl($value) }}</span>
                            </span>
                        </div>
                    @empty
                        <p class="text-sm text-gray-500">Sem licenças com valor ou contratos ativos cadastrados.</p>
                    @endforelse
                </section>

                <section class="card rounded-lg p-5">
                    <h3 class="mb-4 font-semibold text-gray-800">Por tipo de gasto (mensal)</h3>
                    @forelse ($byKind as $name => $value)
                        <div class="flex justify-between border-b border-gray-50 py-1.5 text-sm last:border-0">
                            <span class="text-gray-700">{{ $name }}</span>
                            <span class="font-medium tabular-nums text-gray-900">{{ $brl($value) }}</span>
                        </div>
                    @empty
                        <p class="text-sm text-gray-500">Nada cadastrado.</p>
                    @endforelse

                    @if ($purchases['byType']->isNotEmpty())
                        <h4 class="mb-2 mt-6 text-xs font-semibold uppercase tracking-wide text-gray-500">Compras em {{ $purchases['year'] }}</h4>
                        @foreach ($purchases['byType'] as $name => $value)
                            <div class="flex justify-between py-1 text-sm">
                                <span class="text-gray-700">{{ $name }}</span>
                                <span class="tabular-nums text-gray-900">{{ $brl($value) }}</span>
                            </div>
                        @endforeach
                    @endif
                </section>
            </div>

            <section class="card overflow-hidden rounded-lg">
                <h3 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Vence ou renova nos próximos 90 dias</h3>
                @forelse ($upcoming as $item)
                    <a href="{{ $item['url'] }}" class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-50 px-5 py-2.5 text-sm last:border-0 hover:bg-gray-50">
                        <span>
                            <span @class(['font-medium', 'text-red-600' => $item['date']->lte(today()->addDays(15)), 'text-gray-900' => $item['date']->gt(today()->addDays(15))])>{{ $item['date']->format('d/m/Y') }}</span>
                            · {{ $item['what'] }}: <b>{{ $item['name'] }}</b>
                        </span>
                        <span class="text-gray-600">{{ $item['value'] ?? '' }}</span>
                    </a>
                @empty
                    <p class="px-5 py-6 text-center text-sm text-gray-500">Nada vencendo nos próximos 90 dias.</p>
                @endforelse
            </section>

            <div class="grid gap-6 lg:grid-cols-2">
                <section class="card overflow-hidden rounded-lg">
                    <h3 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Licenças (mensal)</h3>
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500">
                            <tr><th class="px-5 py-2 font-medium">Licença</th><th class="px-3 py-2 text-right font-medium">Em uso</th><th class="px-5 py-2 text-right font-medium">Por mês</th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($licenses as $row)
                                <tr>
                                    <td class="px-5 py-2"><a href="{{ route('licenses.show', $row['license']) }}" class="link">{{ $row['license']->name }}</a></td>
                                    <td class="px-3 py-2 text-right tabular-nums">
                                        {{ $row['used'] }}{{ $row['seats'] !== null ? " / {$row['seats']}" : '' }}
                                        @if ($row['unused'] > 0)<span class="block text-xs text-amber-700">{{ $brl($row['unused']) }} sem uso</span>@endif
                                    </td>
                                    <td class="px-5 py-2 text-right tabular-nums">{{ $brl($row['monthly']) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="px-5 py-6 text-center text-gray-500">Nenhuma licença com valor recorrente.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </section>

                <section class="card overflow-hidden rounded-lg">
                    <h3 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Contratos ativos (mensal)</h3>
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500">
                            <tr><th class="px-5 py-2 font-medium">Contrato</th><th class="px-3 py-2 font-medium">Tipo</th><th class="px-5 py-2 text-right font-medium">Por mês</th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($contracts as $row)
                                <tr>
                                    <td class="px-5 py-2"><a href="{{ route('contracts.edit', $row['contract']) }}" class="link">{{ $row['contract']->name }}</a>
                                        @if ($row['contract']->supplier)<span class="block text-xs text-gray-500">{{ $row['contract']->supplier }}</span>@endif</td>
                                    <td class="px-3 py-2 text-gray-600">{{ $row['contract']->kindLabel() }}</td>
                                    <td class="px-5 py-2 text-right tabular-nums">{{ $row['monthly'] ? $brl($row['monthly']) : '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="px-5 py-6 text-center text-gray-500">Nenhum contrato ativo.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </section>
            </div>
        </div>
    </div>
</x-app-layout>
