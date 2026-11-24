@php($editing = $monitor->exists)

<x-app-layout>
    <x-slot name="title">{{ $editing ? 'Editar monitor' : 'Novo monitor' }}</x-slot>
    <x-slot name="header">
        <div>
            <a href="{{ route('monitors.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Monitoramento</a>
            <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $editing ? "Editar: {$monitor->name}" : 'Novo monitor' }}</h2>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ $editing ? route('monitors.update', $monitor) : route('monitors.store') }}" class="card space-y-4 rounded-lg p-6"
                  x-data="{ type: @js(old('type', $monitor->type ?? 'ping')) }">
                @csrf
                @if ($editing) @method('PUT') @endif

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="name" class="form-label">Nome *</label>
                        <input id="name" name="name" value="{{ old('name', $monitor->name) }}" required maxlength="100" placeholder="Servidor de arquivos" class="form-control">
                        <x-input-error :messages="$errors->get('name')" class="mt-1" />
                    </div>
                    <div>
                        <label for="type" class="form-label">Tipo de teste</label>
                        <select id="type" name="type" x-model="type" class="form-control">
                            @foreach (\App\Models\Monitor::TYPES as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-4">
                    <div class="sm:col-span-3">
                        <label for="target" class="form-label" x-text="type === 'site' ? 'Endereço (URL) *' : 'Nome ou IP *'">Nome ou IP *</label>
                        <input id="target" name="target" value="{{ old('target', $monitor->target) }}" required maxlength="255" class="form-control"
                               :placeholder="type === 'site' ? 'https://sistema.empresa.com.br' : '10.0.0.10'">
                        <x-input-error :messages="$errors->get('target')" class="mt-1" />
                    </div>
                    <div x-show="type === 'porta'">
                        <label for="port" class="form-label">Porta *</label>
                        <input id="port" name="port" type="number" min="1" max="65535" value="{{ old('port', $monitor->port) }}" class="form-control" placeholder="443">
                        <x-input-error :messages="$errors->get('port')" class="mt-1" />
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="it_service_id" class="form-label">Serviço que ele confere</label>
                        <select id="it_service_id" name="it_service_id" class="form-control">
                            <option value="">—</option>
                            @foreach ($services as $s)
                                <option value="{{ $s->id }}" @selected((string) old('it_service_id', $monitor->it_service_id) === (string) $s->id)>{{ $s->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-gray-500">O aviso usa o nome do serviço (ex.: “E-mail fora do ar”).</p>
                    </div>
                    <div>
                        <label for="server_id" class="form-label">Servidor (inventário)</label>
                        <select id="server_id" name="server_id" class="form-control">
                            <option value="">—</option>
                            @foreach ($servers as $s)
                                <option value="{{ $s->id }}" @selected((string) old('server_id', $monitor->server_id) === (string) $s->id)>{{ $s->hostname }}{{ $s->ip_address ? " ({$s->ip_address})" : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="flex flex-wrap gap-6">
                    <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="publish_notice" value="1" @checked(old('publish_notice', $monitor->publish_notice ?? true)) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        Avisar todo mundo no topo do painel quando cair
                    </label>
                    <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="active" value="1" @checked(old('active', $monitor->active ?? true)) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        Ativo
                    </label>
                </div>

                <div class="flex items-center justify-between border-t border-gray-100 pt-4">
                    <div>
                        @if ($editing)
                            <button type="submit" form="delete-monitor" class="text-sm font-medium text-red-600 hover:text-red-800">Excluir</button>
                        @endif
                    </div>
                    <div class="flex gap-2">
                        <a href="{{ route('monitors.index') }}" class="btn-secondary">Cancelar</a>
                        <button type="submit" class="btn-primary">Salvar{{ $editing ? '' : ' e testar' }}</button>
                    </div>
                </div>
            </form>

            @if ($editing)
                <form id="delete-monitor" method="POST" action="{{ route('monitors.destroy', $monitor) }}" onsubmit="return confirm('Excluir este monitor?')">
                    @csrf @method('DELETE')
                </form>
            @endif
        </div>
    </div>
</x-app-layout>
