@php use App\Models\License; $editing = $license->exists; @endphp

<x-inventory-layout :title="$editing ? 'Editar licença' : 'Nova licença'">
    <form method="POST" action="{{ $editing ? route('licenses.update', $license) : route('licenses.store') }}" class="card mx-auto max-w-3xl space-y-5 rounded-lg p-6">
        @csrf
        @if ($editing) @method('PUT') @endif

        <h3 class="text-lg font-semibold text-gray-800">{{ $editing ? "Editar {$license->name}" : 'Nova licença' }}</h3>

        <div class="grid gap-5 sm:grid-cols-6">
            <div class="sm:col-span-4">
                <label for="name" class="form-label">Nome *</label>
                <input id="name" name="name" value="{{ old('name', $license->name) }}" required maxlength="255" class="form-control" placeholder="Microsoft 365 Business Standard">
                <x-input-error :messages="$errors->get('name')" class="mt-1" />
            </div>
            <div class="sm:col-span-2">
                <label for="kind" class="form-label">Tipo *</label>
                <select id="kind" name="kind" class="form-control">
                    @foreach (License::KINDS as $value => $label)
                        <option value="{{ $value }}" @selected(old('kind', $license->kind) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-3">
                <label for="vendor" class="form-label">Fabricante / revenda</label>
                <input id="vendor" name="vendor" value="{{ old('vendor', $license->vendor) }}" maxlength="255" class="form-control" placeholder="Microsoft">
            </div>
            <div class="sm:col-span-3">
                <label for="seats" class="form-label">Quantidade de vagas</label>
                <input id="seats" name="seats" type="number" min="1" value="{{ old('seats', $license->seats) }}" class="form-control" placeholder="Vazio = ilimitada">
                <x-input-error :messages="$errors->get('seats')" class="mt-1" />
            </div>
            <div class="sm:col-span-3">
                <label for="cost" class="form-label">Valor (R$)</label>
                <input id="cost" name="cost" type="number" step="0.01" min="0" value="{{ old('cost', $license->cost) }}" class="form-control">
                <x-input-error :messages="$errors->get('cost')" class="mt-1" />
            </div>
            <div class="sm:col-span-3">
                <label for="billing" class="form-label">Cobrança</label>
                <select id="billing" name="billing" class="form-control">
                    <option value="">—</option>
                    @foreach (License::BILLING as $value => $label)
                        <option value="{{ $value }}" @selected(old('billing', $license->billing) === $value)>{{ ucfirst($label) }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('billing')" class="mt-1" />
            </div>
            <div class="sm:col-span-3">
                <label for="purchased_at" class="form-label">Compra</label>
                <input id="purchased_at" name="purchased_at" type="date" max="9999-12-31" value="{{ old('purchased_at', $license->purchased_at?->format('Y-m-d')) }}" class="form-control">
            </div>
            <div class="sm:col-span-3">
                <label for="expires_at" class="form-label">Vencimento / renovação</label>
                <input id="expires_at" name="expires_at" type="date" max="9999-12-31" value="{{ old('expires_at', $license->expires_at?->format('Y-m-d')) }}" class="form-control">
                <x-input-error :messages="$errors->get('expires_at')" class="mt-1" />
            </div>
            <div class="sm:col-span-6">
                <label for="license_key" class="form-label">Chave / serial 🔒</label>
                <input id="license_key" name="license_key" type="password" autocomplete="off" maxlength="5000" class="form-control font-mono"
                       placeholder="{{ $editing && $license->license_key ? 'Já cadastrada — deixe em branco para manter' : 'XXXXX-XXXXX-XXXXX-XXXXX-XXXXX' }}">
                <p class="mt-1 text-xs text-gray-500">Guardada criptografada. Para ver, abra a licença e clique em “Mostrar”.</p>
                @if ($editing && $license->license_key)
                    <label class="mt-2 inline-flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="remove_key" value="1" class="rounded border-gray-300 text-red-600 focus:ring-red-500"> Apagar a chave cadastrada
                    </label>
                @endif
            </div>
            <div class="sm:col-span-6">
                <label for="notes" class="form-label">Observações</label>
                <textarea id="notes" name="notes" rows="3" class="form-control" placeholder="Conta do portal, onde está a nota fiscal…">{{ old('notes', $license->notes) }}</textarea>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-100 pt-5">
            <div>
                @if ($editing)
                    <button type="submit" form="delete-license" class="text-sm font-medium text-red-600 hover:text-red-800">Excluir licença</button>
                @endif
            </div>
            <div class="flex gap-2">
                <a href="{{ $editing ? route('licenses.show', $license) : route('licenses.index') }}" class="btn-secondary">Cancelar</a>
                <button type="submit" class="btn-primary">Salvar</button>
            </div>
        </div>
    </form>

    @if ($editing)
        <form id="delete-license" method="POST" action="{{ route('licenses.destroy', $license) }}"
              onsubmit="return confirm({{ \Illuminate\Support\Js::from('Excluir a licença '.$license->name.' e todas as atribuições?') }})">
            @csrf @method('DELETE')
        </form>
    @endif
</x-inventory-layout>
