@php
    use App\Models\SupplyItem;
@endphp

<x-app-layout>
    <x-slot name="title">Estoques dos setores</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Estoques dos setores</h2>
                <p class="mt-1 text-sm text-gray-500">Produtos de limpeza, cozinha e outros. Registre as entradas e saídas: ao chegar no mínimo, o setor responsável recebe um e-mail.</p>
            </div>
            <a href="{{ route('supplies.create', request('setor') ? ['setor' => request('setor')] : []) }}" class="btn-primary">+ Novo item</a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8">
            @if ($low->isNotEmpty())
                <div class="rounded-lg border border-red-200 bg-red-50 p-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="text-sm text-red-900">
                            <b>{{ $low->count() }} item(ns) no mínimo ou abaixo:</b>
                            {{ $low->map(fn ($i) => $i->name.' ('.SupplyItem::fmt($i->quantity).' '.$i->unit.')')->join(', ') }}
                        </div>
                        <div class="flex gap-2">
                            <a href="{{ route('supplies.index', array_filter(['setor' => request('setor'), 'baixo' => 1])) }}" class="btn-secondary text-sm">Ver só esses</a>
                            @foreach ($low->groupBy('sector_id') as $sectorId => $items)
                                <a href="{{ route('purchases.create', ['estoque' => $items->pluck('id')->all()]) }}" class="btn-primary text-sm">🛒 Pedir compra{{ $low->pluck('sector_id')->unique()->count() > 1 ? ' — '.$items->first()->sector->name : '' }}</a>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif

            <form method="GET" class="card flex flex-wrap items-end gap-3 rounded-lg p-4">
                <div class="min-w-[12rem] grow">
                    <label for="q" class="form-label">Buscar</label>
                    <input id="q" name="q" type="search" value="{{ request('q') }}" placeholder="Produto ou categoria" class="form-control">
                </div>
                @if ($all && $sectors->isNotEmpty())
                    <div>
                        <label for="setor" class="form-label">Setor</label>
                        <select id="setor" name="setor" class="form-control">
                            <option value="">Todos</option>
                            @foreach ($sectors as $s)
                                <option value="{{ $s->id }}" @selected((string) request('setor') === (string) $s->id)>{{ $s->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <label class="inline-flex items-center gap-2 pb-2 text-sm text-gray-700">
                    <input type="checkbox" name="baixo" value="1" @checked(request()->boolean('baixo')) class="rounded border-gray-300 text-indigo-600"> Só estoque baixo
                </label>
                <label class="inline-flex items-center gap-2 pb-2 text-sm text-gray-700">
                    <input type="checkbox" name="inativos" value="1" @checked(request()->boolean('inativos')) class="rounded border-gray-300 text-indigo-600"> Incluir desativados
                </label>
                <button class="btn-primary">Filtrar</button>
            </form>

            @forelse ($groups as $sector => $items)
                <section class="card overflow-hidden rounded-lg">
                    <h3 class="border-b border-gray-100 bg-gray-50 px-5 py-2 font-semibold text-gray-800">{{ $sector }}</h3>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead class="text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                                <tr>
                                    <th class="px-5 py-2">Produto</th>
                                    <th class="px-3 py-2 text-right">Saldo</th>
                                    <th class="px-3 py-2 text-right">Mínimo</th>
                                    <th class="px-3 py-2">Registrar</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($items as $item)
                                    <tr @class(['align-middle', 'bg-red-50/60' => $item->isLow(), 'opacity-60' => ! $item->active])>
                                        <td class="px-5 py-2">
                                            <a href="{{ route('supplies.show', $item) }}" class="font-medium text-gray-900 hover:text-indigo-700">{{ $item->name }}</a>
                                            <div class="text-xs text-gray-500">{{ collect([$item->category, $item->location])->filter()->join(' · ') }}</div>
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums">
                                            <span @class(['text-lg font-semibold', 'text-red-600' => $item->isLow(), 'text-gray-900' => ! $item->isLow()])>{{ SupplyItem::fmt($item->quantity) }}</span>
                                            <span class="text-xs text-gray-500">{{ $item->unit }}</span>
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-gray-500">{{ SupplyItem::fmt($item->min_quantity) }}</td>
                                        <td class="px-3 py-2">
                                            <form method="POST" action="{{ route('supplies.move', $item) }}" class="flex flex-wrap items-center gap-1.5" x-data="{ type: 'saida' }">
                                                @csrf
                                                <select name="type" x-model="type" class="form-control w-28 py-1 text-xs" aria-label="Tipo de movimento">
                                                    <option value="saida">Saída</option>
                                                    <option value="entrada">Entrada</option>
                                                    <option value="ajuste">Contagem</option>
                                                </select>
                                                <input type="number" name="quantity" step="{{ $item->allowsFraction() ? '0.01' : '1' }}" min="0" required class="form-control w-20 py-1 text-xs tabular-nums"
                                                       :placeholder="type === 'ajuste' ? 'saldo' : 'qtd.'" aria-label="Quantidade">
                                                <button class="btn-secondary px-2.5 py-1 text-xs">OK</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @empty
                <div class="card rounded-lg p-12 text-center text-sm text-gray-500">
                    Nenhum item {{ request()->hasAny(['q', 'baixo']) ? 'com esses filtros' : 'cadastrado' }}.
                    <a href="{{ route('supplies.create') }}" class="link">Cadastrar o primeiro</a>
                </div>
            @endforelse
            <x-input-error :messages="$errors->get('quantity')" />

            <p class="text-xs text-gray-500">
                <b>Saída</b>: o que foi usado. <b>Entrada</b>: o que chegou. <b>Contagem</b>: informe o saldo real depois de contar a prateleira (corrige diferenças).
                O aviso de estoque baixo vai uma vez por e-mail para o setor escolhido no item e volta a valer depois que o produto é reposto.
            </p>
        </div>
    </div>
</x-app-layout>
