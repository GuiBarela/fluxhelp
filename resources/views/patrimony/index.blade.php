@php
    use App\Models\CompanyAsset;
    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
@endphp

<x-app-layout>
    <x-slot name="title">Patrimônio</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Patrimônio</h2>
                <p class="mt-1 text-sm text-gray-500">Móveis, eletrodomésticos, ar-condicionado e outros bens. Equipamentos de TI ficam no Inventário da TI.</p>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('patrimony.export', array_merge(['format' => 'xlsx'], request()->query())) }}" class="btn-secondary">Baixar planilha</a>
                @if ($manages)<a href="{{ route('patrimony.create') }}" class="btn-primary">+ Novo bem</a>@endif
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                @foreach ([
                    ['Bens ativos', $totals['count'], null],
                    ['Valor de compra', $brl($totals['value']), 'dos bens com valor informado'],
                    ['Em manutenção', $totals['maintenance'], null],
                    ['Garantia vencendo', $totals['warranty'], 'nos próximos 60 dias'],
                ] as [$label, $value, $hint])
                    <div class="card rounded-lg p-5">
                        <div class="text-sm text-gray-500">{{ $label }}</div>
                        <div class="mt-1 whitespace-nowrap text-2xl font-semibold tabular-nums text-gray-900">{{ $value }}</div>
                        @if ($hint)<div class="text-xs text-gray-400">{{ $hint }}</div>@endif
                    </div>
                @endforeach
            </div>

            <form method="GET" class="card flex flex-wrap items-end gap-3 rounded-lg p-4">
                <div class="min-w-[12rem] grow">
                    <label for="q" class="form-label">Buscar</label>
                    <input id="q" name="q" type="search" value="{{ request('q') }}" placeholder="Etiqueta, nome, local ou nº de série" class="form-control">
                </div>
                <div>
                    <label for="categoria" class="form-label">Categoria</label>
                    <select id="categoria" name="categoria" class="form-control">
                        <option value="">Todas</option>
                        @foreach (CompanyAsset::CATEGORIES as $key => $label)
                            <option value="{{ $key }}" @selected(request('categoria') === $key)>{{ Str::before($label, ' (') }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="setor" class="form-label">Setor</label>
                    <select id="setor" name="setor" class="form-control">
                        <option value="">Todos</option>
                        @foreach ($sectors as $s)
                            <option value="{{ $s->id }}" @selected((string) request('setor') === (string) $s->id)>{{ $s->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="situacao" class="form-label">Situação</label>
                    <select id="situacao" name="situacao" class="form-control">
                        <option value="">Ativos</option>
                        @foreach (CompanyAsset::STATUSES as $key => [$label])
                            <option value="{{ $key }}" @selected(request('situacao') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="btn-primary">Filtrar</button>
            </form>

            <div class="card overflow-hidden rounded-lg">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Bem</th>
                                <th class="px-4 py-3">Onde está</th>
                                <th class="px-4 py-3">Situação</th>
                                <th class="px-4 py-3 text-right">Valor</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($assets as $a)
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-3">
                                        <a href="{{ route('patrimony.show', $a) }}" class="font-medium text-gray-900 hover:text-indigo-700"><span class="text-gray-400">{{ $a->tag }}</span> {{ $a->name }}</a>
                                        <div class="text-xs text-gray-500">{{ Str::before($a->categoryLabel(), ' (') }}{{ $a->brand ? " · {$a->brand}" : '' }}</div>
                                    </td>
                                    <td class="px-4 py-3 text-gray-700">
                                        {{ $a->location ?? '—' }}
                                        <div class="text-xs text-gray-500">{{ collect([$a->sector?->name, $a->employee?->name])->filter()->join(' · ') }}</div>
                                    </td>
                                    <td class="px-4 py-3"><span class="badge {{ $a->badgeClasses() }}">{{ $a->statusLabel() }}</span></td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-gray-700">{{ $a->purchase_value !== null ? $brl($a->purchase_value) : '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="px-4 py-12 text-center text-gray-500">Nenhum bem {{ request()->hasAny(['q', 'categoria', 'setor', 'situacao']) ? 'com esses filtros' : 'cadastrado ainda' }}.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            {{ $assets->links() }}
        </div>
    </div>
</x-app-layout>
