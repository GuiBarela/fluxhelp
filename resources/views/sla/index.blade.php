@php
    $num = fn (?float $v, int $dec = 1) => $v === null ? '—' : number_format($v, $dec, ',', '.');
    $slaColor = fn (?float $rate) => match (true) {
        $rate === null => 'text-gray-400',
        $rate >= 90 => 'text-green-600',
        $rate >= 70 => 'text-amber-600',
        default => 'text-red-600',
    };
    $riskHours = \App\Http\Controllers\SlaBoardController::RISK_MINUTES / 60;
@endphp

<x-app-layout>
    <x-slot name="title">Painel de SLA</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Painel de SLA</h2>
                <p class="mt-1 text-sm text-gray-500">Prazos dos chamados em tempo real. Atualiza sozinho a cada minuto (pode deixar aberto numa TV).</p>
            </div>
            <span class="text-xs text-gray-400">Atualizado às {{ now()->format('H:i') }}</span>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto space-y-8 px-4 sm:px-6 lg:px-8">

            {{-- Situação agora --}}
            <div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-6">
                @foreach ([
                    ['Atrasados', $counts['overdue'], 'border-red-300 bg-red-50 text-red-700', ['status' => 'atrasados']],
                    ['Sem 1ª resposta (prazo vencido)', $counts['noFirstResponse'], 'border-orange-300 bg-orange-50 text-orange-700', ['status' => 'sem_resposta']],
                    ["Vencem em até {$riskHours}h", $counts['atRisk'], 'border-amber-300 bg-amber-50 text-amber-700', ['status' => 'em_risco', 'sort' => 'prazo']],
                    ['No prazo', $counts['onTrack'], 'border-green-200 bg-green-50 text-green-700', ['status' => 'ativos', 'sort' => 'prazo']],
                    ['Pausados (aguardando usuário)', $counts['paused'], 'border-purple-200 bg-purple-50 text-purple-700', ['status' => 'aguardando_usuario']],
                ] as [$label, $value, $classes, $filter])
                    <a href="{{ route('tickets.index', $filter) }}" class="rounded-lg border p-5 transition hover:shadow-md {{ $classes }}">
                        <div class="text-sm opacity-80">{{ $label }}</div>
                        <div class="mt-1 text-4xl font-bold tabular-nums">{{ $value }}</div>
                    </a>
                @endforeach
                <div class="card rounded-lg p-5">
                    <div class="text-sm text-gray-500">No prazo este mês</div>
                    <div class="mt-1 text-4xl font-bold tabular-nums {{ $slaColor($month['slaRate']) }}">{{ $month['slaRate'] === null ? '—' : $num($month['slaRate'], 0).'%' }}</div>
                    <div class="text-xs text-gray-400">{{ $month['resolved'] }} resolvido(s) · meta 90%</div>
                </div>
            </div>

            {{-- Listas: atrasados e em risco --}}
            <div class="grid gap-6 lg:grid-cols-2">
                @foreach ([
                    ['🔴 Atrasados', $overdue, 'border-red-200', 'Nenhum chamado atrasado. 🎉'],
                    ["🟡 Vencem nas próximas {$riskHours} horas", $atRisk, 'border-amber-200', 'Nada perto de vencer.'],
                ] as [$title, $tickets, $border, $empty])
                    <section class="card overflow-hidden rounded-lg border-t-4 {{ $border }}">
                        <h3 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">{{ $title }} <span class="text-gray-400">({{ $tickets->count() }})</span></h3>
                        @forelse ($tickets as $ticket)
                            <a href="{{ route('tickets.show', $ticket) }}" class="flex items-center justify-between gap-4 border-b border-gray-50 px-5 py-3 last:border-0 hover:bg-gray-50">
                                <div class="min-w-0">
                                    <div class="truncate text-sm font-medium text-gray-900"><span class="text-gray-400">{{ $ticket->number }}</span> {{ $ticket->title }}</div>
                                    <div class="mt-0.5 text-xs text-gray-500">
                                        {{ $ticket->requester->name }} · {{ $ticket->category?->name ?? 'Sem categoria' }} ·
                                        <span @class(['font-medium text-red-700' => ! $ticket->assignee])>{{ $ticket->assignee?->name ?? 'sem responsável' }}</span>
                                    </div>
                                </div>
                                <div class="flex shrink-0 flex-col items-end gap-1">
                                    <x-priority-badge :priority="$ticket->priority" />
                                    <x-due-date :ticket="$ticket" />
                                </div>
                            </a>
                        @empty
                            <p class="px-5 py-8 text-center text-sm text-gray-500">{{ $empty }}</p>
                        @endforelse
                    </section>
                @endforeach
            </div>

            @if ($overdueByAssignee->isNotEmpty())
                <section class="card rounded-lg p-5">
                    <h3 class="mb-3 font-semibold text-gray-800">Atrasados agora, por responsável</h3>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($overdueByAssignee as $name => $total)
                            <span class="badge bg-red-100 text-red-800">{{ $name }}: {{ $total }}</span>
                        @endforeach
                    </div>
                </section>
            @endif

            {{-- Mês atual por técnico e por setor --}}
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                @foreach (['Técnico' => $byTechnician, 'Setor (de quem pediu)' => $bySector] as $dimension => $rows)
                    <section class="card overflow-hidden rounded-lg">
                        <h3 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">SLA do mês por {{ Str::lower(Str::before($dimension, ' (')) }}</h3>
                        <table class="w-full text-sm">
                            <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500">
                                <tr>
                                    <th class="px-5 py-2 font-medium">{{ $dimension }}</th>
                                    <th class="px-3 py-2 text-right font-medium">Resolvidos</th>
                                    <th class="px-5 py-2 text-right font-medium">No prazo</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @forelse ($rows as $name => $row)
                                    <tr>
                                        <td class="px-5 py-2 text-gray-900">{{ $name }}</td>
                                        <td class="px-3 py-2 text-right tabular-nums">{{ $row['resolved'] }}</td>
                                        <td class="px-5 py-2 text-right">
                                            <span class="inline-flex items-center gap-2">
                                                <span class="hidden h-1.5 w-20 rounded-full bg-gray-100 sm:block"><span class="block h-1.5 rounded-full {{ ($row['slaRate'] ?? 0) >= 90 ? 'bg-green-500' : (($row['slaRate'] ?? 0) >= 70 ? 'bg-amber-400' : 'bg-red-500') }}" style="width: {{ $row['slaRate'] ?? 0 }}%"></span></span>
                                                <span class="w-12 tabular-nums font-medium {{ $slaColor($row['slaRate']) }}">{{ $num($row['slaRate'], 0) }}%</span>
                                            </span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="px-5 py-6 text-center text-gray-500">Nenhum chamado resolvido neste mês ainda.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </section>
                @endforeach
            </div>
        </div>
    </div>

    <script>setTimeout(() => location.reload(), 60000);</script>
</x-app-layout>
