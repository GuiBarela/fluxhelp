@php
    $num = fn (?float $v, int $dec = 1) => $v === null ? '—' : number_format($v, $dec, ',', '.');
    $hours = fn (?float $h) => $h === null ? '—' : ($h >= 48 ? $num($h / 24).' dias' : $num($h).' h');
    $slaColor = fn (?float $rate) => match (true) {
        $rate === null => 'text-gray-400',
        $rate >= 90 => 'text-green-600',
        $rate >= 70 => 'text-amber-600',
        default => 'text-red-600',
    };
    $months = $monthly->pluck('label')->all();
    $categoryMax = max(1, $categoryRanking->max() ?? 0);
@endphp

<x-app-layout>
    <x-slot name="title">Relatório de atendimento</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Relatório de atendimento</h2>

            <form method="GET" class="flex flex-wrap items-end gap-2">
                <div>
                    <label for="de" class="form-label">De</label>
                    <input id="de" name="de" type="date" max="9999-12-31" value="{{ $from->toDateString() }}" class="form-control py-1">
                </div>
                <div>
                    <label for="ate" class="form-label">Até</label>
                    <input id="ate" name="ate" type="date" max="9999-12-31" value="{{ $to->toDateString() }}" class="form-control py-1">
                </div>
                <button class="btn-secondary">Filtrar</button>
            </form>
        </div>
        <x-input-error :messages="$errors->all()" class="mt-2" />
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto space-y-8 px-4 sm:px-6 lg:px-8">

            <p class="text-sm text-gray-500">
                Chamados resolvidos de {{ $from->format('d/m/Y') }} a {{ $to->format('d/m/Y') }}.
                SLA cumprido = resolvido até o prazo da prioridade.
            </p>

            {{-- Indicadores --}}
            <div class="grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-6">
                @foreach ([
                    ['Abertos no período', $summary['opened'], 'text-blue-600'],
                    ['Resolvidos no período', $summary['resolved'], 'text-green-600'],
                    ['SLA cumprido', $summary['slaRate'] === null ? '—' : $num($summary['slaRate']).'%', $slaColor($summary['slaRate'])],
                    ['Tempo médio de solução', $hours($summary['avgHours']), 'text-gray-800'],
                    ['Avaliação média', $summary['avgRating'] === null ? '—' : $num($summary['avgRating']).' ★', 'text-amber-500'],
                    ['Atrasados agora', $summary['overdueNow'], 'text-red-600'],
                ] as [$label, $value, $color])
                    <div class="card rounded-lg p-5">
                        <div class="text-sm text-gray-500">{{ $label }}</div>
                        <div class="mt-1 text-2xl font-semibold {{ $color }}">{{ $value }}</div>
                    </div>
                @endforeach
            </div>

            {{-- Por técnico e por categoria --}}
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                @foreach (['Técnico' => $byTechnician, 'Categoria' => $byCategory] as $dimension => $rows)
                    <section class="card overflow-hidden rounded-lg">
                        <h3 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Por {{ Str::lower($dimension) }}</h3>
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500">
                                    <tr>
                                        <th class="px-5 py-2 font-medium">{{ $dimension }}</th>
                                        <th class="px-3 py-2 text-right font-medium">Resolvidos</th>
                                        <th class="px-3 py-2 text-right font-medium">SLA</th>
                                        <th class="px-3 py-2 text-right font-medium">Tempo médio</th>
                                        <th class="px-5 py-2 text-right font-medium">Avaliação</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    @forelse ($rows as $name => $row)
                                        <tr>
                                            <td class="px-5 py-2 text-gray-900">{{ $name }}</td>
                                            <td class="px-3 py-2 text-right tabular-nums">{{ $row['resolved'] }}</td>
                                            <td class="px-3 py-2 text-right tabular-nums font-medium {{ $slaColor($row['slaRate']) }}">{{ $row['slaRate'] === null ? '—' : $num($row['slaRate']).'%' }}</td>
                                            <td class="px-3 py-2 text-right tabular-nums">{{ $hours($row['avgHours']) }}</td>
                                            <td class="px-5 py-2 text-right tabular-nums">
                                                @if ($row['avgRating'] !== null)
                                                    {{ $num($row['avgRating']) }} <span class="text-amber-400">★</span>
                                                    <span class="text-xs text-gray-400">({{ $row['ratings'] }})</span>
                                                @else
                                                    —
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="px-5 py-6 text-center text-gray-500">Nenhum chamado resolvido no período.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </section>
                @endforeach
            </div>

            {{-- Gráficos dos últimos 12 meses --}}
            <section class="card rounded-lg p-5">
                <h3 class="mb-4 font-semibold text-gray-800">Chamados abertos e resolvidos — últimos 12 meses</h3>
                <x-charts.trend caption="Chamados abertos e resolvidos por mês nos últimos 12 meses" :labels="$months" :series="[
                    ['name' => 'Abertos', 'color' => 'var(--chart-1)', 'values' => $monthly->pluck('opened')->all()],
                    ['name' => 'Resolvidos', 'color' => 'var(--chart-2)', 'values' => $monthly->pluck('resolved')->all()],
                ]" />
            </section>

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <section class="card rounded-lg p-5">
                    <h3 class="font-semibold text-gray-800">Resolvidos dentro do prazo</h3>
                    <p class="mb-4 text-xs text-gray-500">% dos chamados resolvidos em cada mês que cumpriram o SLA.</p>
                    <x-charts.trend compact type="line" format="percent" :max="100" :target="['value' => 90, 'label' => 'Meta 90%']" :height="180"
                        caption="Percentual de chamados resolvidos dentro do prazo por mês" :labels="$months"
                        :series="[['name' => 'No prazo', 'color' => 'var(--chart-1)', 'values' => $monthly->pluck('slaRate')->all()]]" />
                </section>

                <section class="card rounded-lg p-5">
                    <h3 class="font-semibold text-gray-800">Tempo médio de solução</h3>
                    <p class="mb-4 text-xs text-gray-500">Da abertura até resolver, nos chamados resolvidos em cada mês.</p>
                    <x-charts.trend compact format="hours" :height="180" caption="Tempo médio de solução por mês" :labels="$months"
                        :series="[['name' => 'Tempo médio', 'color' => 'var(--chart-1)', 'values' => $monthly->pluck('avgHours')->all()]]" />
                </section>
            </div>

            {{-- Ranking de categorias no período --}}
            <section class="card rounded-lg p-5">
                <h3 class="font-semibold text-gray-800">Categorias com mais chamados</h3>
                <p class="mb-4 text-xs text-gray-500">Chamados abertos de {{ $from->format('d/m/Y') }} a {{ $to->format('d/m/Y') }}.</p>
                @if ($categoryRanking->isEmpty())
                    <p class="text-sm text-gray-500">Nenhum chamado aberto no período.</p>
                @else
                    <ul class="space-y-2.5">
                        @foreach ($categoryRanking as $name => $total)
                            <li class="grid grid-cols-[minmax(6rem,12rem)_1fr] items-center gap-3 text-sm" title="{{ $name }}: {{ $total }} chamado(s)">
                                <span class="truncate text-gray-700">{{ $name }}</span>
                                <span class="flex items-center gap-2">
                                    <span class="h-3 rounded-e" style="width: {{ max(1, $total / $categoryMax * 85) }}%; background: var(--chart-1)"></span>
                                    <span class="font-medium tabular-nums text-gray-900">{{ $total }}</span>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- Horas apontadas --}}
            <section class="card rounded-lg p-5">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h3 class="font-semibold text-gray-800">⏱ Horas apontadas no período</h3>
                    <span class="text-2xl font-semibold text-indigo-600">{{ \App\Models\TicketTimeEntry::format($timeLogged['total']) }}</span>
                </div>
                @if ($timeLogged['total'] > 0)
                    <div class="mt-4 grid gap-6 md:grid-cols-2">
                        @foreach (['Por técnico' => $timeLogged['byTechnician'], 'Por categoria' => $timeLogged['byCategory']] as $label => $rows)
                            <div>
                                <h4 class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $label }}</h4>
                                <ul class="space-y-2">
                                    @foreach ($rows as $name => $minutes)
                                        <li>
                                            <div class="flex justify-between text-sm"><span class="text-gray-800">{{ $name }}</span><span class="font-medium text-gray-900">{{ \App\Models\TicketTimeEntry::format($minutes) }}</span></div>
                                            <div class="mt-1 h-1.5 rounded-full bg-gray-100"><div class="h-1.5 rounded-full bg-indigo-500" style="width: {{ round($minutes / $timeLogged['total'] * 100) }}%"></div></div>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="mt-2 text-sm text-gray-500">Nenhum tempo apontado neste período. A equipe aponta horas na página de cada chamado.</p>
                @endif
            </section>

            {{-- Comentários das avaliações --}}
            <section class="card overflow-hidden rounded-lg">
                <h3 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Últimos comentários das avaliações</h3>
                @forelse ($comments as $t)
                    <a href="{{ route('tickets.show', $t) }}" class="block border-b border-gray-50 px-5 py-3 last:border-0 hover:bg-gray-50">
                        <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                            <span><span class="text-gray-400">{{ $t->number }}</span> {{ $t->requester->name }} → {{ $t->assignee?->name ?? 'sem responsável' }}</span>
                            <span class="text-amber-400" aria-label="{{ $t->rating }} de 5">{{ str_repeat('★', $t->rating) }}<span class="text-gray-300">{{ str_repeat('★', 5 - $t->rating) }}</span></span>
                        </div>
                        <p class="mt-1 text-sm italic text-gray-700">“{{ $t->rating_comment }}”</p>
                    </a>
                @empty
                    <p class="px-5 py-6 text-center text-sm text-gray-500">Nenhum comentário no período.</p>
                @endforelse
            </section>
        </div>
    </div>
</x-app-layout>
