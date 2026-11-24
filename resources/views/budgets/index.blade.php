@php
    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $pctTotal = $totals['amount'] > 0 ? round($totals['spent'] / $totals['amount'] * 100, 1) : null;
@endphp

<x-app-layout>
    <x-slot name="title">Orçamento por setor</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Orçamento por setor</h2>
                <p class="mt-1 text-sm text-gray-500">Quanto cada setor pode gastar em compras no ano. Conta o que foi aprovado (pelo valor final, ou o estimado enquanto Compras não informa).</p>
            </div>
            <form method="GET" class="flex items-end gap-2">
                <div>
                    <label for="ano" class="form-label">Ano</label>
                    <select id="ano" name="ano" class="form-control py-1.5" onchange="this.form.submit()">
                        @for ($y = now()->year + 1; $y >= max(2026, now()->year - 3); $y--)
                            <option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>
                        @endfor
                    </select>
                </div>
            </form>
        </div>
    </x-slot>

    <div class="py-8">
        <form method="POST" action="{{ route('budgets.save', ['ano' => $year]) }}" class="max-w-6xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                @foreach ([
                    ['Orçamento total', $brl($totals['amount']), 'soma dos setores'],
                    ['Aprovado', $brl($totals['spent']), $pctTotal === null ? 'sem orçamento definido' : number_format($pctTotal, 1, ',', '.').'% do total'],
                    ['Aguardando aprovação', $brl($totals['pending']), 'ainda não conta'],
                    ['Ano decorrido', number_format($elapsed * 100, 0).'%', 'referência para o ritmo de gasto'],
                ] as [$label, $value, $hint])
                    <div class="card rounded-lg p-5">
                        <div class="text-sm text-gray-500">{{ $label }}</div>
                        <div class="mt-1 whitespace-nowrap text-xl font-semibold tabular-nums text-gray-900">{{ $value }}</div>
                        <div class="text-xs text-gray-400">{{ $hint }}</div>
                    </div>
                @endforeach
            </div>

            <div class="card overflow-hidden rounded-lg">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Setor</th>
                                <th class="w-44 px-4 py-3">Orçamento {{ $year }} (R$)</th>
                                <th class="px-4 py-3 text-right">Aprovado</th>
                                <th class="px-4 py-3 text-right">Aguardando</th>
                                <th class="w-64 px-4 py-3">Uso</th>
                                <th class="px-4 py-3 text-right">Sobra</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($rows as $row)
                                @php
                                    $pct = $row['pct'];
                                    $ahead = $pct !== null && $elapsed > 0 && $pct / 100 > $elapsed + 0.1; // gastando mais rápido que o ano
                                    $bar = $pct === null ? 'bg-gray-300' : ($pct >= 100 ? 'bg-red-500' : ($pct >= 80 ? 'bg-amber-500' : 'bg-green-500'));
                                @endphp
                                <tr class="align-middle">
                                    <td class="px-4 py-3 font-medium text-gray-900">{{ $row['sector']->name }}</td>
                                    <td class="px-4 py-2">
                                        <input type="number" name="budgets[{{ $row['sector']->id }}]" min="0" step="0.01"
                                               value="{{ old('budgets.'.$row['sector']->id, $row['budget']?->amount) }}" placeholder="sem orçamento"
                                               class="form-control py-1 text-right tabular-nums" aria-label="Orçamento de {{ $row['sector']->name }}">
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-gray-800">{{ $brl($row['spent']) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-gray-500">{{ $row['pending'] > 0 ? $brl($row['pending']) : '—' }}</td>
                                    <td class="px-4 py-3">
                                        @if ($pct === null)
                                            <span class="text-xs text-gray-400">defina um valor para acompanhar</span>
                                        @else
                                            <div class="flex items-center gap-2">
                                                <div class="relative h-2 flex-1 overflow-hidden rounded-full bg-gray-200">
                                                    <div class="h-2 {{ $bar }}" style="width: {{ min(100, $pct) }}%"></div>
                                                    @if ($elapsed > 0 && $elapsed < 1)
                                                        <div class="absolute inset-y-0 w-px bg-gray-600" style="left: {{ $elapsed * 100 }}%" title="Parte do ano já passada"></div>
                                                    @endif
                                                </div>
                                                <span @class(['w-14 text-right text-xs font-medium tabular-nums', 'text-red-600' => $pct >= 100, 'text-amber-700' => $pct >= 80 && $pct < 100, 'text-gray-700' => $pct < 80])>{{ number_format($pct, 1, ',', '.') }}%</span>
                                            </div>
                                            @if ($ahead && $pct < 100)<div class="mt-0.5 text-xs text-amber-700">gastando mais rápido que o ano</div>@endif
                                        @endif
                                    </td>
                                    <td @class(['whitespace-nowrap px-4 py-3 text-right tabular-nums', 'font-medium text-red-600' => ($row['remaining'] ?? 0) < 0, 'text-gray-700' => ($row['remaining'] ?? 0) >= 0])>
                                        {{ $row['remaining'] === null ? '—' : $brl($row['remaining']) }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <x-input-error :messages="collect($errors->get('budgets.*'))->flatten()->all()" />

            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-xs text-gray-500">
                    A diretoria e o diretor do setor recebem um aviso quando o setor passa de 80% e de 100%. O traço na barra marca quanto do ano já passou.
                    Quem decide uma compra vê, na própria solicitação, quanto o setor já usou.
                </p>
                <button class="btn-primary">Salvar orçamento de {{ $year }}</button>
            </div>
        </form>
    </div>
</x-app-layout>
