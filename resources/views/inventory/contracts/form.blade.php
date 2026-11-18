@php use App\Models\Contract; $editing = $contract->exists; @endphp

<x-inventory-layout :title="$editing ? 'Editar contrato' : 'Novo contrato'">
    <form method="POST" action="{{ $editing ? route('contracts.update', $contract) : route('contracts.store') }}" class="card mx-auto max-w-3xl space-y-5 rounded-lg p-6"
          x-data="{ autoRenew: @js((bool) old('auto_renew', $contract->auto_renew)) }">
        @csrf
        @if ($editing) @method('PUT') @endif

        <h3 class="text-lg font-semibold text-gray-800">{{ $editing ? "Editar {$contract->name}" : 'Novo contrato' }}</h3>

        <div class="grid gap-5 sm:grid-cols-6">
            <div class="sm:col-span-4">
                <label for="name" class="form-label">Objeto do contrato *</label>
                <input id="name" name="name" value="{{ old('name', $contract->name) }}" required maxlength="255" class="form-control" placeholder="Link dedicado 300 Mb — matriz">
                <x-input-error :messages="$errors->get('name')" class="mt-1" />
            </div>
            <div class="sm:col-span-2">
                <label for="kind" class="form-label">Tipo *</label>
                <select id="kind" name="kind" class="form-control">
                    @foreach (Contract::KINDS as $value => $label)
                        <option value="{{ $value }}" @selected(old('kind', $contract->kind) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-3">
                <label for="supplier" class="form-label">Fornecedor *</label>
                <input id="supplier" name="supplier" value="{{ old('supplier', $contract->supplier) }}" required maxlength="255" class="form-control">
                <x-input-error :messages="$errors->get('supplier')" class="mt-1" />
            </div>
            <div class="sm:col-span-3">
                <label for="contact" class="form-label">Contato do fornecedor</label>
                <input id="contact" name="contact" value="{{ old('contact', $contract->contact) }}" maxlength="255" class="form-control" placeholder="Nome, telefone ou e-mail do comercial">
            </div>
            <div class="sm:col-span-2">
                <label for="starts_at" class="form-label">Início</label>
                <input id="starts_at" name="starts_at" type="date" max="9999-12-31" value="{{ old('starts_at', $contract->starts_at?->format('Y-m-d')) }}" class="form-control">
            </div>
            <div class="sm:col-span-2">
                <label for="ends_at" class="form-label">Fim</label>
                <input id="ends_at" name="ends_at" type="date" max="9999-12-31" value="{{ old('ends_at', $contract->ends_at?->format('Y-m-d')) }}" class="form-control">
                <x-input-error :messages="$errors->get('ends_at')" class="mt-1" />
            </div>
            <div class="sm:col-span-2">
                <label for="monthly_value" class="form-label">Valor mensal (R$)</label>
                <input id="monthly_value" name="monthly_value" type="number" step="0.01" min="0" value="{{ old('monthly_value', $contract->monthly_value) }}" class="form-control">
                <x-input-error :messages="$errors->get('monthly_value')" class="mt-1" />
            </div>
            <div class="flex items-end pb-2 sm:col-span-3">
                <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                    <input type="hidden" name="auto_renew" value="0">
                    <input type="checkbox" name="auto_renew" value="1" x-model="autoRenew" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    Renova automaticamente
                </label>
            </div>
            <div class="sm:col-span-3" x-show="autoRenew">
                <label for="notice_days" class="form-label">Aviso prévio para cancelar (dias)</label>
                <input id="notice_days" name="notice_days" type="number" min="0" max="365" value="{{ old('notice_days', $contract->notice_days ?? 30) }}" class="form-control">
                <x-input-error :messages="$errors->get('notice_days')" class="mt-1" />
            </div>
            <div class="sm:col-span-6">
                <label for="notes" class="form-label">Observações</label>
                <textarea id="notes" name="notes" rows="3" class="form-control" placeholder="Multa por cancelamento, SLA do fornecedor, onde está o PDF do contrato…">{{ old('notes', $contract->notes) }}</textarea>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-100 pt-5">
            <div>
                @if ($editing)
                    <button type="submit" form="delete-contract" class="text-sm font-medium text-red-600 hover:text-red-800">Excluir contrato</button>
                @endif
            </div>
            <div class="flex gap-2">
                <a href="{{ route('contracts.index') }}" class="btn-secondary">Cancelar</a>
                <button type="submit" class="btn-primary">Salvar</button>
            </div>
        </div>
    </form>

    @if ($editing)
        <form id="delete-contract" method="POST" action="{{ route('contracts.destroy', $contract) }}"
              onsubmit="return confirm({{ \Illuminate\Support\Js::from('Excluir o contrato '.$contract->name.'?') }})">
            @csrf @method('DELETE')
        </form>
    @endif
</x-inventory-layout>
