@php
    // PDF do Painel da diretoria (dompdf): só tabelas e CSS simples, sem Tailwind nem JavaScript.
    $brl = fn (?float $v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $num = fn (?float $v, int $dec = 0) => $v === null ? '—' : number_format($v, $dec, ',', '.');
    $pct = fn (?float $v) => $v === null ? '—' : number_format($v, 1, ',', '.').'%';
    $hours = fn (?float $h) => $h === null ? '—' : ($h >= 48 ? number_format($h / 24, 1, ',', '.').' dias' : number_format($h, 1, ',', '.').' h');
    $cur = $service['current'];
    $prev = $service['previous'];
    $delta = function (?float $now, ?float $before, bool $goodUp = true, bool $points = false) {
        if ($now === null || $before === null || $now == $before) {
            return ['', ''];
        }
        $diff = $points ? round($now - $before, 1) : ($before == 0 ? null : round(($now - $before) / $before * 100));
        if ($diff === null || $diff == 0) {
            return ['', ''];
        }

        return [($diff > 0 ? '▲ ' : '▼ ').number_format(abs($diff), $points ? 1 : 0, ',', '.').($points ? ' p.p.' : '%'), ($goodUp ? $diff > 0 : $diff < 0) ? 'good' : 'bad'];
    };
    $trendMax = max(1, (int) $trend->max(fn ($m) => max($m['opened'], $m['resolved'])));
    $sectorMax = max(1, (int) ($people['bySector']->max() ?? 0));
    $monthLabel = ucfirst($month->translatedFormat('F \d\e Y'));
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Painel da diretoria · {{ $monthLabel }}</title>
    <style>
        @page { margin: 28px 32px 40px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #1c1917; }
        h1 { font-size: 18px; margin: 0; }
        h2 { font-size: 11px; text-transform: uppercase; letter-spacing: 1px; color: #78716c; margin: 18px 0 6px; border-bottom: 1px solid #e7e5e4; padding-bottom: 3px; }
        .muted { color: #78716c; }
        .brand { height: 4px; background: #f97316; margin-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; }
        .kpis td { width: 20%; border: 1px solid #e7e5e4; padding: 7px 8px; vertical-align: top; }
        .kpis .label { color: #78716c; font-size: 8.5px; }
        .kpis .value { font-size: 15px; font-weight: bold; margin-top: 2px; }
        .good { color: #15803d; } .bad { color: #dc2626; }
        .small { font-size: 8.5px; }
        .list td { padding: 3px 4px; border-bottom: 1px solid #f5f5f4; }
        .right { text-align: right; }
        .bar { height: 8px; background: #2a78d6; display: inline-block; }
        .alert { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; padding: 6px 8px; margin-top: 8px; }
        .chart td { vertical-align: bottom; text-align: center; height: 90px; padding: 0 6px; }
        .col { display: inline-block; width: 12px; margin: 0 1px; }
        .footer { position: fixed; bottom: -24px; left: 0; right: 0; font-size: 8px; color: #a8a29e; }
    </style>
</head>
<body>
    <div class="footer">{{ \App\Support\Brand::name() }} · gerado em {{ $generatedAt->format('d/m/Y H:i') }} · números “agora” (em aberto, atrasados, vencimentos) são do momento da geração.</div>

    <div class="brand"></div>
    <h1>Painel da diretoria</h1>
    <div class="muted">{{ $monthLabel }} · {{ \App\Support\Brand::company() ?? \App\Support\Brand::name() }}</div>

    @php
        $alerts = array_filter([
            $deadlines['overdue']->isNotEmpty() ? $deadlines['overdue']->count().' vencimento(s) da empresa vencido(s): '.$deadlines['overdue']->pluck('name')->join(', ') : null,
            $infra['down']->isNotEmpty() ? $infra['down']->count().' serviço(s) fora do ar: '.$infra['down']->pluck('name')->join(', ') : null,
            $service['overdue'] > 0 ? $service['overdue'].' chamado(s) de TI atrasado(s)' : null,
        ]);
    @endphp
    @if ($alerts)
        <div class="alert"><b>Atenção:</b> {{ implode(' · ', $alerts) }}</div>
    @endif

    {{-- Atendimento --}}
    <h2>Atendimento de TI</h2>
    <table class="kpis">
        <tr>
            @foreach ([
                ['Chamados abertos', $num($cur['opened']), $delta($cur['opened'], $prev['opened'], false)],
                ['Resolvidos', $num($cur['resolved']), $delta($cur['resolved'], $prev['resolved'])],
                ['Resolvidos no prazo', $pct($cur['slaRate']), $delta($cur['slaRate'], $prev['slaRate'], true, true)],
                ['Satisfação (notas 4 e 5)', $pct($cur['csat']), $delta($cur['csat'], $prev['csat'], true, true)],
                ['Tempo médio de solução', $hours($cur['avgHours']), $delta($cur['avgHours'], $prev['avgHours'], false)],
            ] as [$label, $value, [$change, $class]])
                <td>
                    <div class="label">{{ $label }}</div>
                    <div class="value">{{ $value }}</div>
                    <div class="small {{ $class }}">{{ $change ?: ' ' }}{{ $change ? ' vs mês anterior' : '' }}</div>
                </td>
            @endforeach
        </tr>
    </table>
    <p class="small muted">Em aberto agora: <b>{{ $service['backlog'] }}</b> · atrasados agora: <b>{{ $service['overdue'] }}</b></p>

    <table style="margin-top: 6px;">
        <tr>
            <td style="width: 58%; vertical-align: top; padding-right: 14px;">
                <div class="small muted" style="margin-bottom: 4px;">
                    Últimos 6 meses — <span style="color: #2a78d6;">■</span> abertos · <span style="color: #eb6834;">■</span> resolvidos
                </div>
                <table class="chart">
                    <tr>
                        @foreach ($trend as $m)
                            <td>
                                @if ($m['opened'])<span class="col" style="height: {{ max(2, round($m['opened'] / $trendMax * 80)) }}px; background: #2a78d6;"></span>@endif{{-- --}}
                                @if ($m['resolved'])<span class="col" style="height: {{ max(2, round($m['resolved'] / $trendMax * 80)) }}px; background: #eb6834;"></span>@endif
                            </td>
                        @endforeach
                    </tr>
                    <tr>
                        @foreach ($trend as $m)
                            <td style="height: auto; border-top: 1px solid #e7e5e4; padding-top: 2px;" class="small">
                                <span class="muted">{{ $m['label'] }}</span><br>{{ $m['opened'] }} / {{ $m['resolved'] }}
                            </td>
                        @endforeach
                    </tr>
                </table>
            </td>
            <td style="vertical-align: top;">
                <div class="small muted" style="margin-bottom: 4px;">Setores que mais abriram chamados</div>
                <table class="list">
                    @forelse ($service['bySector'] as $name => $total)
                        <tr><td>{{ $name }}</td><td class="right">{{ $total }}</td></tr>
                    @empty
                        <tr><td class="muted">Nenhum chamado no mês.</td></tr>
                    @endforelse
                </table>
            </td>
        </tr>
    </table>

    {{-- Pessoas --}}
    <h2>Pessoas</h2>
    <table class="kpis">
        <tr>
            <td><div class="label">Funcionários ativos</div><div class="value">{{ $num($people['headcount']) }}</div></td>
            <td><div class="label">Admissões no mês</div><div class="value">{{ $num($people['admissions']) }}</div></td>
            <td><div class="label">Desligamentos no mês</div><div class="value">{{ $num($people['offboardings']) }}</div></td>
            <td><div class="label">Rotatividade</div><div class="value">{{ $people['turnover'] === null ? '—' : $pct($people['turnover']) }}</div></td>
        </tr>
    </table>
    <table style="margin-top: 6px;">
        <tr>
            <td style="width: 50%; vertical-align: top; padding-right: 14px;">
                <div class="small muted" style="margin-bottom: 4px;">Pessoas por setor</div>
                <table class="list">
                    @forelse ($people['bySector'] as $name => $total)
                        <tr>
                            <td style="width: 40%;">{{ $name }}</td>
                            <td><span class="bar" style="width: {{ max(2, round($total / $sectorMax * 120)) }}px;"></span> {{ $total }}</td>
                        </tr>
                    @empty
                        <tr><td class="muted">Nenhum funcionário ativo.</td></tr>
                    @endforelse
                </table>
            </td>
            <td style="vertical-align: top;">
                <div class="small muted" style="margin-bottom: 4px;">Entradas e saídas nos próximos 30 dias</div>
                <table class="list">
                    @forelse ($people['upcoming'] as $p)
                        <tr><td>{{ $p->typeLabel() }}: {{ $p->person_name }}{{ $p->sector ? " · {$p->sector->name}" : '' }}</td><td class="right">{{ $p->effective_date->format('d/m') }}</td></tr>
                    @empty
                        <tr><td class="muted">Nenhuma registrada.</td></tr>
                    @endforelse
                </table>
            </td>
        </tr>
    </table>

    {{-- Custos --}}
    <h2>Custos recorrentes</h2>
    <table class="kpis">
        <tr>
            <td><div class="label">Total por mês</div><div class="value">{{ $brl($costs['monthly']) }}</div></td>
            <td><div class="label">TI (licenças e contratos)</div><div class="value">{{ $brl($costs['itMonthly']) }}</div></td>
            <td><div class="label">Demais (vencimentos)</div><div class="value">{{ $brl($costs['companyMonthly']) }}</div></td>
            <td><div class="label">Compras de TI em {{ $costs['purchases']['year'] }}</div><div class="value">{{ $brl($costs['purchases']['total']) }}</div></td>
        </tr>
    </table>
    @if ($costs['byKind']->isNotEmpty())
        <table class="list" style="margin-top: 6px;">
            @foreach ($costs['byKind'] as $name => $value)
                <tr><td>{{ $name }}</td><td class="right">{{ $brl($value) }} / mês</td></tr>
            @endforeach
        </table>
    @endif

    {{-- Vencimentos --}}
    <h2>Vencimentos (próximos 60 dias)</h2>
    <table class="list">
        @foreach ($deadlines['overdue'] as $d)
            <tr><td class="bad"><b>{{ $d->situationLabel() }}</b></td><td>{{ $d->name }} ({{ $d->kindLabel() }})</td><td class="right">{{ $d->responsible?->name }}</td></tr>
        @endforeach
        @forelse ($deadlines['upcoming'] as $item)
            <tr><td style="width: 18%;">{{ $item['date']->format('d/m/Y') }}</td><td>{{ $item['what'] }}: {{ $item['name'] }}</td><td class="right">{{ $item['who'] }}</td></tr>
        @empty
            @if ($deadlines['overdue']->isEmpty())
                <tr><td class="muted">Nada vencendo nos próximos 60 dias.</td></tr>
            @endif
        @endforelse
    </table>

    {{-- Compras --}}
    <h2>Compras</h2>
    <table class="kpis">
        <tr>
            <td><div class="label">Aprovado no mês</div><div class="value">{{ $brl($purchases['approvedAmount']) }}</div><div class="small muted">{{ $purchases['approvedCount'] }} solicitação(ões)</div></td>
            <td><div class="label">Entregue no mês</div><div class="value">{{ $brl($purchases['deliveredAmount']) }}</div><div class="small muted">{{ $purchases['deliveredCount'] }} solicitação(ões)</div></td>
            <td><div class="label">Tempo para aprovar</div><div class="value">{{ $purchases['avgApprovalDays'] === null ? '—' : $num($purchases['avgApprovalDays'], 1).' d' }}</div></td>
            <td><div class="label">Tempo para entregar</div><div class="value">{{ $purchases['avgDeliveryDays'] === null ? '—' : $num($purchases['avgDeliveryDays'], 1).' d' }}</div></td>
        </tr>
    </table>
    <table style="margin-top: 6px;">
        <tr>
            <td style="width: 50%; vertical-align: top; padding-right: 14px;">
                <div class="small muted" style="margin-bottom: 4px;">Em aberto agora, por etapa</div>
                <table class="list">
                    @foreach ($purchases['stages'] as $s)
                        <tr><td>{{ $s['label'] }}</td><td class="right">{{ $s['count'] }}@if ($s['stalled']) <span class="bad">({{ $s['stalled'] }} parada(s))</span>@endif</td></tr>
                    @endforeach
                </table>
            </td>
            <td style="vertical-align: top;">
                <div class="small muted" style="margin-bottom: 4px;">Orçamento de compras {{ $purchases['budgetYear'] }}</div>
                <table class="list">
                    @forelse ($purchases['budgets'] as $b)
                        <tr><td>{{ $b['sector'] }}</td><td class="right {{ $b['pct'] >= 100 ? 'bad' : '' }}">{{ $brl($b['spent']) }} de {{ $brl($b['amount']) }} ({{ $num($b['pct'], 0) }}%)</td></tr>
                    @empty
                        <tr><td class="muted">Nenhum orçamento definido.</td></tr>
                    @endforelse
                </table>
            </td>
        </tr>
    </table>

    {{-- Metas e gestão --}}
    <h2>Metas e gestão</h2>
    <table style="margin-top: 2px;">
        <tr>
            <td style="width: 58%; vertical-align: top; padding-right: 14px;">
                <div class="small muted" style="margin-bottom: 4px;">
                    Metas do mês: {{ $management['goalCounts']['atingida'] ?? 0 }} atingida(s) · {{ $management['goalCounts']['perto'] ?? 0 }} perto · {{ $management['goalCounts']['abaixo'] ?? 0 }} abaixo
                </div>
                <table class="list">
                    @forelse ($management['goals'] as $r)
                        <tr>
                            <td>{{ $r['goal']->name }}{{ $r['goal']->sector ? ' · '.$r['goal']->sector->name : '' }}</td>
                            <td class="right">{{ $r['goal']->format($r['actual']) }} / {{ $r['goal']->format($r['target']) }}</td>
                            <td class="right {{ $r['situation'] === 'abaixo' ? 'bad' : ($r['situation'] === 'atingida' ? 'good' : '') }}">{{ \App\Models\Goal::SITUATIONS[$r['situation']][0] }}</td>
                        </tr>
                    @empty
                        <tr><td class="muted">Nenhuma meta cadastrada.</td></tr>
                    @endforelse
                </table>
            </td>
            <td style="vertical-align: top;">
                <div class="small muted" style="margin-bottom: 4px;">Tarefas das reuniões</div>
                <p style="margin: 0 0 4px;">{{ $management['tasksOpen'] }} em aberto · <span class="{{ $management['tasksOverdue']->isNotEmpty() ? 'bad' : '' }}">{{ $management['tasksOverdue']->count() }} atrasada(s)</span> · {{ $management['tasksDoneInMonth'] }} concluída(s) no mês</p>
                <table class="list">
                    @foreach ($management['tasksOverdue']->take(6) as $t)
                        <tr><td>{{ $t->title }}</td><td class="right bad">{{ $t->responsible?->name }}</td></tr>
                    @endforeach
                </table>
                <div class="small muted" style="margin: 8px 0 4px;">Ausências</div>
                <p style="margin: 0;">{{ $management['absentToday']->count() }} fora hoje · {{ $management['absentWeek'] }} saída(s) nos próximos 7 dias</p>
                @foreach ($management['absenceConflicts'] as $c)
                    <p class="bad" style="margin: 2px 0 0;">{{ $c['sector'] }}: {{ $c['out'] }} de {{ $c['size'] }} fora de {{ $c['from']->format('d/m') }} a {{ $c['to']->format('d/m') }}</p>
                @endforeach
            </td>
        </tr>
    </table>

    {{-- Infra --}}
    <h2>Infraestrutura</h2>
    <p>
        Serviços monitorados: <b>{{ $infra['monitors'] }}</b>
        ({{ $infra['down']->isEmpty() ? 'todos no ar' : $infra['down']->count().' fora do ar' }})
        · Problemas em investigação: <b>{{ $infra['problems'] }}</b>
    </p>
</body>
</html>
