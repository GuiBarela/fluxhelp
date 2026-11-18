<x-inventory-layout :title="$item->name">
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card rounded-lg p-6">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h3 class="text-xl font-semibold text-gray-900">{{ $item->name }}</h3>
                        <p class="text-sm text-gray-500">{{ collect([$item->category, $item->location])->filter()->join(' · ') ?: 'Sem categoria' }}</p>
                    </div>
                    <a href="{{ route('stock.edit', $item) }}" class="btn-secondary">Editar</a>
                </div>
                <div class="mt-4 flex items-baseline gap-2">
                    <span @class(['text-4xl font-semibold', 'text-red-600' => $item->isLow(), 'text-gray-900' => ! $item->isLow()])>{{ $item->quantity }}</span>
                    <span class="text-gray-500">{{ $item->unit }} em estoque · mínimo {{ $item->min_quantity }}</span>
                </div>
                @if ($item->isLow())
                    <p class="mt-2 text-sm font-medium text-red-600">Estoque no mínimo: providencie reposição.</p>
                @endif
                @if ($item->notes)
                    <p class="mt-4 text-sm text-gray-700">{!! nl2br(e($item->notes)) !!}</p>
                @endif
            </section>

            <section class="card overflow-hidden rounded-lg">
                <h3 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Movimentações</h3>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-100 text-sm">
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($movements as $m)
                                <tr>
                                    <td class="px-5 py-3 whitespace-nowrap text-gray-500">{{ $m->created_at->format('d/m/Y H:i') }}</td>
                                    <td class="px-5 py-3 whitespace-nowrap font-semibold {{ $m->type === 'entrada' ? 'text-green-700' : 'text-red-700' }}">
                                        {{ $m->type === 'entrada' ? '+' : '−' }}{{ $m->quantity }} {{ $item->unit }}
                                    </td>
                                    <td class="px-5 py-3 text-gray-700">
                                        {{ $m->reason ?? ($m->type === 'entrada' ? 'Entrada' : 'Saída') }}
                                        @if ($m->employee)<span class="text-gray-500">→ {{ $m->employee->name }}</span>@endif
                                    </td>
                                    <td class="px-5 py-3 whitespace-nowrap text-right text-gray-500">{{ $m->user?->name }}</td>
                                </tr>
                            @empty
                                <tr><td class="px-5 py-8 text-center text-gray-500">Nenhuma movimentação.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="px-5 py-3">{{ $movements->links() }}</div>
            </section>
        </div>

        <form method="POST" action="{{ route('stock.move', $item) }}" class="card h-fit space-y-4 rounded-lg p-5" x-data="{ type: '{{ old('type', 'saida') }}' }">
            @csrf
            <h3 class="font-semibold text-gray-800">Registrar movimentação</h3>

            <div class="grid grid-cols-2 gap-2">
                <label class="cursor-pointer rounded-md border px-3 py-2 text-center text-sm font-medium" :class="type === 'entrada' ? 'border-green-500 bg-green-50 text-green-700' : 'border-gray-300 text-gray-600'">
                    <input type="radio" name="type" value="entrada" x-model="type" class="sr-only"> + Entrada
                </label>
                <label class="cursor-pointer rounded-md border px-3 py-2 text-center text-sm font-medium" :class="type === 'saida' ? 'border-red-500 bg-red-50 text-red-700' : 'border-gray-300 text-gray-600'">
                    <input type="radio" name="type" value="saida" x-model="type" class="sr-only"> − Saída
                </label>
            </div>

            <div>
                <label for="quantity" class="form-label">Quantidade ({{ $item->unit }})</label>
                <input id="quantity" name="quantity" type="number" min="1" value="{{ old('quantity', 1) }}" required class="form-control">
                <x-input-error :messages="$errors->get('quantity')" class="mt-1" />
            </div>

            <div x-show="type === 'saida'">
                <label for="employee_id" class="form-label">Entregue para</label>
                <select id="employee_id" name="employee_id" class="form-control">
                    <option value="">—</option>
                    @foreach ($employees as $e)
                        <option value="{{ $e->id }}" @selected((string) old('employee_id') === (string) $e->id)>{{ $e->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="reason" class="form-label">Motivo / observação</label>
                <input id="reason" name="reason" value="{{ old('reason') }}" class="form-control" :placeholder="type === 'entrada' ? 'NF 1234 / compra' : 'Chamado #00042'">
            </div>

            <button type="submit" class="btn-primary w-full">Registrar</button>
        </form>
    </div>
</x-inventory-layout>
