@php
    use App\Models\PhoneLine;
    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $filtering = request()->hasAny(['q', 'operadora', 'setor', 'situacao']);
@endphp

<x-app-layout>
    <x-slot name="title">Linhas telefônicas</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">☎ Linhas telefônicas</h2>
                <p class="mt-1 text-sm text-gray-500">Números da empresa: operadora, plano, quanto custa e com quem está.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('phone-lines.export', array_merge(['format' => 'xlsx'], request()->query())) }}" class="btn-secondary">Baixar planilha</a>
                <a href="{{ route('phone-lines.create') }}" class="btn-primary">+ Nova linha</a>
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto space-y-4 px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <div class="card rounded-lg p-5">
                    <div class="text-sm text-gray-500">Linhas ativas</div>
                    <div class="mt-1 text-2xl font-semibold tabular-nums text-gray-900">{{ $totals['active'] }}</div>
                </div>
                <div class="card rounded-lg p-5">
                    <div class="text-sm text-gray-500">Custo por mês</div>
                    <div class="mt-1 whitespace-nowrap text-2xl font-semibold tabular-nums text-gray-900">{{ $brl($totals['monthly']) }}</div>
                </div>
                <div class="card rounded-lg p-5">
                    <div class="text-sm text-gray-500">Sem dono</div>
                    <div @class(['mt-1 text-2xl font-semibold tabular-nums', 'text-amber-600' => $totals['unassigned'], 'text-gray-300' => ! $totals['unassigned']])>{{ $totals['unassigned'] }}</div>
                    <div class="text-xs text-gray-400">sem pessoa nem setor</div>
                </div>
                <div class="card rounded-lg p-5">
                    <div class="text-sm text-gray-500">Por operadora</div>
                    <div class="mt-1 space-y-0.5 text-xs">
                        @forelse ($totals['byCarrier'] as $c)
                            <div class="flex justify-between gap-2"><span class="text-gray-700">{{ $c->nome }} ({{ $c->total }})</span><span class="tabular-nums text-gray-500">{{ $brl($c->custo) }}</span></div>
                        @empty
                            <span class="text-gray-400">—</span>
                        @endforelse
                    </div>
                </div>
            </div>

            <form method="GET" class="card flex flex-wrap items-end gap-3 rounded-lg p-4">
                <div class="min-w-[14rem] grow">
                    <label for="q" class="form-label">Buscar</label>
                    <input id="q" name="q" type="search" value="{{ request('q') }}" placeholder="Número, pessoa, plano ou chip" class="form-control">
                </div>
                <div>
                    <label for="operadora" class="form-label">Operadora</label>
                    <select id="operadora" name="operadora" class="form-control">
                        <option value="">Todas</option>
                        @foreach ($carriers as $c)<option value="{{ $c }}" @selected(request('operadora') === $c)>{{ $c }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label for="setor" class="form-label">Setor</label>
                    <select id="setor" name="setor" class="form-control">
                        <option value="">Todos</option>
                        @foreach ($sectors as $s)<option value="{{ $s->id }}" @selected((string) request('setor') === (string) $s->id)>{{ $s->name }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label for="situacao" class="form-label">Situação</label>
                    <select id="situacao" name="situacao" class="form-control">
                        <option value="">Ativas e suspensas</option>
                        @foreach (PhoneLine::STATUSES as $key => [$label])<option value="{{ $key }}" @selected(request('situacao') === $key)>{{ $label }}</option>@endforeach
                    </select>
                </div>
                @if ($filtering)<a href="{{ route('phone-lines.index') }}" class="btn-secondary">Limpar</a>@endif
                <button class="btn-primary">Filtrar</button>
            </form>

            <div class="card overflow-hidden rounded-lg">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Número</th>
                                <th class="px-4 py-3">Operadora / plano</th>
                                <th class="px-4 py-3">Com quem está</th>
                                <th class="px-4 py-3">Situação</th>
                                <th class="px-4 py-3 text-right">Por mês</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($lines as $l)
                                <tr class="align-top hover:bg-gray-50">
                                    <td class="whitespace-nowrap px-4 py-3">
                                        <div class="font-medium tabular-nums text-gray-900">{{ $l->formattedNumber() }}</div>
                                        @if ($l->iccid)<div class="font-mono text-xs text-gray-400" title="Chip (ICCID)">chip {{ $l->iccid }}</div>@endif
                                    </td>
                                    <td class="px-4 py-3 text-gray-700">
                                        {{ $l->carrier ?? '—' }} <span class="text-xs text-gray-500">· {{ $l->typeLabel() }}</span>
                                        @if ($l->plan)<div class="text-xs text-gray-500">{{ $l->plan }}</div>@endif
                                    </td>
                                    <td class="px-4 py-3 text-gray-700">
                                        {{ $l->employee?->name ?? '—' }}
                                        <div class="text-xs text-gray-500">{{ collect([$l->sector?->name, $l->phone ? '📱 '.trim($l->phone->brand.' '.$l->phone->model) : null])->filter()->join(' · ') }}</div>
                                    </td>
                                    <td class="px-4 py-3"><span class="badge {{ $l->statusClasses() }}">{{ $l->statusLabel() }}</span></td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-gray-700">{{ $l->monthly_cost !== null ? $brl($l->monthly_cost) : '—' }}</td>
                                    <td class="px-4 py-3 text-right"><a href="{{ route('phone-lines.edit', $l) }}" class="link">Editar</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-4 py-12 text-center text-gray-500">
                                    {{ $filtering ? 'Nenhuma linha com esses filtros.' : 'Nenhuma linha cadastrada.' }}
                                    <a href="{{ route('phone-lines.create') }}" class="link">Cadastrar</a>
                                </td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div>{{ $lines->links() }}</div>
        </div>
    </div>
</x-app-layout>
