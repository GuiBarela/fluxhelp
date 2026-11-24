@php
    $colors = ['visualizou' => 'bg-amber-100 text-amber-800', 'criou' => 'bg-green-100 text-green-800', 'alterou' => 'bg-blue-100 text-blue-800', 'excluiu' => 'bg-red-100 text-red-800'];
@endphp

<x-app-layout>
    <x-slot name="title">Celulares · histórico</x-slot>
    <x-slot name="header">
        <a href="{{ route('phones.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Celulares</a>
        <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">Histórico de acessos</h2>
        <p class="mt-1 text-sm text-gray-500">Quem cadastrou, alterou ou excluiu cada celular.</p>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto space-y-4 px-4 sm:px-6 lg:px-8">
            <div class="card overflow-hidden rounded-lg">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                        <tr><th class="px-4 py-3">Quando</th><th class="px-4 py-3">Quem</th><th class="px-4 py-3">Ação</th><th class="px-4 py-3">Celular</th><th class="px-4 py-3">IP</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($logs as $log)
                            <tr>
                                <td class="whitespace-nowrap px-4 py-2 text-gray-600">{{ $log->created_at->format('d/m/Y H:i') }}</td>
                                <td class="px-4 py-2 text-gray-900">{{ $log->user?->name ?? '—' }}</td>
                                <td class="px-4 py-2"><span class="badge {{ $colors[$log->action] ?? 'bg-gray-100 text-gray-700' }}">{{ $log->action === 'visualizou' ? 'viu a senha' : $log->action }}</span></td>
                                <td class="px-4 py-2 text-gray-700">{{ $log->label }}</td>
                                <td class="px-4 py-2 font-mono text-xs text-gray-500">{{ $log->ip_address }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-12 text-center text-gray-500">Nenhum registro ainda.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $logs->links() }}
        </div>
    </div>
</x-app-layout>
