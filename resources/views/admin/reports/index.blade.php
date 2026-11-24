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
            <div class="grid grid-cols-2 gap-4 md:grid-cols-4 xl:grid-cols-7">
                @foreach ([
                    ['Abertos no período', $summary['opened'], 'text-blue-600'],
                    ['Resolvidos no período', $summary['resolved'], 'text-green-600'],
                    ['SLA cumprido', $summary['slaRate'] === null ? '—' : $num($summary['slaRate']).'%', $slaColor($summary['slaRate'])],
                    ['1ª resposta no prazo', $summary['firstResponseRate'] === null ? '—' : $num($summary['firstResponseRate']).'%', $slaColor($summary['firstResponseRate'])],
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
                @foreach (['Técnico' => $byTechnician, 'Categoria' => $byCategory, 'Setor' => $bySector] as $dimension => $rows)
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

            {{-- Satisfação --}}
            @php($sat = $satisfaction)
            <section class="card space-y-6 rounded-lg p-5">
                <div>
                    <h3 class="font-semibold text-gray-800">😊 Satisfação dos usuários</h3>
                    <p class="text-xs text-gray-500">Avaliações feitas de {{ $from->format('d/m/Y') }} a {{ $to->format('d/m/Y') }}. CSAT = % de notas 4 e 5.</p>
                </div>

                <div class="grid grid-cols-2 gap-4 md:grid-cols-4">
                    @foreach ([
                        ['CSAT', $sat['csat'] === null ? '—' : $num($sat['csat']).'%', $slaColor($sat['csat'])],
                        ['Nota média', $sat['avg'] === null ? '—' : $num($sat['avg']).' ★', 'text-amber-500'],
                        ['Avaliações', $sat['rated'], 'text-gray-800'],
                        ['Taxa de resposta', $sat['responseRate'] === null ? '—' : $num($sat['responseRate']).'%', 'text-gray-800'],
                    ] as [$label, $value, $color])
                        <div class="rounded-lg border border-gray-100 p-4">
                            <div class="text-sm text-gray-500">{{ $label }}</div>
                            <div class="mt-1 text-2xl font-semibold {{ $color }}">{{ $value }}</div>
                        </div>
                    @endforeach
                </div>
                <p class="-mt-3 text-xs text-gray-500">Taxa de resposta: dos {{ $sat['closed'] }} chamado(s) fechado(s) no período, quantos receberam nota.</p>

                <div class="grid gap-6 lg:grid-cols-3">
                    <div>
                        <h4 class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Distribuição das notas</h4>
                        @php($distMax = max(1, max($sat['distribution'])))
                        <ul class="space-y-1.5">
                            @foreach ($sat['distribution'] as $stars => $count)
                                <li class="grid grid-cols-[3rem_1fr_2rem] items-center gap-2 text-sm">
                                    <span class="text-amber-400">{{ $stars }} ★</span>
                                    <span class="h-2.5 rounded-full bg-gray-100"><span class="block h-2.5 rounded-full {{ $stars >= 4 ? 'bg-green-500' : ($stars === 3 ? 'bg-amber-400' : 'bg-red-500') }}" style="width: {{ $count / $distMax * 100 }}%"></span></span>
                                    <span class="text-right tabular-nums text-gray-700">{{ $count }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>

                    <div class="lg:col-span-2">
                        <h4 class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Por técnico</h4>
                        <table class="w-full text-sm">
                            <thead class="text-left text-xs uppercase text-gray-500">
                                <tr><th class="py-1 font-medium">Técnico</th><th class="py-1 text-right font-medium">Avaliações</th><th class="py-1 text-right font-medium">Média</th><th class="py-1 text-right font-medium">CSAT</th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @forelse ($sat['byTechnician'] as $name => $row)
                                    <tr>
                                        <td class="py-1.5 text-gray-900">{{ $name }}</td>
                                        <td class="py-1.5 text-right tabular-nums">{{ $row['ratings'] }}</td>
                                        <td class="py-1.5 text-right tabular-nums">{{ $num($row['avg']) }} <span class="text-amber-400">★</span></td>
                                        <td class="py-1.5 text-right tabular-nums font-medium {{ $slaColor($row['csat']) }}">{{ $num($row['csat']) }}%</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="py-4 text-center text-gray-500">Nenhuma avaliação no período.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <div>
                    <h4 class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Satisfação mês a mês (CSAT)</h4>
                    <x-charts.trend compact type="line" format="percent" :max="100" :target="['value' => 85, 'label' => 'Meta 85%']" :height="160"
                        caption="Percentual de notas 4 e 5 por mês" :labels="$satisfactionMonthly->pluck('label')->all()"
                        :series="[['name' => 'CSAT', 'color' => 'var(--chart-2)', 'values' => $satisfactionMonthly->pluck('csat')->all()]]" />
                </div>

                <div>
                    <h4 class="mb-2 text-xs font-semibold uppercase tracking-wide text-red-700">Para acompanhar: avaliações 1 e 2</h4>
                    @forelse ($sat['negatives'] as $t)
                        <a href="{{ route('tickets.show', $t) }}" class="block rounded-md border border-red-100 bg-red-50/50 px-4 py-2 text-sm hover:bg-red-50 [&:not(:last-child)]:mb-2">
                            <span class="text-red-500">{{ str_repeat('★', $t->rating) }}</span>
                            <span class="text-gray-400">{{ $t->number }}</span> {{ $t->title }}
                            <span class="text-xs text-gray-500">· {{ $t->requester->name }} → {{ $t->assignee?->name ?? 'sem responsável' }} · {{ $t->rated_at->format('d/m') }}</span>
                            @if ($t->rating_comment)<span class="mt-0.5 block italic text-gray-700">“{{ $t->rating_comment }}”</span>@endif
                        </a>
                    @empty
                        <p class="text-sm text-gray-500">Nenhuma avaliação ruim no período. 🎉</p>
                    @endforelse
                </div>
            </section>

            {{-- Equipamentos com mais chamados --}}
            <section class="card overflow-hidden rounded-lg">
                <div class="border-b border-gray-100 px-5 py-3">
                    <h3 class="font-semibold text-gray-800">💻 Equipamentos com mais chamados</h3>
                    <p class="text-xs text-gray-500">Chamados abertos no período com equipamento vinculado. Candidatos a conserto definitivo ou troca.</p>
                </div>
                @forelse ($topAssets as $row)
                    <div class="flex items-center justify-between gap-4 border-b border-gray-50 px-5 py-2.5 text-sm last:border-0">
                        <span class="min-w-0 truncate">
                            @can('inventario')
                                <a href="{{ route('assets.show', $row['asset']) }}" class="link">{{ $row['asset']->label() }}</a>
                            @else
                                {{ $row['asset']->label() }}
                            @endcan
                            <span class="text-xs text-gray-500">{{ $row['asset']->employee ? '· '.$row['asset']->employee->name : '' }}</span>
                        </span>
                        <span @class(['font-semibold tabular-nums', 'text-red-600' => $row['total'] >= 3, 'text-gray-900' => $row['total'] < 3])>{{ $row['total'] }}</span>
                    </div>
                @empty
                    <p class="px-5 py-6 text-center text-sm text-gray-500">Nenhum chamado com equipamento vinculado no período.</p>
                @endforelse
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
