@php use App\Enums\AssetStatus; use App\Enums\AssetType; @endphp

<x-inventory-layout title="Ativos" :action="route('assets.create')" action-label="+ Novo ativo">
    {{-- Resumo por situação --}}
    <div class="grid grid-cols-2 gap-4 md:grid-cols-4">
        @foreach (AssetStatus::cases() as $s)
            <a href="{{ route('assets.index', ['status' => $s->value]) }}" class="card rounded-lg p-4 hover:shadow-md">
                <div class="text-sm text-gray-500">{{ $s->label() }}</div>
                <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $totals[$s->value] ?? 0 }}</div>
            </a>
        @endforeach
    </div>

    <form method="GET" class="card flex flex-wrap items-end gap-3 rounded-lg p-4">
        <div class="min-w-[14rem] grow">
            <label for="q" class="form-label">Buscar</label>
            <input id="q" name="q" type="search" value="{{ request('q') }}" placeholder="Patrimônio, nome, nº de série ou responsável" class="form-control">
        </div>
        <div>
            <label for="tipo" class="form-label">Tipo</label>
            <select id="tipo" name="tipo" class="form-control">
                <option value="">Todos</option>
                @foreach (AssetType::cases() as $t)
                    <option value="{{ $t->value }}" @selected(request('tipo') === $t->value)>{{ $t->label() }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="status" class="form-label">Situação</label>
            <select id="status" name="status" class="form-control">
                <option value="">Ativos (sem baixados)</option>
                @foreach (AssetStatus::cases() as $s)
                    <option value="{{ $s->value }}" @selected(request('status') === $s->value)>{{ $s->label() }}</option>
                @endforeach
            </select>
        </div>
        <a href="{{ route('assets.index') }}" class="btn-secondary">Limpar</a>
        <button class="btn-primary">Filtrar</button>
        <x-export-links route="assets.export" class="ms-auto pb-2" />
    </form>

    <div class="card overflow-hidden rounded-lg">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-4 py-3">Patrimônio</th>
                        <th class="px-4 py-3">Equipamento</th>
                        <th class="px-4 py-3">Tipo</th>
                        <th class="px-4 py-3">Situação</th>
                        <th class="px-4 py-3">Responsável</th>
                        <th class="px-4 py-3">Local</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($assets as $asset)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3 font-mono"><a href="{{ route('assets.show', $asset) }}" class="link">{{ $asset->tag }}</a></td>
                            <td class="px-4 py-3 min-w-[14rem]">
                                <a href="{{ route('assets.show', $asset) }}" class="font-medium text-gray-900 hover:text-indigo-700">{{ $asset->name }}</a>
                                <div class="text-xs text-gray-500">{{ collect([$asset->brand, $asset->model])->filter()->join(' ') }}</div>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-gray-700">{{ $asset->type->label() }}</td>
                            <td class="px-4 py-3"><span class="badge {{ $asset->status->badgeClasses() }}">{{ $asset->status->label() }}</span></td>
                            <td class="px-4 py-3 whitespace-nowrap text-gray-700">{{ $asset->employee?->name ?? '—' }}</td>
                            <td class="px-4 py-3 text-gray-700">{{ $asset->location ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-12 text-center text-gray-500">Nenhum ativo encontrado.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div>{{ $assets->links() }}</div>
</x-inventory-layout>
