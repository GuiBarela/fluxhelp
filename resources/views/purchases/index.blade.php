@php
    use App\Models\PurchaseRequest;

    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $stageColors = [
        'diretoria' => 'border-yellow-300',
        'compras' => 'border-indigo-300',
        'entrega' => 'border-amber-300',
        'solicitante' => 'border-orange-300',
    ];
    $filtering = request()->hasAny(['q', 'etapa', 'situacao', 'setor', 'ver', 'encerradas']);
@endphp

<x-app-layout>
    <x-slot name="title">Solicitações de compra</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Solicitações de compra</h2>
                <p class="mt-1 text-sm text-gray-500">Peça a compra, o diretor do setor aprova e o setor de Compras informa cada etapa até a entrega.</p>
            </div>
            <a href="{{ route('purchases.create') }}" class="btn-primary">+ Solicitar compra</a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8">
            @if ($toDecide > 0)
                <a href="{{ route('purchases.index', ['ver' => 'decidir']) }}" class="flex items-center justify-between gap-3 rounded-lg border border-yellow-300 bg-yellow-50 px-4 py-3 text-sm text-yellow-900 hover:bg-yellow-100">
                    <span>✋ <b>{{ $toDecide }}</b> {{ $toDecide === 1 ? 'solicitação aguarda' : 'solicitações aguardam' }} a sua aprovação.</span>
                    <span class="font-medium">Ver e decidir &rarr;</span>
                </a>
            @endif

            {{-- Onde estão paradas --}}
            <div>
                <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Onde estão paradas agora</h3>
                <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                    @foreach ($stages as $key => $s)
                        <a href="{{ route('purchases.index', ['etapa' => $key]) }}"
                           @class(['card block rounded-lg border-l-4 p-4 transition hover:shadow-md', $stageColors[$key], 'ring-2 ring-indigo-400' => request('etapa') === $key])>
                            <div class="text-sm text-gray-500">{{ $s['label'] }}</div>
                            <div class="mt-1 flex items-baseline gap-2">
                                <span class="text-2xl font-semibold tabular-nums {{ $s['count'] ? 'text-gray-900' : 'text-gray-400' }}">{{ $s['count'] }}</span>
                                @if ($s['count'])<span class="text-xs text-gray-500 tabular-nums">{{ $brl($s['amount']) }}</span>@endif
                            </div>
                            <div class="mt-1 text-xs">
                                @if ($s['stalled'])
                                    <span class="font-medium text-red-600">{{ $s['stalled'] }} parada(s) há {{ $key === 'entrega' ? 'mais que o previsto' : $s['limit'].'+ dias' }}</span>
                                @elseif ($s['count'])
                                    <span class="text-gray-500">mais antiga: {{ $s['oldest'] }} dia(s)</span>
                                @else
                                    <span class="text-gray-400">nada aqui</span>
                                @endif
                            </div>
                        </a>
                    @endforeach
                </div>
            </div>

            <form method="GET" class="card flex flex-wrap items-end gap-3 rounded-lg p-4">
                <div class="min-w-[12rem] grow">
                    <label for="q" class="form-label">Buscar</label>
                    <input id="q" name="q" type="search" value="{{ request('q') }}" placeholder="Nº, o que comprar, fornecedor, pedido/NF" class="form-control">
                </div>
                <div>
                    <label for="etapa" class="form-label">Está com</label>
                    <select id="etapa" name="etapa" class="form-control">
                        <option value="">Qualquer um</option>
                        @foreach (PurchaseRequest::STAGES as $key => [$label])
                            <option value="{{ $key }}" @selected(request('etapa') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="situacao" class="form-label">Situação</label>
                    <select id="situacao" name="situacao" class="form-control">
                        <option value="">Todas em aberto</option>
                        @foreach (PurchaseRequest::STATUSES as $key => [$label])
                            <option value="{{ $key }}" @selected(request('situacao') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="setor" class="form-label">Setor que pediu</label>
                    <select id="setor" name="setor" class="form-control">
                        <option value="">Todos</option>
                        @foreach ($sectors as $sector)
                            <option value="{{ $sector->id }}" @selected((string) request('setor') === (string) $sector->id)>{{ $sector->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="ver" class="form-label">Mostrar</label>
                    <select id="ver" name="ver" class="form-control">
                        <option value="">{{ $seesAll ? 'Todas' : 'Todas que posso ver' }}</option>
                        <option value="minhas" @selected(request('ver') === 'minhas')>Que eu pedi</option>
                        <option value="decidir" @selected(request('ver') === 'decidir')>Aguardando minha aprovação</option>
                    </select>
                </div>
                <label class="inline-flex items-center gap-2 pb-2 text-sm text-gray-700">
                    <input type="checkbox" name="encerradas" value="1" @checked(request()->boolean('encerradas')) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    Incluir encerradas
                </label>
                <button class="btn-primary">Filtrar</button>
                @if ($filtering)
                    <a href="{{ route('purchases.index') }}" class="btn-secondary">Limpar</a>
                @endif
            </form>

            <div class="card overflow-hidden rounded-lg">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Solicitação</th>
                                <th class="px-4 py-3">Situação</th>
                                <th class="px-4 py-3">Está com</th>
                                <th class="px-4 py-3 text-right">Parada há</th>
                                <th class="px-4 py-3 text-right">Valor</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($requests as $p)
                                <tr class="align-top hover:bg-gray-50">
                                    <td class="px-4 py-3">
                                        <a href="{{ route('purchases.show', $p) }}" class="font-medium text-gray-900 hover:text-indigo-700">
                                            <span class="text-gray-400">{{ $p->number }}</span> {{ $p->title }}
                                        </a>
                                        <div class="text-xs text-gray-500">
                                            {{ $p->requester?->name ?? '—' }}{{ $p->sector ? " · {$p->sector->name}" : '' }} · {{ $p->items_count }} item(ns) · pedida em {{ $p->created_at->format('d/m/Y') }}
                                        </div>
                                        @if ($p->urgency !== 'normal' || $p->needed_by)
                                            <div class="mt-1 flex flex-wrap gap-1">
                                                @if ($p->urgency !== 'normal')<span class="badge {{ $p->urgencyClasses() }}">{{ $p->urgencyLabel() }}</span>@endif
                                                @if ($p->needed_by)<span @class(['badge', 'bg-red-100 text-red-800' => ! $p->isFinished() && $p->needed_by->lt(today()), 'bg-gray-100 text-gray-700' => $p->isFinished() || ! $p->needed_by->lt(today())])>precisa até {{ $p->needed_by->format('d/m') }}</span>@endif
                                            </div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3"><span class="badge {{ $p->badgeClasses() }}">{{ $p->statusLabel() }}</span></td>
                                    <td class="px-4 py-3 text-gray-700">
                                        {{ $p->holderLabel() }}
                                        @if ($p->status === 'aguardando_entrega' && $p->expected_delivery)
                                            <div class="text-xs {{ $p->expected_delivery->lt(today()) ? 'font-medium text-red-600' : 'text-gray-500' }}">previsão {{ $p->expected_delivery->format('d/m/Y') }}</div>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">
                                        @if ($p->isFinished())
                                            <span class="text-gray-400">—</span>
                                        @else
                                            <span @class(['font-semibold text-red-600' => $p->isStalled(), 'text-gray-700' => ! $p->isStalled()])>
                                                {{ $p->daysInStatus() === 0 ? 'hoje' : $p->daysInStatus().' dia(s)' }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-gray-700">
                                        {{ $brl($p->amount()) }}
                                        @if ($p->final_total === null && (float) $p->estimated_total > 0)<div class="text-xs text-gray-400">estimado</div>@endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-4 py-12 text-center text-gray-500">
                                    {{ $filtering ? 'Nenhuma solicitação com esses filtros.' : 'Nenhuma solicitação em aberto.' }}
                                    <a href="{{ route('purchases.create') }}" class="link">Solicitar uma compra</a>
                                </td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            {{ $requests->links() }}

            {{-- Por setor que pediu --}}
            @if ($bySector->isNotEmpty())
                <div class="card overflow-hidden rounded-lg">
                    <div class="border-b border-gray-100 px-4 py-3">
                        <h3 class="font-semibold text-gray-800">Em aberto por setor que pediu</h3>
                        <p class="text-xs text-gray-500">Quantas solicitações de cada setor estão em cada etapa.</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead class="bg-gray-50 text-xs font-semibold uppercase tracking-wide text-gray-500">
                                <tr>
                                    <th class="px-4 py-2 text-left">Setor</th>
                                    @foreach (PurchaseRequest::STAGES as [$label])
                                        <th class="px-4 py-2 text-right">{{ $label }}</th>
                                    @endforeach
                                    <th class="px-4 py-2 text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($bySector as $name => $row)
                                    <tr>
                                        <td class="px-4 py-2 text-gray-800">{{ $name }}</td>
                                        @foreach (array_keys(PurchaseRequest::STAGES) as $key)
                                            <td class="px-4 py-2 text-right tabular-nums {{ $row[$key] ? 'text-gray-900' : 'text-gray-300' }}">{{ $row[$key] }}</td>
                                        @endforeach
                                        <td class="px-4 py-2 text-right font-semibold tabular-nums">{{ $row['total'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            <p class="text-xs text-gray-500">
                Em vermelho: parada há mais que o normal para a etapa
                (Diretoria {{ PurchaseRequest::STAGES['diretoria'][1] }} dias, Compras {{ PurchaseRequest::STAGES['compras'][1] }} dias, ajuste {{ PurchaseRequest::STAGES['solicitante'][1] }} dias)
                ou entrega com a previsão vencida.
            </p>
        </div>
    </div>
</x-app-layout>
