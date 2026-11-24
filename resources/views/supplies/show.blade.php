@php
    use App\Models\SupplyItem;
    use App\Models\SupplyMovement;
@endphp

<x-app-layout>
    <x-slot name="title">{{ $item->name }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <a href="{{ route('supplies.index', ['setor' => $item->sector_id]) }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Estoques dos setores</a>
                <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $item->name }}</h2>
                <p class="mt-1 text-sm text-gray-500">{{ $item->sector->name }}{{ $item->category ? " · {$item->category}" : '' }}{{ $item->location ? " · {$item->location}" : '' }}</p>
            </div>
            <a href="{{ route('supplies.edit', $item) }}" class="btn-secondary">Editar</a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8">
            <div class="grid gap-4 sm:grid-cols-3">
                <div class="card rounded-lg p-5">
                    <div class="text-sm text-gray-500">Saldo</div>
                    <div @class(['mt-1 text-3xl font-semibold tabular-nums', 'text-red-600' => $item->isLow(), 'text-gray-900' => ! $item->isLow()])>{{ SupplyItem::fmt($item->quantity) }} <span class="text-base font-normal text-gray-500">{{ $item->unit }}</span></div>
                    @if ($item->isLow())<div class="text-xs text-red-600">no mínimo ou abaixo</div>@endif
                </div>
                <div class="card rounded-lg p-5">
                    <div class="text-sm text-gray-500">Mínimo</div>
                    <div class="mt-1 text-3xl font-semibold tabular-nums text-gray-900">{{ SupplyItem::fmt($item->min_quantity) }}</div>
                </div>
                <div class="card rounded-lg p-5">
                    <div class="text-sm text-gray-500">Aviso de estoque baixo vai para</div>
                    <div class="mt-1 font-semibold text-gray-900">{{ ($item->alertSector ?? $item->sector)->name }}</div>
                    <div class="text-xs text-gray-500">{{ $item->low_alerted_at ? 'avisado em '.$item->low_alerted_at->format('d/m H:i') : 'nenhum aviso pendente' }}</div>
                </div>
            </div>

            <form method="POST" action="{{ route('supplies.move', $item) }}" class="card flex flex-wrap items-end gap-3 rounded-lg p-4">
                @csrf
                <div>
                    <label for="type" class="form-label">Registrar</label>
                    <select id="type" name="type" class="form-control">
                        @foreach (SupplyMovement::TYPES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label for="quantity" class="form-label">Quantidade</label>
                    <input id="quantity" name="quantity" type="number" step="{{ $item->allowsFraction() ? '0.01' : '1' }}" min="0" required class="form-control w-32">
                </div>
                <div class="min-w-[12rem] grow">
                    <label for="reason" class="form-label">Observação</label>
                    <input id="reason" name="reason" maxlength="255" class="form-control" placeholder="Ex.: compra no mercado X / usado no evento">
                </div>
                <button class="btn-primary">Registrar</button>
                @if ($item->isLow())
                    <a href="{{ route('purchases.create', ['estoque' => [$item->id]]) }}" class="btn-secondary">🛒 Pedir compra</a>
                @endif
            </form>
            <x-input-error :messages="$errors->get('quantity')" />

            <div class="card overflow-hidden rounded-lg">
                <h3 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Movimentações</h3>
                <table class="min-w-full text-sm">
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($movements as $m)
                            <tr>
                                <td class="whitespace-nowrap px-5 py-2 text-gray-500">{{ $m->created_at->format('d/m/Y H:i') }}</td>
                                <td class="px-3 py-2">
                                    <span @class(['badge', 'bg-green-100 text-green-800' => $m->type === 'entrada', 'bg-gray-100 text-gray-700' => $m->type === 'saida', 'bg-sky-100 text-sky-800' => $m->type === 'ajuste'])>{{ SupplyMovement::TYPES[$m->type] ?? $m->type }}</span>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums">{{ $m->type === 'saida' ? '−' : ($m->type === 'entrada' ? '+' : '=') }}{{ SupplyItem::fmt($m->quantity) }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-gray-500">saldo {{ SupplyItem::fmt($m->balance) }}</td>
                                <td class="px-3 py-2 text-gray-700">{{ $m->reason }}</td>
                                <td class="px-5 py-2 text-right text-xs text-gray-500">{{ $m->user?->name }}</td>
                            </tr>
                        @empty
                            <tr><td class="px-5 py-8 text-center text-gray-500">Nenhuma movimentação ainda.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $movements->links() }}
        </div>
    </div>
</x-app-layout>
