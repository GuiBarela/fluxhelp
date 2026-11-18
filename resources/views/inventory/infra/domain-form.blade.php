@php use App\Models\Domain; $editing = $domain->exists; @endphp

<x-inventory-layout :title="$editing ? 'Editar domínio' : 'Novo domínio'">
    <form method="POST" action="{{ $editing ? route('domains.update', $domain) : route('domains.store') }}" class="card mx-auto max-w-2xl space-y-5 rounded-lg p-6">
        @csrf
        @if ($editing) @method('PUT') @endif

        <h3 class="text-lg font-semibold text-gray-800">{{ $editing ? "Editar {$domain->name}" : 'Novo domínio' }}</h3>

        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label for="name" class="form-label">Domínio *</label>
                <input id="name" name="name" value="{{ old('name', $domain->name) }}" required class="form-control font-mono" placeholder="empresa.com.br">
                <x-input-error :messages="$errors->get('name')" class="mt-1" />
            </div>
            <div>
                <label for="kind" class="form-label">Tipo *</label>
                <select id="kind" name="kind" class="form-control">
                    @foreach (Domain::KINDS as $value => $label)
                        <option value="{{ $value }}" @selected(old('kind', $domain->kind) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="registrar" class="form-label">Registrado em</label>
                <input id="registrar" name="registrar" value="{{ old('registrar', $domain->registrar) }}" class="form-control" placeholder="Registro.br">
            </div>
            <div>
                <label for="dns_provider" class="form-label">DNS</label>
                <input id="dns_provider" name="dns_provider" value="{{ old('dns_provider', $domain->dns_provider) }}" class="form-control" placeholder="Cloudflare / SRV-DC01">
            </div>
            <div>
                <label for="expires_at" class="form-label">Vencimento do registro</label>
                <input id="expires_at" name="expires_at" type="date" max="9999-12-31" value="{{ old('expires_at', $domain->expires_at?->format('Y-m-d')) }}" class="form-control">
                <x-input-error :messages="$errors->get('expires_at')" class="mt-1" />
            </div>
            <div>
                <label for="ssl_expires_at" class="form-label">Vencimento do SSL</label>
                <input id="ssl_expires_at" name="ssl_expires_at" type="date" max="9999-12-31" value="{{ old('ssl_expires_at', $domain->ssl_expires_at?->format('Y-m-d')) }}" class="form-control">
                <x-input-error :messages="$errors->get('ssl_expires_at')" class="mt-1" />
            </div>
            <div class="sm:col-span-2">
                <label for="notes" class="form-label">Observações</label>
                <textarea id="notes" name="notes" rows="3" class="form-control" placeholder="Registros MX no Microsoft 365, renovação automática…">{{ old('notes', $domain->notes) }}</textarea>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-100 pt-5">
            <div>
                @if ($editing)
                    <button type="submit" form="delete-domain" class="text-sm font-medium text-red-600 hover:text-red-800">Excluir domínio</button>
                @endif
            </div>
            <div class="flex gap-2">
                <a href="{{ route('infra.index') }}" class="btn-secondary">Cancelar</a>
                <button type="submit" class="btn-primary">Salvar</button>
            </div>
        </div>
    </form>

    @if ($editing)
        <form id="delete-domain" method="POST" action="{{ route('domains.destroy', $domain) }}" onsubmit="return confirm('Excluir o domínio {{ $domain->name }}?')">
            @csrf @method('DELETE')
        </form>
    @endif
</x-inventory-layout>
