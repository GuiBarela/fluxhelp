@php use App\Models\Server; $editing = $server->exists; @endphp

<x-inventory-layout :title="$editing ? 'Editar servidor' : 'Novo servidor'">
    <form method="POST" action="{{ $editing ? route('servers.update', $server) : route('servers.store') }}" class="card mx-auto max-w-3xl space-y-5 rounded-lg p-6">
        @csrf
        @if ($editing) @method('PUT') @endif

        <h3 class="text-lg font-semibold text-gray-800">{{ $editing ? "Editar {$server->hostname}" : 'Novo servidor' }}</h3>

        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label for="hostname" class="form-label">Hostname *</label>
                <input id="hostname" name="hostname" value="{{ old('hostname', $server->hostname) }}" required class="form-control font-mono" placeholder="SRV-DC01">
                <x-input-error :messages="$errors->get('hostname')" class="mt-1" />
            </div>
            <div>
                <label for="ip_address" class="form-label">Endereço IP</label>
                <input id="ip_address" name="ip_address" value="{{ old('ip_address', $server->ip_address) }}" class="form-control font-mono" placeholder="192.168.0.10">
                <x-input-error :messages="$errors->get('ip_address')" class="mt-1" />
            </div>
            <div>
                <label for="roles" class="form-label">Funções / serviços</label>
                <input id="roles" name="roles" value="{{ old('roles', $server->roles) }}" class="form-control" placeholder="Controlador de domínio, DNS, DHCP">
            </div>
            <div>
                <label for="domain" class="form-label">Domínio AD</label>
                <input id="domain" name="domain" value="{{ old('domain', $server->domain) }}" class="form-control font-mono" placeholder="empresa.local">
            </div>
            <div>
                <label for="operating_system" class="form-label">Sistema operacional</label>
                <input id="operating_system" name="operating_system" value="{{ old('operating_system', $server->operating_system) }}" class="form-control" placeholder="Windows Server 2022">
            </div>
            <div>
                <label for="location" class="form-label">Local / host</label>
                <input id="location" name="location" value="{{ old('location', $server->location) }}" class="form-control" placeholder="Rack 1 / Host Hyper-V 02 / Azure">
            </div>
            <div>
                <label for="kind" class="form-label">Tipo *</label>
                <select id="kind" name="kind" class="form-control">
                    @foreach (Server::KINDS as $value => $label)
                        <option value="{{ $value }}" @selected(old('kind', $server->kind) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="status" class="form-label">Status *</label>
                <select id="status" name="status" class="form-control">
                    @foreach (Server::STATUSES as $value => $label)
                        <option value="{{ $value }}" @selected(old('status', $server->status) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="specs" class="form-label">Recursos</label>
                <textarea id="specs" name="specs" rows="3" class="form-control font-mono text-xs" placeholder="4 vCPU / 8 GB / 100 GB">{{ old('specs', $server->specs) }}</textarea>
            </div>
            <div>
                <label for="notes" class="form-label">Observações</label>
                <textarea id="notes" name="notes" rows="3" class="form-control" placeholder="Backup diário às 22h…">{{ old('notes', $server->notes) }}</textarea>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-100 pt-5">
            <div>
                @if ($editing)
                    <button type="submit" form="delete-server" class="text-sm font-medium text-red-600 hover:text-red-800">Excluir servidor</button>
                @endif
            </div>
            <div class="flex gap-2">
                <a href="{{ route('infra.index') }}" class="btn-secondary">Cancelar</a>
                <button type="submit" class="btn-primary">Salvar</button>
            </div>
        </div>
    </form>

    @if ($editing)
        <form id="delete-server" method="POST" action="{{ route('servers.destroy', $server) }}" onsubmit="return confirm('Excluir o servidor {{ $server->hostname }}?')">
            @csrf @method('DELETE')
        </form>
    @endif
</x-inventory-layout>
