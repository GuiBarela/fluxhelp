<x-app-layout>
    <x-slot name="title">Chamados recorrentes</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Chamados recorrentes</h2>
                <p class="mt-1 text-sm text-gray-500">Tarefas que se repetem viram chamados sozinhas na data marcada (ex.: conferir backup toda segunda).</p>
            </div>
            <a href="{{ route('recurring-tickets.create') }}" class="btn-primary">+ Nova recorrência</a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            <div class="card overflow-hidden rounded-lg">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Chamado</th>
                                <th class="px-4 py-3">Quando</th>
                                <th class="px-4 py-3">Responsável</th>
                                <th class="px-4 py-3">Próximo</th>
                                <th class="px-4 py-3 text-right">Gerados</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($recurring as $item)
                                <tr @class(['hover:bg-gray-50', 'opacity-50' => ! $item->active])>
                                    <td class="px-4 py-3">
                                        <div class="font-medium text-gray-900">{{ $item->title }}
                                            @unless ($item->active)<span class="badge ms-1 bg-gray-200 text-gray-600">pausado</span>@endunless
                                        </div>
                                        <div class="text-xs text-gray-500">{{ $item->category?->name ?? 'Sem categoria' }} · {{ $item->priority->label() }} · em nome de {{ $item->requester->name }}</div>
                                    </td>
                                    <td class="px-4 py-3 text-gray-700">{{ $item->describeRule() }}</td>
                                    <td class="px-4 py-3 text-gray-700">{{ $item->assignee?->name ?? 'Regra da categoria' }}</td>
                                    <td class="px-4 py-3 text-gray-700 whitespace-nowrap">
                                        {{ $item->active ? ($item->next_run_at?->format('d/m/Y H:i') ?? '—') : '—' }}
                                        @if ($item->last_run_at)
                                            <div class="text-xs text-gray-400">último: {{ $item->last_run_at->format('d/m H:i') }}</div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        @if ($item->tickets_count)
                                            <a href="{{ route('tickets.index', ['q' => $item->title]) }}" class="link">{{ $item->tickets_count }}</a>
                                        @else
                                            <span class="text-gray-400">0</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right"><a href="{{ route('recurring-tickets.edit', $item) }}" class="link">Editar</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-4 py-12 text-center text-gray-500">Nenhuma recorrência ainda. Que tal “Conferir backup” toda segunda às 8h?</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <p class="text-xs text-gray-500">Os chamados são abertos pelo agendador (a cada 5 minutos). Se ele ficar desligado, ao voltar abre só uma ocorrência e segue para a próxima data.</p>
        </div>
    </div>
</x-app-layout>
