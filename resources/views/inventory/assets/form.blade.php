@php use App\Enums\AssetStatus; use App\Enums\AssetType; $editing = $asset->exists; @endphp

<x-inventory-layout :title="$editing ? 'Editar ativo' : 'Novo ativo'">
    <form method="POST" action="{{ $editing ? route('assets.update', $asset) : route('assets.store') }}" class="card mx-auto max-w-3xl space-y-6 rounded-lg p-6">
        @csrf
        @if ($editing) @method('PUT') @endif

        <h3 class="text-lg font-semibold text-gray-800">{{ $editing ? "Editar ativo {$asset->tag}" : 'Novo ativo' }}</h3>

        <div class="grid gap-5 sm:grid-cols-3">
            <div>
                <label for="tag" class="form-label">Nº de patrimônio *</label>
                <input id="tag" name="tag" value="{{ old('tag', $asset->tag) }}" required class="form-control font-mono" placeholder="PAT-0001">
                <x-input-error :messages="$errors->get('tag')" class="mt-1" />
            </div>
            <div class="sm:col-span-2">
                <label for="name" class="form-label">Descrição *</label>
                <input id="name" name="name" value="{{ old('name', $asset->name) }}" required class="form-control" placeholder="Notebook Dell Latitude 5440">
                <x-input-error :messages="$errors->get('name')" class="mt-1" />
            </div>

            <div>
                <label for="type" class="form-label">Tipo *</label>
                <select id="type" name="type" class="form-control">
                    @foreach (AssetType::cases() as $t)
                        <option value="{{ $t->value }}" @selected(old('type', $asset->type?->value) === $t->value)>{{ $t->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="brand" class="form-label">Marca</label>
                <input id="brand" name="brand" value="{{ old('brand', $asset->brand) }}" class="form-control">
            </div>
            <div>
                <label for="model" class="form-label">Modelo</label>
                <input id="model" name="model" value="{{ old('model', $asset->model) }}" class="form-control">
            </div>

            <div class="sm:col-span-3">
                <label for="serial_number" class="form-label">Nº de série / chave</label>
                <input id="serial_number" name="serial_number" value="{{ old('serial_number', $asset->serial_number) }}" class="form-control font-mono">
            </div>
        </div>

        <fieldset class="grid gap-5 border-t border-gray-100 pt-5 sm:grid-cols-3">
            <legend class="sr-only">Situação e responsável</legend>
            <div>
                <label for="status" class="form-label">Situação *</label>
                <select id="status" name="status" class="form-control">
                    @foreach (AssetStatus::cases() as $s)
                        <option value="{{ $s->value }}" @selected(old('status', $asset->status?->value) === $s->value)>{{ $s->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="employee_id" class="form-label">Responsável</label>
                <select id="employee_id" name="employee_id" class="form-control">
                    <option value="">Ninguém</option>
                    @foreach ($employees as $e)
                        <option value="{{ $e->id }}" @selected((string) old('employee_id', $asset->employee_id) === (string) $e->id)>{{ $e->name }}{{ $e->department ? " — {$e->department}" : '' }}</option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-gray-500">Ignorado se a situação for “Em estoque” ou “Baixado”.</p>
            </div>
            <div>
                <label for="location" class="form-label">Local</label>
                <input id="location" name="location" value="{{ old('location', $asset->location) }}" class="form-control" placeholder="Sala 12 / Filial Centro">
            </div>
        </fieldset>

        <fieldset class="grid gap-5 border-t border-gray-100 pt-5 sm:grid-cols-3">
            <legend class="sr-only">Compra e garantia</legend>
            <div>
                <label for="purchase_date" class="form-label">Data de compra</label>
                <input id="purchase_date" name="purchase_date" type="date" max="9999-12-31" value="{{ old('purchase_date', $asset->purchase_date?->format('Y-m-d')) }}" class="form-control">
                <x-input-error :messages="$errors->get('purchase_date')" class="mt-1" />
            </div>
            <div>
                <label for="purchase_value" class="form-label">Valor (R$)</label>
                <input id="purchase_value" name="purchase_value" type="number" step="0.01" min="0" value="{{ old('purchase_value', $asset->purchase_value) }}" class="form-control">
                <x-input-error :messages="$errors->get('purchase_value')" class="mt-1" />
            </div>
            <div>
                <label for="warranty_until" class="form-label">Garantia até</label>
                <input id="warranty_until" name="warranty_until" type="date" max="9999-12-31" value="{{ old('warranty_until', $asset->warranty_until?->format('Y-m-d')) }}" class="form-control">
                <x-input-error :messages="$errors->get('warranty_until')" class="mt-1" />
            </div>
        </fieldset>

        <div class="grid gap-5 border-t border-gray-100 pt-5 sm:grid-cols-2">
            <div>
                <label for="specs" class="form-label">Configuração</label>
                <textarea id="specs" name="specs" rows="4" class="form-control font-mono text-xs" placeholder="i5-1345U / 16 GB / SSD 512 GB / Windows 11 Pro">{{ old('specs', $asset->specs) }}</textarea>
            </div>
            <div>
                <label for="notes" class="form-label">Observações</label>
                <textarea id="notes" name="notes" rows="4" class="form-control">{{ old('notes', $asset->notes) }}</textarea>
            </div>
        </div>

        <div class="flex justify-end gap-2 border-t border-gray-100 pt-5">
            <a href="{{ $editing ? route('assets.show', $asset) : route('assets.index') }}" class="btn-secondary">Cancelar</a>
            <button type="submit" class="btn-primary">Salvar</button>
        </div>
    </form>
</x-inventory-layout>
