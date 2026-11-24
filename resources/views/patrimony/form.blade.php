@php
    use App\Models\CompanyAsset;
    $editing = $asset->exists;
@endphp

<x-app-layout>
    <x-slot name="title">{{ $editing ? $asset->tag : 'Novo bem' }}</x-slot>
    <x-slot name="header">
        <a href="{{ $editing ? route('patrimony.show', $asset) : route('patrimony.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; {{ $editing ? $asset->tag : 'Patrimônio' }}</a>
        <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $editing ? 'Editar bem' : 'Novo bem' }}</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ $editing ? route('patrimony.update', $asset) : route('patrimony.store') }}" class="card space-y-5 rounded-lg p-6">
                @csrf
                @if ($editing) @method('PUT') @endif

                <div class="grid gap-5 sm:grid-cols-3">
                    <div>
                        <label for="tag" class="form-label">Etiqueta *</label>
                        <input id="tag" name="tag" required maxlength="50" value="{{ old('tag', $asset->tag) }}" class="form-control">
                        <x-input-error :messages="$errors->get('tag')" class="mt-1" />
                    </div>
                    <div class="sm:col-span-2">
                        <label for="name" class="form-label">Nome *</label>
                        <input id="name" name="name" required maxlength="255" value="{{ old('name', $asset->name) }}" placeholder="Ex.: Geladeira da copa" class="form-control">
                        <x-input-error :messages="$errors->get('name')" class="mt-1" />
                    </div>
                    <div class="sm:col-span-2">
                        <label for="category" class="form-label">Categoria *</label>
                        <select id="category" name="category" class="form-control">
                            @foreach (CompanyAsset::CATEGORIES as $key => $label)
                                <option value="{{ $key }}" @selected(old('category', $asset->category) === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="status" class="form-label">Situação *</label>
                        <select id="status" name="status" class="form-control">
                            @foreach (CompanyAsset::STATUSES as $key => [$label])
                                <option value="{{ $key }}" @selected(old('status', $asset->status) === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="location" class="form-label">Local</label>
                        <input id="location" name="location" list="locais" maxlength="255" value="{{ old('location', $asset->location) }}" placeholder="Ex.: Copa — térreo" class="form-control">
                        <datalist id="locais">@foreach ($locations as $l)<option value="{{ $l }}">@endforeach</datalist>
                    </div>
                    <div>
                        <label for="sector_id" class="form-label">Setor</label>
                        <select id="sector_id" name="sector_id" class="form-control">
                            <option value="">Uso comum</option>
                            @foreach ($sectors as $s)
                                <option value="{{ $s->id }}" @selected((string) old('sector_id', $asset->sector_id) === (string) $s->id)>{{ $s->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="employee_id" class="form-label">Responsável</label>
                        <select id="employee_id" name="employee_id" class="form-control">
                            <option value="">Ninguém</option>
                            @foreach ($employees as $e)
                                <option value="{{ $e->id }}" @selected((string) old('employee_id', $asset->employee_id) === (string) $e->id)>{{ $e->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="brand" class="form-label">Marca</label>
                        <input id="brand" name="brand" maxlength="100" value="{{ old('brand', $asset->brand) }}" class="form-control">
                    </div>
                    <div>
                        <label for="model" class="form-label">Modelo</label>
                        <input id="model" name="model" maxlength="100" value="{{ old('model', $asset->model) }}" class="form-control">
                    </div>
                    <div>
                        <label for="serial_number" class="form-label">Nº de série</label>
                        <input id="serial_number" name="serial_number" maxlength="100" value="{{ old('serial_number', $asset->serial_number) }}" class="form-control">
                    </div>
                    <div>
                        <label for="purchase_date" class="form-label">Data da compra</label>
                        <input id="purchase_date" name="purchase_date" type="date" value="{{ old('purchase_date', $asset->purchase_date?->format('Y-m-d')) }}" class="form-control">
                    </div>
                    <div>
                        <label for="purchase_value" class="form-label">Valor (R$)</label>
                        <input id="purchase_value" name="purchase_value" type="number" step="0.01" min="0" value="{{ old('purchase_value', $asset->purchase_value) }}" class="form-control">
                    </div>
                    <div>
                        <label for="warranty_until" class="form-label">Garantia até</label>
                        <input id="warranty_until" name="warranty_until" type="date" value="{{ old('warranty_until', $asset->warranty_until?->format('Y-m-d')) }}" class="form-control">
                    </div>
                    <div class="sm:col-span-3">
                        <label for="notes" class="form-label">Observações</label>
                        <textarea id="notes" name="notes" rows="2" maxlength="5000" class="form-control">{{ old('notes', $asset->notes) }}</textarea>
                    </div>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-100 pt-5">
                    <a href="{{ $editing ? route('patrimony.show', $asset) : route('patrimony.index') }}" class="btn-secondary">Cancelar</a>
                    <button class="btn-primary">Salvar</button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
