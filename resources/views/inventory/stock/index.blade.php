<x-inventory-layout title="Estoque" :action="route('stock.create')" action-label="+ Novo item">
    @if ($lowCount > 0)
        <a href="{{ route('stock.index', ['baixo' => 1]) }}" class="flex items-center gap-2 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 hover:bg-amber-100">
            ⚠️ {{ $lowCount }} {{ $lowCount === 1 ? 'item está' : 'itens estão' }} no estoque mínimo ou abaixo. Ver lista
        </a>
    @endif

    <form method="GET" class="card flex flex-wrap items-end gap-3 rounded-lg p-4">
        <div class="min-w-[14rem] grow">
            <label for="q" class="form-label">Buscar</label>
            <input id="q" name="q" type="search" value="{{ request('q') }}" placeholder="Nome ou categoria" class="form-control">
        </div>
        <label class="inline-flex items-center gap-2 pb-2 text-sm text-gray-700">
            <input type="checkbox" name="baixo" value="1" @checked(request()->boolean('baixo')) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
            Só estoque baixo
        </label>
        <button class="btn-primary">Filtrar</button>
        <x-export-links route="stock.export" class="ms-auto pb-2" />
    </form>

    <div class="card overflow-hidden rounded-lg">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-4 py-3">Item</th>
                        <th class="px-4 py-3">Categoria</th>
                        <th class="px-4 py-3">Local</th>
                        <th class="px-4 py-3 text-right">Saldo</th>
                        <th class="px-4 py-3 text-right">Mínimo</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($items as $item)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3"><a href="{{ route('stock.show', $item) }}" class="font-medium text-gray-900 hover:text-indigo-700">{{ $item->name }}</a></td>
                            <td class="px-4 py-3 text-gray-700">{{ $item->category ?? '—' }}</td>
                            <td class="px-4 py-3 text-gray-700">{{ $item->location ?? '—' }}</td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <span @class(['font-semibold', 'text-red-600' => $item->isLow(), 'text-gray-900' => ! $item->isLow()])>{{ $item->quantity }}</span>
                                <span class="text-gray-500">{{ $item->unit }}</span>
                            </td>
                            <td class="px-4 py-3 text-right text-gray-500">{{ $item->min_quantity }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-12 text-center text-gray-500">Nenhum item cadastrado.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div>{{ $items->links() }}</div>
</x-inventory-layout>
