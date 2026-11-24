@php
    use App\Models\Absence;

    $me = Auth::user();
    $seesReason = Absence::seesReason($me);
    $monthLabel = ucfirst($month->translatedFormat('F \d\e Y'));
    // Dias com setor desfalcado: [sector_id][Y-m-d] = true
    $conflictDays = [];
    foreach ($conflicts as $c) {
        for ($d = $c['from']->copy(); $d->lte($c['to']); $d->addDay()) {
            $conflictDays[$c['sector_id']][$d->toDateString()] = true;
        }
    }
@endphp

<x-app-layout>
    <x-slot name="title">Férias e ausências</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Férias e ausências</h2>
                <p class="mt-1 text-sm text-gray-500">{{ $monthLabel }} · quem está fora e quando. Em vermelho: setor com muita gente fora ao mesmo tempo.</p>
            </div>
            <div class="flex flex-wrap items-end gap-2">
                <form method="GET" class="flex items-end gap-2">
                    <div>
                        <label for="mes" class="form-label">Mês</label>
                        <input id="mes" name="mes" type="month" value="{{ $month->format('Y-m') }}" class="form-control py-1.5" onchange="this.form.submit()">
                    </div>
                    <div>
                        <label for="setor" class="form-label">Setor</label>
                        <select id="setor" name="setor" class="form-control py-1.5" onchange="this.form.submit()">
                            <option value="">Todos</option>
                            @foreach ($sectors as $s)
                                <option value="{{ $s->id }}" @selected((string) request('setor') === (string) $s->id)>{{ $s->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </form>
                @if ($manages)
                    <a href="{{ route('absences.create') }}" class="btn-primary">+ Lançar ausência</a>
                @endif
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8">
            <div class="grid gap-4 lg:grid-cols-3">
                <div class="card rounded-lg p-5">
                    <div class="text-sm text-gray-500">Fora hoje</div>
                    <div class="mt-1 text-2xl font-semibold tabular-nums text-gray-900">{{ $today->count() }}</div>
                    <div class="mt-1 text-xs text-gray-600">
                        {{ $today->map(fn ($a) => $a->employee->name.' ('.Str::lower($a->labelFor($me)).', volta '.$a->ends_on->copy()->addDay()->format('d/m').')')->join(' · ') ?: 'Todo mundo presente.' }}
                    </div>
                </div>
                <div class="card rounded-lg p-5 lg:col-span-2">
                    <div class="text-sm text-gray-500">Setores desfalcados no mês</div>
                    @forelse ($conflicts as $c)
                        <div class="mt-1 text-sm text-red-700">
                            <b>{{ $c['sector'] }}</b>: {{ $c['out'] }} de {{ $c['size'] }} fora de {{ $c['from']->format('d/m') }} a {{ $c['to']->format('d/m') }} <span class="text-xs text-gray-600">({{ $c['names'] }})</span>
                        </div>
                    @empty
                        <div class="mt-1 text-sm text-green-700">Nenhum setor com muita gente fora ao mesmo tempo.</div>
                    @endforelse
                </div>
            </div>

            {{-- Calendário do mês: uma linha por pessoa --}}
            <div class="card overflow-hidden rounded-lg">
                <div class="overflow-x-auto">
                    <table class="min-w-full border-collapse text-xs">
                        <thead>
                            <tr class="bg-gray-50 text-gray-500">
                                <th class="sticky left-0 z-10 min-w-[11rem] bg-gray-50 px-3 py-2 text-left font-semibold">Pessoa</th>
                                @foreach ($days as $d)
                                    <th @class(['w-7 px-0 py-2 text-center font-medium', 'bg-gray-100 text-gray-400' => $d->isWeekend(), 'text-indigo-700' => $d->isToday()])>
                                        <div>{{ $d->day }}</div>
                                        <div class="text-[10px] font-normal">{{ mb_substr($d->translatedFormat('D'), 0, 1) }}</div>
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($rows as $sector => $people)
                                <tr><td colspan="{{ $days->count() + 1 }}" class="sticky left-0 bg-white px-3 pb-1 pt-3 text-[11px] font-semibold uppercase tracking-wide text-gray-500">{{ $sector }}</td></tr>
                                @foreach ($people as $row)
                                    @php($sid = $row['employee']->sector_id)
                                    <tr class="border-t border-gray-100">
                                        <td class="sticky left-0 z-10 bg-white px-3 py-1.5 text-sm text-gray-800">{{ $row['employee']->name }}</td>
                                        @foreach ($days as $d)
                                            @php($a = $row['items']->first(fn ($i) => $i->covers($d)))
                                            <td @class(['h-7 p-0.5', 'bg-gray-50' => $d->isWeekend(), 'bg-red-50' => isset($conflictDays[$sid][$d->toDateString()])])>
                                                @if ($a)
                                                    @if ($manages)
                                                        <a href="{{ route('absences.edit', $a) }}" class="block h-full w-full rounded-sm {{ $a->colorFor($me) }} opacity-90 hover:opacity-100" title="{{ $a->labelFor($me) }} · {{ $a->periodLabel() }}{{ $seesReason && $a->notes ? ' · '.$a->notes : '' }}"></a>
                                                    @else
                                                        <span class="block h-full w-full rounded-sm {{ $a->colorFor($me) }} opacity-90" title="{{ $a->labelFor($me) }} · {{ $a->periodLabel() }}"></span>
                                                    @endif
                                                @endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            @empty
                                <tr><td colspan="{{ $days->count() + 1 }}" class="px-4 py-12 text-center text-sm text-gray-500">Ninguém fora em {{ Str::lower($monthLabel) }}.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="flex flex-wrap gap-3 text-xs text-gray-600">
                @foreach (Absence::TYPES as $key => [$label, $color])
                    @continue(! $seesReason && $key !== 'ferias')
                    <span class="inline-flex items-center gap-1"><span class="h-3 w-3 rounded-sm {{ $color }}"></span>{{ $label }}</span>
                @endforeach
                @unless ($seesReason)<span class="inline-flex items-center gap-1"><span class="h-3 w-3 rounded-sm bg-gray-500"></span>Ausente</span>@endunless
                <span class="inline-flex items-center gap-1"><span class="h-3 w-3 rounded-sm bg-red-50 ring-1 ring-red-200"></span>Setor desfalcado (2+ pessoas e 1/3 do setor)</span>
            </div>

            @if ($list->isNotEmpty())
                <div class="card overflow-hidden rounded-lg">
                    <h3 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Lançamentos do mês</h3>
                    <table class="min-w-full text-sm">
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($list as $a)
                                <tr>
                                    <td class="px-5 py-2 text-gray-900">{{ $a->employee->name }} <span class="text-xs text-gray-500">{{ $a->employee->sector?->name }}</span></td>
                                    <td class="px-3 py-2"><span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm {{ $a->colorFor($me) }}"></span>{{ $a->labelFor($me) }}</span></td>
                                    <td class="whitespace-nowrap px-3 py-2 tabular-nums text-gray-700">{{ $a->starts_on->format('d/m/Y') }} a {{ $a->ends_on->format('d/m/Y') }} <span class="text-xs text-gray-400">({{ $a->days() }} dia(s))</span></td>
                                    <td class="px-3 py-2 text-xs text-gray-500">{{ $a->notes }}</td>
                                    <td class="px-5 py-2 text-right">@if ($manages)<a href="{{ route('absences.edit', $a) }}" class="link text-xs">Editar</a>@endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
