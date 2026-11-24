@php
    use App\Models\Goal;

    $monthLabel = ucfirst($month->translatedFormat('F \d\e Y'));
    $me = Auth::user();
    $dot = ['atingida' => 'bg-green-500', 'perto' => 'bg-amber-400', 'abaixo' => 'bg-red-500', 'sem_valor' => 'bg-gray-200', 'sem_meta' => 'bg-gray-200'];
@endphp

<x-app-layout>
    <x-slot name="title">Metas por setor</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Metas por setor</h2>
                <p class="mt-1 text-sm text-gray-500">{{ $monthLabel }} · meta x realizado. Cada responsável lança o número do mês.</p>
            </div>
            <div class="flex items-end gap-2">
                <form method="GET">
                    <label for="mes" class="form-label">Mês</label>
                    <input id="mes" name="mes" type="month" value="{{ $month->format('Y-m') }}" class="form-control py-1.5" onchange="this.form.submit()">
                </form>
                @if ($manages)
                    <a href="{{ route('goals.create') }}" class="btn-primary">+ Nova meta</a>
                @endif
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <form method="POST" action="{{ route('goals.values', ['mes' => $month->format('Y-m')]) }}" class="max-w-7xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8">
            @csrf

            <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                @foreach ([
                    ['Atingidas', $situations['atingida'] ?? 0, 'text-green-700'],
                    ['Perto (90% ou mais)', $situations['perto'] ?? 0, 'text-amber-600'],
                    ['Abaixo', $situations['abaixo'] ?? 0, 'text-red-600'],
                    ['Sem lançamento', ($situations['sem_valor'] ?? 0) + ($situations['sem_meta'] ?? 0), 'text-gray-500'],
                ] as [$label, $value, $color])
                    <div class="card rounded-lg p-5">
                        <div class="text-sm text-gray-500">{{ $label }}</div>
                        <div class="mt-1 text-2xl font-semibold tabular-nums {{ $value ? $color : 'text-gray-300' }}">{{ $value }} <span class="text-sm font-normal text-gray-400">de {{ $total }}</span></div>
                    </div>
                @endforeach
            </div>

            @forelse ($goals as $sector => $items)
                <section class="card overflow-hidden rounded-lg">
                    <h3 class="border-b border-gray-100 bg-gray-50 px-5 py-2 text-sm font-semibold text-gray-700">{{ $sector }}</h3>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead class="text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                                <tr>
                                    <th class="px-5 py-2">Meta</th>
                                    <th class="w-36 px-3 py-2">Meta do mês</th>
                                    <th class="w-40 px-3 py-2">Realizado</th>
                                    <th class="px-3 py-2">Situação</th>
                                    <th class="px-3 py-2">Últimos 6 meses</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($items as $goal)
                                    @php
                                        $value = $goal->valueFor($month);
                                        $target = $goal->targetFor($month);
                                        $actual = $value?->actual !== null ? (float) $value->actual : null;
                                        $situation = $goal->situation($actual, $target);
                                        $pct = $goal->achievement($actual, $target);
                                        $can = $goal->canRecord($me);
                                    @endphp
                                    <tr class="align-top">
                                        <td class="px-5 py-3">
                                            <div class="font-medium text-gray-900">
                                                {{ $goal->name }}
                                                @if ($manages)<a href="{{ route('goals.edit', $goal) }}" class="link ms-1 text-xs font-normal">editar</a>@endif
                                            </div>
                                            <div class="text-xs text-gray-500">{{ $goal->responsible?->name ?? 'sem responsável' }} · {{ Str::lower(Goal::DIRECTIONS[$goal->direction]) }}</div>
                                            @if ($can)
                                                <input name="values[{{ $goal->id }}][note]" maxlength="500" value="{{ $value?->note }}" placeholder="Comentário do mês (opcional)" class="form-control mt-1 py-1 text-xs">
                                            @elseif ($value?->note)
                                                <div class="mt-1 text-xs text-gray-600">{{ $value->note }}</div>
                                            @endif
                                        </td>
                                        <td class="px-3 py-3">
                                            @if ($manages)
                                                <input type="number" step="0.01" name="values[{{ $goal->id }}][target]" value="{{ $value?->target }}" placeholder="{{ $goal->target !== null ? $goal->format((float) $goal->target) : 'meta' }}"
                                                       class="form-control py-1 tabular-nums" title="Em branco: vale a meta padrão ({{ $goal->format($goal->target !== null ? (float) $goal->target : null) }})">
                                            @else
                                                <span class="tabular-nums text-gray-800">{{ $goal->format($target) }}</span>
                                            @endif
                                        </td>
                                        <td class="px-3 py-3">
                                            @if ($can)
                                                <input type="number" step="0.01" name="values[{{ $goal->id }}][actual]" value="{{ $value?->actual }}" class="form-control py-1 tabular-nums" aria-label="Realizado de {{ $goal->name }}">
                                            @else
                                                <span class="tabular-nums text-gray-800">{{ $goal->format($actual) }}</span>
                                            @endif
                                        </td>
                                        <td class="px-3 py-3">
                                            <span class="badge {{ Goal::SITUATIONS[$situation][1] }}">{{ Goal::SITUATIONS[$situation][0] }}</span>
                                            @if ($pct !== null)<div class="mt-0.5 text-xs tabular-nums text-gray-500">{{ number_format($pct, 0, ',', '.') }}% da meta</div>@endif
                                        </td>
                                        <td class="px-3 py-3">
                                            <div class="flex items-end gap-1">
                                                @foreach ($history as $m)
                                                    @php($s = $goal->situationFor($m))
                                                    <span class="flex flex-col items-center gap-0.5" title="{{ ucfirst($m->translatedFormat('M/y')) }}: {{ Goal::SITUATIONS[$s][0] }}">
                                                        <span class="h-3 w-3 rounded-full {{ $dot[$s] }} {{ $m->isSameMonth($month) ? 'ring-2 ring-gray-400 ring-offset-1' : '' }}"></span>
                                                        <span class="text-[10px] text-gray-400">{{ $m->translatedFormat('M') }}</span>
                                                    </span>
                                                @endforeach
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @empty
                <div class="card rounded-lg p-12 text-center text-sm text-gray-500">
                    Nenhuma meta cadastrada.
                    @if ($manages) Comece com 2 ou 3 indicadores por setor (ex.: vendas novas, inadimplência, chamados resolvidos no prazo). @endif
                </div>
            @endforelse

            <x-input-error :messages="collect($errors->get('values.*'))->flatten()->all()" />

            @if ($total)
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="text-xs text-gray-500">
                        Verde = atingida · amarelo = 90% ou mais · vermelho = abaixo. Nas metas “quanto menor, melhor” (ex.: atrasos), atingir é ficar igual ou abaixo da meta.
                        @if ($manages) A meta do mês em branco usa a meta padrão. @endif
                    </p>
                    <button class="btn-primary">Salvar {{ Str::lower($monthLabel) }}</button>
                </div>
            @endif

            @if ($inactive->isNotEmpty())
                <p class="text-xs text-gray-500">Metas desativadas:
                    @foreach ($inactive as $g)<a href="{{ route('goals.edit', $g) }}" class="link">{{ $g->name }}</a>@if (! $loop->last), @endif @endforeach
                </p>
            @endif
        </form>
    </div>
</x-app-layout>
