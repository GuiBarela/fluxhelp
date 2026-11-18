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
