<x-app-layout>
    <x-slot name="title">Histórico do cofre</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">🔒 Histórico de acessos ao cofre</h2>
            <a href="{{ route('vault.index') }}" class="btn-secondary">&larr; Voltar ao cofre</a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            <div class="card overflow-hidden rounded-lg">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Quando</th>
                                <th class="px-4 py-3">Quem</th>
                                <th class="px-4 py-3">Ação</th>
                                <th class="px-4 py-3">Conta</th>
                                <th class="px-4 py-3">IP</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($logs as $log)
                                <tr>
                                    <td class="px-4 py-2 whitespace-nowrap text-gray-500">{{ $log->created_at->format('d/m/Y H:i:s') }}</td>
                                    <td class="px-4 py-2 text-gray-900">{{ $log->user?->name ?? '—' }}</td>
                                    <td class="px-4 py-2">
                                        <span @class([
                                            'badge',
                                            'bg-sky-100 text-sky-800' => $log->action === 'visualizou',
                                            'bg-green-100 text-green-800' => $log->action === 'criou',
                                            'bg-amber-100 text-amber-800' => $log->action === 'alterou',
                                            'bg-red-100 text-red-800' => $log->action === 'excluiu',
                                            'bg-purple-100 text-purple-800' => $log->action === 'importou',
                                        ])>{{ $log->action }}</span>
                                    </td>
                                    <td class="px-4 py-2 text-gray-700">{{ $log->email }}</td>
                                    <td class="px-4 py-2 font-mono text-xs text-gray-500">{{ $log->ip_address }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-4 py-12 text-center text-gray-500">Nenhum acesso registrado.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div>{{ $logs->links() }}</div>
        </div>
    </div>
</x-app-layout>
