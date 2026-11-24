@php
    use App\Models\Goal;
    use App\Models\Project;
    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $approvalsTotal = array_sum($approvals);
    $budget = $purchases['budget'];
    $lateTasks = $tasks->filter->isOverdue();
@endphp

<x-app-layout>
    <x-slot name="title">Meu setor · {{ $sector->name }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ $sector->name }}</h2>
                <p class="mt-1 text-sm text-gray-500">Tudo do setor numa tela: pessoas, aprovações, compras, tarefas, metas e o que está atrasado.</p>
            </div>
            @if ($sectors->count() > 1)
                <form method="GET">
                    <label for="setor" class="form-label">Setor</label>
                    <select id="setor" name="setor" class="form-control py-1.5" onchange="this.form.submit()">
                        @foreach ($sectors as $s)<option value="{{ $s->id }}" @selected($s->id === $sector->id)>{{ $s->name }}</option>@endforeach
                    </select>
                </form>
            @endif
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8">
            {{-- Números do topo --}}
            <div class="grid grid-cols-2 gap-4 lg:grid-cols-5">
                @foreach ([
                    ['Aprovações para você', $approvalsTotal, route('approvals.index'), $approvalsTotal ? 'text-indigo-700' : 'text-gray-300'],
                    ['Fora hoje', $people['outToday']->count().' de '.$people['employees'], route('absences.index'), 'text-gray-900'],
                    ['Tarefas atrasadas', $lateTasks->count(), route('meetings.index', ['aba' => 'tarefas']), $lateTasks->count() ? 'text-red-600' : 'text-gray-300'],
                    ['Compras em aberto', $purchases['open'], route('purchases.index', ['setor' => $sector->id]), 'text-gray-900'],
                    ['Pedidos na fila', $requests['open'], route('sector-requests.index', ['aba' => 'fila']), $requests['overdue'] ? 'text-red-600' : 'text-gray-900'],
                ] as [$label, $value, $url, $color])
                    <a href="{{ $url }}" class="card block rounded-lg p-4 transition hover:shadow-md">
                        <div class="text-xs text-gray-500">{{ $label }}</div>
                        <div class="mt-1 text-2xl font-semibold tabular-nums {{ $color }}">{{ $value }}</div>
                    </a>
                @endforeach
            </div>

            <div class="grid gap-6 lg:grid-cols-3">
                {{-- Pessoas --}}
                <section class="card rounded-lg p-5">
                    <h3 class="mb-3 font-semibold text-gray-800">Pessoas</h3>
                    <p class="text-sm text-gray-600">{{ $people['employees'] }} no setor · {{ $people['users'] }} com acesso ao painel</p>
                    <div class="mt-3 space-y-1 text-sm">
                        @forelse ($people['outToday']->concat($people['upcoming']) as $a)
                            <div class="flex justify-between gap-2">
                                <span class="text-gray-800">{{ $a->employee->name }}</span>
                                <span @class(['text-xs', 'font-medium text-amber-700' => $a->covers(today()), 'text-gray-500' => ! $a->covers(today())])>{{ $a->labelFor(Auth::user()) }} · {{ $a->periodLabel() }}</span>
                            </div>
                        @empty
                            <p class="text-gray-500">Ninguém fora nos próximos 14 dias.</p>
                        @endforelse
                    </div>
                    @if ($oneOnOnes['team'])
                        <div class="mt-4 border-t border-gray-100 pt-3 text-sm">
                            <a href="{{ route('one-on-ones.index') }}" class="link">Conversas individuais</a>:
                            @if ($oneOnOnes['stale']->isNotEmpty())
                                <span class="text-amber-700">{{ $oneOnOnes['stale']->count() }} pessoa(s) sem conversa há 60+ dias</span>
                            @else
                                <span class="text-green-700">em dia</span>
                            @endif
                            @if ($oneOnOnes['overdueItems'])<span class="text-red-600"> · {{ $oneOnOnes['overdueItems'] }} combinado(s) atrasado(s)</span>@endif
                        </div>
                    @endif
                </section>

                {{-- Compras e orçamento --}}
                <section class="card rounded-lg p-5">
                    <h3 class="mb-3 font-semibold text-gray-800">Compras e orçamento {{ now()->year }}</h3>
                    @if ($budget['budget'])
                        @php
                            $pct = (float) $budget['pct'];
                        @endphp
                        <div class="flex justify-between text-sm"><span class="text-gray-600">{{ $brl($budget['spent']) }} de {{ $brl($budget['amount']) }}</span><b @class(['text-red-600' => $pct >= 100, 'text-amber-600' => $pct >= 80 && $pct < 100])>{{ number_format($pct, 0, ',', '.') }}%</b></div>
                        <div class="mt-1 h-2 overflow-hidden rounded-full bg-gray-200"><div @class(['h-2', 'bg-red-500' => $pct >= 100, 'bg-amber-500' => $pct >= 80 && $pct < 100, 'bg-green-500' => $pct < 80]) style="width: {{ min(100, $pct) }}%"></div></div>
                    @else
                        <p class="text-sm text-gray-500">Sem orçamento definido para o setor.</p>
                    @endif
                    <div class="mt-3 space-y-1 text-sm">
                        @forelse ($purchases['stalled'] as $p)
                            <a href="{{ route('purchases.show', $p) }}" class="flex justify-between gap-2 hover:text-indigo-700"><span class="truncate">{{ $p->title }}</span><span class="shrink-0 text-xs text-red-600">{{ $p->holderLabel() }} · {{ $p->daysInStatus() }}d</span></a>
                        @empty
                            <p class="text-gray-500">Nenhuma compra parada.</p>
                        @endforelse
                    </div>
                    @if ($expensesPending)<p class="mt-3 border-t border-gray-100 pt-3 text-sm text-gray-600">{{ $expensesPending }} reembolso(s) do setor em andamento.</p>@endif
                </section>

                {{-- Metas --}}
                <section class="card rounded-lg p-5">
                    <h3 class="mb-3 flex justify-between font-semibold text-gray-800">Metas do mês <a href="{{ route('goals.index') }}" class="link text-xs font-normal">abrir</a></h3>
                    @forelse ($goals as $r)
                        <div class="flex items-center justify-between gap-2 py-1 text-sm">
                            <span class="truncate text-gray-800">{{ $r['goal']->name }}</span>
                            <span class="badge shrink-0 {{ Goal::SITUATIONS[$r['situation']][1] }}">{{ Goal::SITUATIONS[$r['situation']][0] }}</span>
                        </div>
                    @empty
                        <p class="text-sm text-gray-500">Nenhuma meta para o setor.</p>
                    @endforelse
                </section>

                {{-- Tarefas --}}
                <section class="card rounded-lg p-5 lg:col-span-2">
                    <h3 class="mb-3 font-semibold text-gray-800">Tarefas de reunião da equipe</h3>
                    <ul class="space-y-1 text-sm">
                        @forelse ($tasks->take(10) as $t)
                            <li class="flex justify-between gap-2">
                                <span class="truncate text-gray-800">{{ $t->title }} <span class="text-xs text-gray-500">· {{ $t->responsible?->name }}</span></span>
                                <span @class(['shrink-0 text-xs', 'font-medium text-red-600' => $t->isOverdue(), 'text-gray-500' => ! $t->isOverdue()])>{{ $t->dueLabel() ?? 'sem prazo' }}</span>
                            </li>
                        @empty
                            <li class="text-gray-500">Nenhuma tarefa pendente.</li>
                        @endforelse
                    </ul>
                </section>

                {{-- O resto --}}
                <section class="card space-y-3 rounded-lg p-5 text-sm">
                    <h3 class="font-semibold text-gray-800">Também</h3>
                    <p>
                        <a href="{{ route('sector-requests.index', ['aba' => 'fila']) }}" class="link">Pedidos ao setor</a>:
                        {{ $requests['open'] }} em aberto{{ $requests['unassigned'] ? ", {$requests['unassigned']} sem responsável" : '' }}@if ($requests['overdue'])<span class="text-red-600">, {{ $requests['overdue'] }} atrasado(s)</span>@endif
                    </p>
                    <p>
                        Estoque:
                        @if ($lowStock->isNotEmpty())
                            <a href="{{ route('supplies.index', ['baixo' => 1]) }}" class="text-red-600 hover:underline">{{ $lowStock->pluck('name')->join(', ') }}</a> no mínimo
                        @else
                            <span class="text-gray-500">nada em falta</span>
                        @endif
                    </p>
                    <div>
                        Políticas sem aceite da equipe:
                        @forelse ($policies as $r)
                            <a href="{{ route('policies.show', $r['policy']) }}" class="link block">{{ $r['policy']->title }} ({{ $r['missing'] }})</a>
                        @empty
                            <span class="text-green-700">todos em dia</span>
                        @endforelse
                    </div>
                    <div>
                        Projetos:
                        @forelse ($projects as $p)
                            <a href="{{ route('projects.show', $p) }}" class="flex items-center gap-2 hover:text-indigo-700"><span class="h-2.5 w-2.5 rounded-full {{ Project::HEALTH[$p->effectiveHealth()][1] }}"></span>{{ $p->name }}</a>
                        @empty
                            <span class="text-gray-500">nenhum em aberto</span>
                        @endforelse
                    </div>
                </section>
            </div>

            <p class="text-xs text-gray-500">Toda segunda às 8h você recebe por e-mail o resumo do que está pendente no setor.</p>
        </div>
    </div>
</x-app-layout>
