@php
    $editing = $item->exists;
@endphp

<x-app-layout>
    <x-slot name="title">{{ $editing ? $item->name : 'Novo item de estoque' }}</x-slot>
    <x-slot name="header">
        <a href="{{ route('supplies.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Estoques dos setores</a>
        <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $editing ? 'Editar item' : 'Novo item de estoque' }}</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ $editing ? route('supplies.update', $item) : route('supplies.store') }}" class="card space-y-5 rounded-lg p-6"
                  x-data="{ unit: @js(old('unit', array_key_exists((string) $item->unit, \App\Models\SupplyItem::UNITS) ? $item->unit : 'un')), fractional: @js(collect(\App\Models\SupplyItem::UNITS)->filter(fn ($u) => $u[1])->keys()->values()),
                            get step() { return this.fractional.includes(this.unit) ? '0.01' : '1'; } }">
                @csrf
                @if ($editing) @method('PUT') @endif

                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="name" class="form-label">Produto *</label>
                        <input id="name" name="name" required maxlength="255" value="{{ old('name', $item->name) }}" placeholder="Ex.: Detergente neutro 500 ml" class="form-control">
                        <x-input-error :messages="$errors->get('name')" class="mt-1" />
                    </div>
                    <div>
                        <label for="sector_id" class="form-label">Estoque do setor *</label>
                        <select id="sector_id" name="sector_id" required class="form-control">
                            @foreach ($ownSectors as $s)
                                <option value="{{ $s->id }}" @selected((string) old('sector_id', $item->sector_id) === (string) $s->id)>{{ $s->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="category" class="form-label">Categoria</label>
                        <input id="category" name="category" list="categorias" maxlength="100" value="{{ old('category', $item->category) }}" placeholder="Limpeza, Copa, Descartáveis…" class="form-control">
                        <datalist id="categorias">@foreach ($categories as $c)<option value="{{ $c }}">@endforeach</datalist>
                    </div>
                    <div>
                        <label for="unit" class="form-label">Unidade *</label>
                        <select id="unit" name="unit" required x-model="unit" class="form-control">
                            @foreach (\App\Models\SupplyItem::UNITS as $key => [$label])
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('unit')" class="mt-1" />
                    </div>
                    <div>
                        <label for="min_quantity" class="form-label">Estoque mínimo (avisa ao chegar aqui) *</label>
                        <input id="min_quantity" name="min_quantity" type="number" :step="step" min="0" required value="{{ old('min_quantity', \App\Models\SupplyItem::plain($item->min_quantity)) }}" class="form-control">
                        <x-input-error :messages="$errors->get('min_quantity')" class="mt-1" />
                    </div>
                    <div class="sm:col-span-2">
                        <label for="alert_sector_id" class="form-label">Avisar por e-mail o setor</label>
                        <select id="alert_sector_id" name="alert_sector_id" class="form-control">
                            <option value="">O próprio setor do estoque</option>
                            @foreach ($sectors as $s)
                                <option value="{{ $s->id }}" @selected((string) old('alert_sector_id', $item->alert_sector_id) === (string) $s->id)>{{ $s->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-gray-500">Quem compra ou repõe (ex.: Compras ou Administrativo). Todas as pessoas desse setor recebem o aviso.</p>
                    </div>
                    @unless ($editing)
                        <div>
                            <label for="initial_quantity" class="form-label">Quantidade que tem hoje</label>
                            <input id="initial_quantity" name="initial_quantity" type="number" :step="step" min="0" value="{{ old('initial_quantity') }}" class="form-control">
                            <x-input-error :messages="$errors->get('initial_quantity')" class="mt-1" />
                        </div>
                    @endunless
                    <div @class(['sm:col-span-2' => $editing])>
                        <label for="location" class="form-label">Onde fica</label>
                        <input id="location" name="location" maxlength="255" value="{{ old('location', $item->location) }}" placeholder="Ex.: armário da copa" class="form-control">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="notes" class="form-label">Observações</label>
                        <input id="notes" name="notes" maxlength="1000" value="{{ old('notes', $item->notes) }}" placeholder="Marca preferida, fornecedor…" class="form-control">
                    </div>
                    @if ($editing)
                        <label class="inline-flex items-center gap-2 text-sm text-gray-700 sm:col-span-2">
                            <input type="checkbox" name="active" value="1" @checked(old('active', $item->active)) class="rounded border-gray-300 text-indigo-600"> Ativo (desmarque se deixou de usar)
                        </label>
                    @endif
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-100 pt-5">
                    <a href="{{ $editing ? route('supplies.show', $item) : route('supplies.index') }}" class="btn-secondary">Cancelar</a>
                    <button class="btn-primary">Salvar</button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
