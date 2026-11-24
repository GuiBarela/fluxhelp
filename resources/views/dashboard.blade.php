<x-app-layout>
    <x-slot name="title">Painel</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                Olá, {{ strtok(Auth::user()->name, ' ') }}!
            </h2>
            @can('chamados.abrir')
                <a href="{{ route('tickets.create') }}" class="btn-primary">+ Abrir chamado</a>
            @endcan
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">

            {{-- Comunicados que pedem "Li e estou ciente" --}}
            @foreach ($announcements as $a)
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border-l-4 border-indigo-500 bg-indigo-50 px-4 py-3">
                    <div class="min-w-0">
                        <div class="text-xs font-semibold uppercase tracking-wide text-indigo-700">📢 Comunicado · {{ $a->published_at->format('d/m') }}</div>
                        <a href="{{ route('announcements.show', $a) }}" class="font-medium text-gray-900 hover:underline">{{ $a->title }}</a>
                        <p class="truncate text-sm text-gray-600">{{ Str::limit(preg_replace('/\s+/', ' ', $a->body), 160) }}</p>
                    </div>
                    <div class="flex shrink-0 gap-2">
                        <a href="{{ route('announcements.show', $a) }}" class="btn-secondary">Ler</a>
                        <form method="POST" action="{{ route('announcements.ack', $a) }}">
                            @csrf
                            <button class="btn-primary">Li e estou ciente</button>
                        </form>
                    </div>
                </div>
            @endforeach

            {{-- Políticas e documentos que pedem "Li e concordo" --}}
            @foreach ($pendingPolicies as $p)
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border-l-4 border-sky-500 bg-sky-50 px-4 py-3">
                    <div class="min-w-0">
                        <div class="text-xs font-semibold uppercase tracking-wide text-sky-700">📄 Documento para aceitar{{ ($p->currentVersion?->number ?? 1) > 1 ? ' · nova versão' : '' }}</div>
                        <a href="{{ route('policies.show', $p) }}" class="font-medium text-gray-900 hover:underline">{{ $p->title }}</a>
                        @if ($p->summary)<p class="truncate text-sm text-gray-600">{{ $p->summary }}</p>@endif
                    </div>
                    <a href="{{ route('policies.show', $p) }}" class="btn-primary shrink-0">Ler e aceitar</a>
                </div>
            @endforeach

            {{-- Tarefas de reunião --}}
            @if ($myTasks->isNotEmpty())
                <section class="card overflow-hidden rounded-lg">
                    <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3">
                        <h3 class="font-semibold text-gray-800">Minhas tarefas</h3>
                        <a href="{{ route('meetings.index', ['aba' => 'tarefas']) }}" class="link text-sm">Ver todas</a>
                    </div>
                    <ul class="divide-y divide-gray-50">
                        @foreach ($myTasks as $t)
                            <li class="flex flex-wrap items-center justify-between gap-2 px-5 py-2 text-sm">
                                <span>
                                    <span class="text-gray-900">{{ $t->title }}</span>
                                    @if ($t->meeting)<span class="text-xs text-gray-500"> · {{ $t->meeting->title }}</span>@endif
                                </span>
                                <span @class(['text-xs', 'font-medium text-red-600' => $t->isOverdue(), 'text-gray-500' => ! $t->isOverdue()])>{{ $t->dueLabel() ?? 'sem prazo' }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            {{-- Indicadores --}}
            <div class="grid grid-cols-2 gap-4 md:grid-cols-3 {{ count($cards) > 3 ? 'lg:grid-cols-5' : '' }}">
                @foreach ($cards as $card)
                    <a href="{{ route('tickets.index', $card['filter']) }}" class="card rounded-lg p-5 transition hover:shadow-md">
                        <div class="text-sm text-gray-500">{{ $card['label'] }}</div>
                        <div class="mt-1 text-3xl font-semibold {{ $card['color'] }}">{{ $card['value'] }}</div>
                    </a>
                @endforeach
            </div>

            {{-- Tendência (só para quem vê o relatório) --}}
            @if ($trends)
                @php($thisMonth = $trends->last())
                <section class="card grid grid-cols-1 gap-6 rounded-lg p-5 lg:grid-cols-4">
                    <div class="lg:col-span-3">
                        <h3 class="mb-4 font-semibold text-gray-800">Chamados nos últimos 6 meses</h3>
                        <x-charts.trend :height="160" caption="Chamados abertos e resolvidos nos últimos 6 meses" :labels="$trends->pluck('label')->all()" :series="[
                            ['name' => 'Abertos', 'color' => 'var(--chart-1)', 'values' => $trends->pluck('opened')->all()],
                            ['name' => 'Resolvidos', 'color' => 'var(--chart-2)', 'values' => $trends->pluck('resolved')->all()],
                        ]" />
                    </div>
                    <div class="flex flex-col justify-between gap-4 border-t border-gray-100 pt-4 lg:border-s lg:border-t-0 lg:ps-6 lg:pt-0">
                        <div>
                            <div class="text-sm text-gray-500">No prazo este mês</div>
                            <div @class([
                                'mt-1 text-3xl font-semibold',
                                'text-gray-400' => $thisMonth['slaRate'] === null,
                                'text-green-600' => $thisMonth['slaRate'] >= 90,
                                'text-amber-600' => $thisMonth['slaRate'] !== null && $thisMonth['slaRate'] < 90 && $thisMonth['slaRate'] >= 70,
                                'text-red-600' => $thisMonth['slaRate'] !== null && $thisMonth['slaRate'] < 70,
                            ])>{{ $thisMonth['slaRate'] === null ? '—' : number_format($thisMonth['slaRate'], 0, ',', '.').'%' }}</div>
                            <div class="text-xs text-gray-400">meta: 90%</div>
                        </div>
                        <div>
                            <div class="text-sm text-gray-500">Tempo médio de solução</div>
                            <div class="mt-1 text-2xl font-semibold text-gray-800">
                                @if ($thisMonth['avgHours'] === null)
                                    —
                                @elseif ($thisMonth['avgHours'] >= 48)
                                    {{ number_format($thisMonth['avgHours'] / 24, 1, ',', '.') }} dias
                                @else
                                    {{ number_format($thisMonth['avgHours'], 1, ',', '.') }} h
                                @endif
                            </div>
                        </div>
                        <a href="{{ route('admin.reports.index') }}" class="link text-sm">Ver relatório completo →</a>
                    </div>
                </section>
            @endif

            {{-- Listas --}}
            <div class="grid grid-cols-1 gap-6 {{ count($lists) > 1 ? 'lg:grid-cols-2' : '' }}">
                @foreach ($lists as $title => $tickets)
                    <section class="card overflow-hidden rounded-lg">
                        <h3 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">{{ $title }}</h3>

                        @forelse ($tickets as $ticket)
                            <a href="{{ route('tickets.show', $ticket) }}" class="flex items-center justify-between gap-4 border-b border-gray-50 px-5 py-3 last:border-0 hover:bg-gray-50">
                                <div class="min-w-0">
                                    <div class="truncate text-sm font-medium text-gray-900">
                                        <span class="text-gray-400">{{ $ticket->number }}</span> {{ $ticket->title }}
                                    </div>
                                    <div class="mt-0.5 text-xs text-gray-500">
                                        {{ $ticket->category?->name ?? 'Sem categoria' }}
                                        @if (Auth::user()->isStaff())
                                            · {{ $ticket->requester->name }}
                                        @endif
                                    </div>
                                </div>
                                <div class="flex shrink-0 flex-col items-end gap-1">
                                    <div class="flex gap-1">
                                        <x-priority-badge :priority="$ticket->priority" />
                                        <x-status-badge :status="$ticket->status" />
                                    </div>
                                    <x-due-date :ticket="$ticket" />
                                </div>
                            </a>
                        @empty
                            <p class="px-5 py-8 text-center text-sm text-gray-500">Nada por aqui. 🎉</p>
                        @endforelse
                    </section>
                @endforeach
            </div>
        </div>
    </div>
</x-app-layout>
