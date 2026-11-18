@php $editing = $item->exists; @endphp

<x-inventory-layout :title="$editing ? 'Editar item' : 'Novo item de estoque'">
    <form method="POST" action="{{ $editing ? route('stock.update', $item) : route('stock.store') }}" class="card mx-auto max-w-2xl space-y-5 rounded-lg p-6">
        @csrf
        @if ($editing) @method('PUT') @endif

        <h3 class="text-lg font-semibold text-gray-800">{{ $editing ? 'Editar item' : 'Novo item de estoque' }}</h3>

        <div class="grid gap-5 sm:grid-cols-3">
            <div class="sm:col-span-2">
                <label for="name" class="form-label">Nome *</label>
                <input id="name" name="name" value="{{ old('name', $item->name) }}" required class="form-control" placeholder="Toner HP 26A">
                <x-input-error :messages="$errors->get('name')" class="mt-1" />
            </div>
            <div>
                <label for="unit" class="form-label">Unidade *</label>
                <input id="unit" name="unit" value="{{ old('unit', $item->unit ?? 'un') }}" required maxlength="10" class="form-control" placeholder="un, cx, m">
            </div>
            <div>
                <label for="category" class="form-label">Categoria</label>
                <input id="category" name="category" value="{{ old('category', $item->category) }}" class="form-control" placeholder="Impressão">
            </div>
            <div>
                <label for="location" class="form-label">Local</label>
                <input id="location" name="location" value="{{ old('location', $item->location) }}" class="form-control" placeholder="Almoxarifado TI">
            </div>
            <div>
                <label for="min_quantity" class="form-label">Estoque mínimo *</label>
                <input id="min_quantity" name="min_quantity" type="number" min="0" value="{{ old('min_quantity', $item->min_quantity ?? 0) }}" required class="form-control">
                <x-input-error :messages="$errors->get('min_quantity')" class="mt-1" />
            </div>
            @unless ($editing)
                <div>
                    <label for="initial_quantity" class="form-label">Saldo inicial</label>
                    <input id="initial_quantity" name="initial_quantity" type="number" min="0" value="{{ old('initial_quantity', 0) }}" class="form-control">
                    <x-input-error :messages="$errors->get('initial_quantity')" class="mt-1" />
                </div>
            @endunless
            <div class="sm:col-span-3">
                <label for="notes" class="form-label">Observações</label>
                <textarea id="notes" name="notes" rows="3" class="form-control">{{ old('notes', $item->notes) }}</textarea>
            </div>
        </div>

        @if ($editing)
            <p class="text-xs text-gray-500">O saldo não é editado aqui: use “Entrada” ou “Saída” na página do item, assim tudo fica registrado.</p>
        @endif

        <div class="flex justify-end gap-2 border-t border-gray-100 pt-5">
            <a href="{{ $editing ? route('stock.show', $item) : route('stock.index') }}" class="btn-secondary">Cancelar</a>
            <button type="submit" class="btn-primary">Salvar</button>
        </div>
    </form>
</x-inventory-layout>
