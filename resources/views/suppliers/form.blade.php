@php
    $editing = $supplier->exists;
@endphp

<x-app-layout>
    <x-slot name="title">{{ $editing ? $supplier->name : 'Novo fornecedor' }}</x-slot>
    <x-slot name="header">
        <a href="{{ $editing ? route('suppliers.show', $supplier) : route('suppliers.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Fornecedores</a>
        <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $editing ? 'Editar fornecedor' : 'Novo fornecedor' }}</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ $editing ? route('suppliers.update', $supplier) : route('suppliers.store') }}" class="card space-y-5 rounded-lg p-6">
                @csrf
                @if ($editing) @method('PUT') @endif
                <div class="grid gap-5 sm:grid-cols-2">
                    @foreach ([
                        ['name', 'Nome / razão social *', 'text', 'sm:col-span-2'],
                        ['document', 'CNPJ / CPF', 'text', ''],
                        ['category', 'O que fornece', 'text', ''],
                        ['contact_name', 'Contato', 'text', ''],
                        ['phone', 'Telefone / WhatsApp', 'text', ''],
                        ['email', 'E-mail', 'email', ''],
                        ['website', 'Site', 'url', ''],
                    ] as [$field, $label, $type, $span])
                        <div class="{{ $span }}">
                            <label for="{{ $field }}" class="form-label">{{ $label }}</label>
                            <input id="{{ $field }}" name="{{ $field }}" type="{{ $type }}" value="{{ old($field, $supplier->{$field}) }}" @if ($field === 'name') required @endif class="form-control">
                            <x-input-error :messages="$errors->get($field)" class="mt-1" />
                        </div>
                    @endforeach
                    <div class="sm:col-span-2">
                        <label for="notes" class="form-label">Observações</label>
                        <textarea id="notes" name="notes" rows="3" maxlength="5000" class="form-control" placeholder="Prazo de pagamento, condições, quem atende…">{{ old('notes', $supplier->notes) }}</textarea>
                    </div>
                    @if ($editing)
                        <label class="inline-flex items-center gap-2 text-sm text-gray-700 sm:col-span-2">
                            <input type="checkbox" name="active" value="1" @checked(old('active', $supplier->active)) class="rounded border-gray-300"> Ativo
                        </label>
                    @endif
                </div>
                <div class="flex justify-end gap-2 border-t border-gray-100 pt-5">
                    <a href="{{ $editing ? route('suppliers.show', $supplier) : route('suppliers.index') }}" class="btn-secondary">Cancelar</a>
                    <button class="btn-primary">Salvar</button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
