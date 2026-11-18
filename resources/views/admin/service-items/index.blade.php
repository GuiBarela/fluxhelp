<x-app-layout>
    <x-slot name="title">Catálogo de serviços</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Catálogo de serviços</h2>
                <p class="mt-1 text-sm text-gray-500">Pedidos prontos que aparecem em “Abrir chamado”, com formulário próprio e aprovação opcional.</p>
            </div>
            <a href="{{ route('admin.service-items.create') }}" class="btn-primary">+ Novo serviço</a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            <x-input-error :messages="$errors->get('delete')" />

            <div class="card overflow-hidden rounded-lg">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Serviço</th>
                                <th class="px-4 py-3">Categoria</th>
                                <th class="px-4 py-3">Aprovação</th>
                                <th class="px-4 py-3 text-right">Campos</th>
                                <th class="px-4 py-3 text-right">Pedidos</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($items as $item)
                                <tr @class(['hover:bg-gray-50', 'opacity-50' => ! $item->active])>
                                    <td class="px-4 py-3">
                                        <div class="font-medium text-gray-900">{{ $item->icon ?: '📋' }} {{ $item->name }}
                                            @unless ($item->active)<span class="badge ms-1 bg-gray-200 text-gray-600">inativo</span>@endunless
                                        </div>
                                        <div class="text-xs text-gray-500">{{ $item->description }}</div>
                                    </td>
                                    <td class="px-4 py-3 text-gray-700">{{ $item->category?->name ?? '—' }}</td>
                                    <td class="px-4 py-3 text-gray-700">
                                        @if ($item->requires_approval)
                                            {{ $item->approver_mode === 'usuario' ? ($item->approver?->name ?? 'pessoa removida') : 'Gestor do setor' }}
                                        @else
                                            <span class="text-gray-400">Não precisa</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right text-gray-700">{{ count($item->fields ?? []) }}</td>
                                    <td class="px-4 py-3 text-right text-gray-700">{{ $item->tickets_count }}</td>
                                    <td class="px-4 py-3 text-right"><a href="{{ route('admin.service-items.edit', $item) }}" class="link">Editar</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-4 py-12 text-center text-gray-500">Nenhum serviço ainda. Comece por “Novo colaborador” ou “Solicitar equipamento”.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <p class="text-xs text-gray-500">O gestor de cada setor (quem aprova quando a regra é “Gestor do setor”) é definido em Admin → Setores e permissões.</p>
        </div>
    </div>
</x-app-layout>
