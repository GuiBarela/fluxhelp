@php
    $brl = fn (?float $v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $num = fn (?float $v, int $dec = 0) => $v === null ? '—' : number_format($v, $dec, ',', '.');
    $cur = $service['current'];
    $prev = $service['previous'];

    // Variação em relação ao mês anterior: [texto, cor]. $goodUp = subir é bom?  $points = diferença em pontos (%)
    $delta = function (?float $now, ?float $before, bool $goodUp = true, bool $points = false) {
        if ($now === null || $before === null) {
            return null;
        }
        $diff = $points ? round($now - $before, 1) : ($before == 0 ? null : round(($now - $before) / $before * 100));
        if ($diff === null || $diff == 0) {
            return $diff === null ? null : ['= mês anterior', 'text-gray-400'];
        }
        $good = $goodUp ? $diff > 0 : $diff < 0;

        return [($diff > 0 ? '▲ ' : '▼ ').number_format(abs($diff), $points ? 1 : 0, ',', '.').($points ? ' p.p.' : '%').' vs mês anterior', $good ? 'text-green-700' : 'text-red-600'];
    };

    $monthLabel = ucfirst($month->translatedFormat('F \d\e Y'));
    $sectorMax = max(1, (int) ($people['bySector']->max() ?? 0));
    $ticketSectorMax = max(1, (int) ($service['bySector']->max() ?? 0));
@endphp

<x-app-layout>
    <x-slot name="title">Painel da diretoria</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Painel da diretoria</h2>
                <p class="mt-1 text-sm text-gray-500">{{ $monthLabel }}{{ $isCurrent ? ' (mês em andamento)' : '' }} · atendimento, pessoas, custos, compras e metas</p>
            </div>
            <form method="GET" class="no-print flex items-end gap-2">
                <div>
                    <label for="mes" class="form-label">Mês</label>
                    <input id="mes" name="mes" type="month" value="{{ $month->format('Y-m') }}" max="{{ now()->format('Y-m') }}" class="form-control py-1.5" onchange="this.form.submit()">
                </div>
                <a href="{{ route('executive.pdf', ['mes' => $month->format('Y-m')]) }}" class="btn-secondary">Baixar PDF</a>
            </form>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto space-y-8 px-4 sm:px-6 lg:px-8">

            {{-- Alertas: o que precisa de decisão agora --}}
            @php
                $alerts = array_filter([
                    $deadlines['overdue']->isNotEmpty() ? ['⚠', $deadlines['overdue']->count().' vencimento(s) da empresa vencido(s)', route('deadlines.index')] : null,
                    $infra['down']->isNotEmpty() ? ['🔴', $infra['down']->count().' serviço(s) fora do ar agora', Gate::allows('infraestrutura') ? route('monitors.index') : null] : null,
                    $service['overdue'] > 0 ? ['⏰', $service['overdue'].' chamado(s) de TI atrasado(s)', null] : null,
                    ($stuck = $purchases['stages']['diretoria']['stalled']) ? ['🛒', $stuck.' compra(s) parada(s) na aprovação', route('purchases.index', ['etapa' => 'diretoria'])] : null,
                    ($over = $purchases['budgets']->filter(fn ($b) => $b['pct'] >= 100)->count()) ? ['💸', $over.' setor(es) estouraram o orçamento de compras', route('budgets.index')] : null,
                    $management['tasksOverdue']->isNotEmpty() ? ['📋', $management['tasksOverdue']->count().' tarefa(s) de reunião atrasada(s)', route('meetings.index', ['aba' => 'tarefas', 'situacao' => 'atrasadas'])] : null,
                    $management['absenceConflicts']->isNotEmpty() ? ['🏖', 'Setor desfalcado nos próximos 30 dias: '.$management['absenceConflicts']->pluck('sector')->unique()->join(', '), route('absences.index')] : null,
                ]);
            @endphp
            @if ($alerts)
                <div class="flex flex-wrap gap-2">
                    @foreach ($alerts as [$icon, $text, $url])
                        @if ($url)
                            <a href="{{ $url }}" class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm font-medium text-red-800 hover:bg-red-100">{{ $icon }} {{ $text }} →</a>
                        @else
                            <span class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm font-medium text-red-800">{{ $icon }} {{ $text }}</span>
                        @endif
                    @endforeach
                </div>
            @endif

            {{-- ===== Atendimento de TI ===== --}}
            <section class="space-y-4">
                <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-500">Atendimento de TI</h3>
                <div class="grid grid-cols-2 gap-4 lg:grid-cols-5">
                    @foreach ([
                        ['Chamados abertos', $num($cur['opened']), $delta($cur['opened'], $prev['opened'], false)],
                        ['Resolvidos', $num($cur['resolved']), $delta($cur['resolved'], $prev['resolved'])],
                        ['Resolvidos no prazo', $cur['slaRate'] === null ? '—' : $num($cur['slaRate'], 1).'%', $delta($cur['slaRate'], $prev['slaRate'], true, true)],
                        ['Satisfação (notas 4 e 5)', $cur['csat'] === null ? '—' : $num($cur['csat'], 1).'%', $delta($cur['csat'], $prev['csat'], true, true)],
                        ['Em aberto agora', $num($service['backlog']), $service['overdue'] ? [$service['overdue'].' atrasado(s)', 'text-red-600'] : ['nenhum atrasado', 'text-green-700']],
                    ] as [$label, $value, $hint])
                        <div class="card rounded-lg p-5">
                            <div class="text-sm text-gray-500">{{ $label }}</div>
                            <div class="mt-1 text-2xl font-semibold tabular-nums text-gray-900">{{ $value }}</div>
                            @if ($hint)<div class="text-xs {{ $hint[1] }}">{{ $hint[0] }}</div>@endif
                        </div>
                    @endforeach
                </div>

                <div class="grid gap-6 lg:grid-cols-3">
                    <div class="card rounded-lg p-5 lg:col-span-2">
                        <x-charts.trend :height="170" caption="Chamados abertos e resolvidos nos últimos 6 meses" :labels="$trend->pluck('label')->all()" :series="[
                            ['name' => 'Abertos', 'color' => 'var(--chart-1)', 'values' => $trend->pluck('opened')->all()],
                            ['name' => 'Resolvidos', 'color' => 'var(--chart-2)', 'values' => $trend->pluck('resolved')->all()],
                        ]" />
                    </div>
                    <div class="card rounded-lg p-5">
                        <h4 class="mb-3 font-semibold text-gray-800">Setores que mais abriram chamados</h4>
                        @forelse ($service['bySector'] as $name => $total)
                            <div class="grid grid-cols-[minmax(5rem,9rem)_1fr] items-center gap-3 py-1 text-sm">
                                <span class="truncate text-gray-700">{{ $name }}</span>
                                <span class="flex items-center gap-2">
                                    <span class="h-3 rounded-e" style="width: {{ max(2, $total / $ticketSectorMax * 80) }}%; background: var(--chart-1)"></span>
                                    <span class="font-medium tabular-nums text-gray-900">{{ $total }}</span>
                                </span>
                            </div>
                        @empty
                            <p class="text-sm text-gray-500">Nenhum chamado no mês.</p>
                        @endforelse
                    </div>
                </div>
            </section>

            {{-- ===== Pessoas ===== --}}
            <section class="space-y-4">
                <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-500">Pessoas</h3>
                <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                    @foreach ([
                        ['Funcionários ativos', $num($people['headcount']), 'no diretório'],
                        ['Admissões no mês', $num($people['admissions']), 'pela data de início'],
                        ['Desligamentos no mês', $num($people['offboardings']), 'pelo último dia'],
                        ['Rotatividade', $people['turnover'] === null ? '—' : $num($people['turnover'], 1).'%', 'desligamentos ÷ ativos'],
                    ] as [$label, $value, $hint])
                        <div class="card rounded-lg p-5">
                            <div class="text-sm text-gray-500">{{ $label }}</div>
                            <div class="mt-1 text-2xl font-semibold tabular-nums text-gray-900">{{ $value }}</div>
                            <div class="text-xs text-gray-400">{{ $hint }}</div>
                        </div>
                    @endforeach
                </div>

                <div class="grid gap-6 lg:grid-cols-2">
                    <div class="card rounded-lg p-5">
                        <h4 class="mb-3 font-semibold text-gray-800">Pessoas por setor</h4>
                        @forelse ($people['bySector'] as $name => $total)
                            <div class="grid grid-cols-[minmax(5rem,10rem)_1fr] items-center gap-3 py-1 text-sm">
                                <span class="truncate text-gray-700">{{ $name }}</span>
                                <span class="flex items-center gap-2">
                                    <span class="h-3 rounded-e" style="width: {{ max(2, $total / $sectorMax * 80) }}%; background: var(--chart-1)"></span>
                                    <span class="font-medium tabular-nums text-gray-900">{{ $total }}</span>
                                </span>
                            </div>
                        @empty
                            <p class="text-sm text-gray-500">Nenhum funcionário ativo no diretório.</p>
                        @endforelse
                    </div>
                    <div class="card overflow-hidden rounded-lg">
                        <h4 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Entradas e saídas nos próximos 30 dias</h4>
                        @forelse ($people['upcoming'] as $p)
                            <div class="flex items-center justify-between gap-3 border-b border-gray-50 px-5 py-2 text-sm last:border-0">
                                <span>
                                    <span @class(['badge me-1', 'bg-green-100 text-green-800' => $p->isAdmission(), 'bg-gray-200 text-gray-700' => ! $p->isAdmission()])>{{ $p->typeLabel() }}</span>
                                    {{ $p->person_name }}{{ $p->sector ? " · {$p->sector->name}" : '' }}
                                </span>
                                <span class="tabular-nums text-gray-600">{{ $p->effective_date->format('d/m') }}</span>
                            </div>
                        @empty
                            <p class="px-5 py-6 text-center text-sm text-gray-500">Nenhuma admissão ou desligamento registrado.</p>
                        @endforelse
                    </div>
                </div>
            </section>

            {{-- ===== Custos e vencimentos ===== --}}
            <section class="space-y-4">
                <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-500">Custos recorrentes e vencimentos</h3>
                <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                    @foreach ([
                        ['Custo recorrente total', $brl($costs['monthly']), 'por mês'],
                        ['TI', $brl($costs['itMonthly']), 'licenças e contratos, por mês'],
                        ['Demais (vencimentos)', $brl($costs['companyMonthly']), 'aluguel, seguros…, por mês'],
                        ["Compras de TI em {$costs['purchases']['year']}", $brl($costs['purchases']['total']), $costs['purchases']['count'].' item(ns)'],
                    ] as [$label, $value, $hint])
                        <div class="card rounded-lg p-5">
                            <div class="text-sm text-gray-500">{{ $label }}</div>
                            <div class="mt-1 whitespace-nowrap text-xl font-semibold tabular-nums text-gray-900">{{ $value }}</div>
                            <div class="text-xs text-gray-400">{{ $hint }}</div>
                        </div>
                    @endforeach
                </div>

                <div class="grid gap-6 lg:grid-cols-2">
                    <div class="card rounded-lg p-5">
                        <h4 class="mb-3 font-semibold text-gray-800">Para onde vai o recorrente (mensal)</h4>
                        @forelse ($costs['byKind'] as $name => $value)
                            <div class="flex justify-between border-b border-gray-50 py-1.5 text-sm last:border-0">
                                <span class="text-gray-700">{{ $name }}</span>
                                <span class="font-medium tabular-nums text-gray-900">{{ $brl($value) }}</span>
                            </div>
                        @empty
                            <p class="text-sm text-gray-500">Cadastre os valores em Vencimentos da empresa e no inventário de TI.</p>
                        @endforelse
                    </div>

                    <div class="card overflow-hidden rounded-lg">
                        <h4 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Vence nos próximos 60 dias</h4>
                        @foreach ($deadlines['overdue'] as $d)
                            <a href="{{ route('deadlines.edit', $d) }}" class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-50 bg-red-50/60 px-5 py-2 text-sm hover:bg-red-50">
                                <span><b class="text-red-700">{{ $d->situationLabel() }}</b> · {{ $d->name }}</span>
                                <span class="text-xs text-gray-600">{{ $d->responsible?->name }}</span>
                            </a>
                        @endforeach
                        @forelse ($deadlines['upcoming'] as $item)
                            <a href="{{ $item['url'] }}" class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-50 px-5 py-2 text-sm last:border-0 hover:bg-gray-50">
                                <span>
                                    <span @class(['font-medium tabular-nums', 'text-red-600' => $item['date']->lte(today()->addDays(15)), 'text-gray-900' => $item['date']->gt(today()->addDays(15))])>{{ $item['date']->format('d/m/Y') }}</span>
                                    · {{ $item['what'] }}: <b>{{ $item['name'] }}</b>
                                </span>
                                <span class="text-xs text-gray-600">{{ $item['who'] }}</span>
                            </a>
                        @empty
                            @if ($deadlines['overdue']->isEmpty())
                                <p class="px-5 py-6 text-center text-sm text-gray-500">Nada vencendo nos próximos 60 dias.</p>
                            @endif
                        @endforelse
                    </div>
                </div>
            </section>

            {{-- ===== Compras ===== --}}
            <section class="space-y-4">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-500">Compras</h3>
                    <a href="{{ route('purchases.index') }}" class="link text-sm">Abrir solicitações</a>
                </div>
                <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                    @foreach ([
                        ['Aprovado no mês', $brl($purchases['approvedAmount']), $purchases['approvedCount'].' solicitação(ões)'],
                        ['Entregue no mês', $brl($purchases['deliveredAmount']), $purchases['deliveredCount'].' solicitação(ões)'],
                        ['Tempo para aprovar', $purchases['avgApprovalDays'] === null ? '—' : $num($purchases['avgApprovalDays'], 1).' dia(s)', 'média, do pedido à decisão'],
                        ['Tempo para entregar', $purchases['avgDeliveryDays'] === null ? '—' : $num($purchases['avgDeliveryDays'], 1).' dia(s)', 'média, da aprovação à entrega'],
                    ] as [$label, $value, $hint])
                        <div class="card rounded-lg p-5">
                            <div class="text-sm text-gray-500">{{ $label }}</div>
                            <div class="mt-1 whitespace-nowrap text-xl font-semibold tabular-nums text-gray-900">{{ $value }}</div>
                            <div class="text-xs text-gray-400">{{ $hint }}</div>
                        </div>
                    @endforeach
                </div>

                <div class="grid gap-6 lg:grid-cols-3">
                    <div class="card rounded-lg p-5">
                        <h4 class="mb-3 font-semibold text-gray-800">Em aberto agora, por etapa</h4>
                        @foreach ($purchases['stages'] as $key => $s)
                            <a href="{{ route('purchases.index', ['etapa' => $key]) }}" class="flex justify-between border-b border-gray-50 py-1.5 text-sm last:border-0 hover:text-indigo-700">
                                <span class="text-gray-700">{{ $s['label'] }}</span>
                                <span class="tabular-nums">
                                    <b class="text-gray-900">{{ $s['count'] }}</b>
                                    @if ($s['stalled'])<span class="ms-1 text-xs text-red-600">{{ $s['stalled'] }} parada(s)</span>@endif
                                </span>
                            </a>
                        @endforeach
                        <p class="mt-2 text-xs text-gray-500">Aguardando aprovação: {{ $brl($purchases['pendingApproval']) }}</p>
                    </div>
                    <div class="card rounded-lg p-5">
                        <h4 class="mb-3 font-semibold text-gray-800">Aprovado no mês por setor</h4>
                        @forelse ($purchases['bySector'] as $name => $value)
                            <div class="flex justify-between border-b border-gray-50 py-1.5 text-sm last:border-0">
                                <span class="text-gray-700">{{ $name }}</span>
                                <span class="font-medium tabular-nums text-gray-900">{{ $brl($value) }}</span>
                            </div>
                        @empty
                            <p class="text-sm text-gray-500">Nenhuma compra aprovada no mês.</p>
                        @endforelse
                    </div>
                    <div class="card rounded-lg p-5">
                        <div class="mb-3 flex items-center justify-between">
                            <h4 class="font-semibold text-gray-800">Orçamento {{ $purchases['budgetYear'] }}</h4>
                            <a href="{{ route('budgets.index', ['ano' => $purchases['budgetYear']]) }}" class="link text-xs">definir</a>
                        </div>
                        @forelse ($purchases['budgets'] as $b)
                            <div class="py-1.5 text-sm">
                                <div class="flex justify-between">
                                    <span class="text-gray-700">{{ $b['sector'] }}</span>
                                    <span @class(['tabular-nums text-xs', 'font-semibold text-red-600' => $b['pct'] >= 100, 'text-amber-700' => $b['pct'] >= 80 && $b['pct'] < 100, 'text-gray-600' => $b['pct'] < 80])>{{ $num($b['pct'], 0) }}% · {{ $brl($b['spent']) }}</span>
                                </div>
                                <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-gray-200"><div @class(['h-1.5', 'bg-red-500' => $b['pct'] >= 100, 'bg-amber-500' => $b['pct'] >= 80 && $b['pct'] < 100, 'bg-green-500' => $b['pct'] < 80]) style="width: {{ min(100, $b['pct']) }}%"></div></div>
                            </div>
                        @empty
                            <p class="text-sm text-gray-500">Nenhum orçamento definido para {{ $purchases['budgetYear'] }}.</p>
                        @endforelse
                    </div>
                </div>
            </section>

            {{-- ===== Gestão: metas, tarefas, comunicados, ausências ===== --}}
            <section class="space-y-4">
                <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-500">Metas e gestão</h3>
                <div class="grid gap-6 lg:grid-cols-2">
                    <div class="card overflow-hidden rounded-lg">
                        <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3">
                            <h4 class="font-semibold text-gray-800">Metas de {{ Str::lower($monthLabel) }}</h4>
                            <a href="{{ route('goals.index', ['mes' => $month->format('Y-m')]) }}" class="link text-xs">abrir</a>
                        </div>
                        @if ($management['goals']->isEmpty())
                            <p class="px-5 py-6 text-center text-sm text-gray-500">Nenhuma meta cadastrada. <a href="{{ route('goals.create') }}" class="link">Criar a primeira</a></p>
                        @else
                            <p class="px-5 pt-3 text-sm text-gray-600">
                                <b class="text-green-700">{{ $management['goalCounts']['atingida'] ?? 0 }}</b> atingida(s) ·
                                <b class="text-amber-700">{{ $management['goalCounts']['perto'] ?? 0 }}</b> perto ·
                                <b class="text-red-600">{{ $management['goalCounts']['abaixo'] ?? 0 }}</b> abaixo ·
                                <b class="text-gray-500">{{ ($management['goalCounts']['sem_valor'] ?? 0) + ($management['goalCounts']['sem_meta'] ?? 0) }}</b> sem lançamento
                            </p>
                            <ul class="divide-y divide-gray-50 px-5 py-2">
                                @foreach ($management['goals']->sortBy(fn ($r) => ['abaixo' => 0, 'perto' => 1, 'sem_valor' => 2, 'sem_meta' => 3, 'atingida' => 4][$r['situation']])->take(8) as $r)
                                    <li class="flex items-center justify-between gap-2 py-1.5 text-sm">
                                        <span class="min-w-0 truncate text-gray-800">{{ $r['goal']->name }} <span class="text-xs text-gray-400">{{ $r['goal']->sector?->name }}</span></span>
                                        <span class="flex shrink-0 items-center gap-2">
                                            <span class="text-xs tabular-nums text-gray-600">{{ $r['goal']->format($r['actual']) }} / {{ $r['goal']->format($r['target']) }}</span>
                                            <span class="badge {{ \App\Models\Goal::SITUATIONS[$r['situation']][1] }}">{{ \App\Models\Goal::SITUATIONS[$r['situation']][0] }}</span>
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>

                    <div class="card overflow-hidden rounded-lg">
                        <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3">
                            <h4 class="font-semibold text-gray-800">Tarefas das reuniões</h4>
                            <a href="{{ route('meetings.index', ['aba' => 'tarefas']) }}" class="link text-xs">abrir</a>
                        </div>
                        <p class="px-5 pt-3 text-sm text-gray-600">
                            <b class="text-gray-900">{{ $management['tasksOpen'] }}</b> em aberto ·
                            <b @class(['text-red-600' => $management['tasksOverdue']->isNotEmpty(), 'text-gray-900' => $management['tasksOverdue']->isEmpty()])>{{ $management['tasksOverdue']->count() }}</b> atrasada(s) ·
                            <b class="text-green-700">{{ $management['tasksDoneInMonth'] }}</b> concluída(s) no mês
                        </p>
                        <ul class="divide-y divide-gray-50 px-5 py-2">
                            @forelse ($management['tasksOverdue']->take(6) as $t)
                                <li class="flex justify-between gap-2 py-1.5 text-sm">
                                    <span class="min-w-0 truncate text-gray-800">{{ $t->title }}</span>
                                    <span class="shrink-0 text-xs text-red-600">{{ $t->responsible?->name ?? '—' }} · {{ $t->dueLabel() }}</span>
                                </li>
                            @empty
                                <li class="py-3 text-sm text-green-700">Nenhuma tarefa atrasada.</li>
                            @endforelse
                        </ul>
                    </div>

                    <div class="card overflow-hidden rounded-lg">
                        <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3">
                            <h4 class="font-semibold text-gray-800">Comunicados recentes</h4>
                            <a href="{{ route('announcements.index') }}" class="link text-xs">abrir</a>
                        </div>
                        @forelse ($management['announcements'] as ['item' => $a, 'audience' => $aud])
                            @php
                                $read = $aud ? min(100, round($a->readers_count / $aud * 100)) : 0;
                            @endphp
                            <a href="{{ route('announcements.show', $a) }}" class="block border-b border-gray-50 px-5 py-2 text-sm last:border-0 hover:bg-gray-50">
                                <div class="flex justify-between gap-2">
                                    <span class="truncate text-gray-800">{{ $a->title }}</span>
                                    <span class="shrink-0 text-xs tabular-nums {{ $read >= 100 ? 'text-green-700' : 'text-gray-600' }}">{{ min($a->readers_count, $aud) }}/{{ $aud }} leram</span>
                                </div>
                                <div class="mt-1 h-1 overflow-hidden rounded-full bg-gray-200"><div class="h-1 bg-green-500" style="width: {{ $read }}%"></div></div>
                            </a>
                        @empty
                            <p class="px-5 py-6 text-center text-sm text-gray-500">Nenhum comunicado com confirmação de leitura.</p>
                        @endforelse
                    </div>

                    <div class="card overflow-hidden rounded-lg">
                        <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3">
                            <h4 class="font-semibold text-gray-800">Férias e ausências</h4>
                            <a href="{{ route('absences.index') }}" class="link text-xs">abrir</a>
                        </div>
                        <div class="space-y-2 px-5 py-3 text-sm">
                            <p><b class="text-gray-900">{{ $management['absentToday']->count() }}</b> fora hoje{{ $management['absentToday']->isNotEmpty() ? ': '.$management['absentToday']->map(fn ($a) => $a->employee->name)->join(', ') : '' }}</p>
                            <p class="text-gray-600"><b class="text-gray-900">{{ $management['absentWeek'] }}</b> saída(s) nos próximos 7 dias</p>
                            @forelse ($management['absenceConflicts'] as $c)
                                <p class="text-red-700">⚠ {{ $c['sector'] }}: {{ $c['out'] }} de {{ $c['size'] }} fora de {{ $c['from']->format('d/m') }} a {{ $c['to']->format('d/m') }}</p>
                            @empty
                                <p class="text-green-700">Nenhum setor desfalcado nos próximos 30 dias.</p>
                            @endforelse
                        </div>
                    </div>
                </div>
            </section>

            {{-- ===== Infraestrutura ===== --}}
            <section class="space-y-4">
                <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-500">Infraestrutura</h3>
                <div class="grid grid-cols-2 gap-4 lg:grid-cols-3">
                    <div class="card rounded-lg p-5">
                        <div class="text-sm text-gray-500">Serviços monitorados</div>
                        <div class="mt-1 text-2xl font-semibold tabular-nums text-gray-900">{{ $infra['monitors'] }}</div>
                        <div @class(['text-xs', 'text-red-600' => $infra['down']->isNotEmpty(), 'text-green-700' => $infra['down']->isEmpty()])>
                            {{ $infra['down']->isEmpty() ? 'todos no ar' : $infra['down']->count().' fora do ar: '.$infra['down']->pluck('name')->join(', ') }}
                        </div>
                    </div>
                    <div class="card rounded-lg p-5">
                        <div class="text-sm text-gray-500">Problemas em investigação</div>
                        <div class="mt-1 text-2xl font-semibold tabular-nums text-gray-900">{{ $infra['problems'] }}</div>
                        <div class="text-xs text-gray-400">causas de falhas repetidas</div>
                    </div>
                    <div class="card col-span-2 rounded-lg p-5 lg:col-span-1">
                        <div class="text-sm text-gray-500">Tempo médio de solução</div>
                        <div class="mt-1 text-2xl font-semibold tabular-nums text-gray-900">{{ $cur['avgHours'] === null ? '—' : ($cur['avgHours'] >= 48 ? $num($cur['avgHours'] / 24, 1).' dias' : $num($cur['avgHours'], 1).' h') }}</div>
                        @php
                            $h = $delta($cur['avgHours'], $prev['avgHours'], false);
                        @endphp
                        @if ($h)<div class="text-xs {{ $h[1] }}">{{ $h[0] }}</div>@else<div class="text-xs text-gray-400">chamados de TI resolvidos no mês</div>@endif
                    </div>
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
