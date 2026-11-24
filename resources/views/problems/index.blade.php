<x-app-layout>
    <x-slot name="title">Problemas</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Problemas</h2>
                <p class="mt-1 text-sm text-gray-500">A causa por trás de vários chamados parecidos. Registre a causa raiz, a solução de contorno e resolva todos de uma vez.</p>
            </div>
            <a href="{{ route('problems.create') }}" class="btn-primary">+ Novo problema</a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-6xl mx-auto space-y-4 px-4 sm:px-6 lg:px-8">
            <nav class="flex flex-wrap gap-2 text-sm">
                @foreach (['abertos' => 'Em aberto'] + \App\Models\Problem::STATUSES + ['todos' => 'Todos'] as $value => $label)
                    <a href="{{ route('problems.index', ['status' => $value]) }}" @class([
                        'rounded-full px-3 py-1',
                        'bg-indigo-600 text-white' => $status === $value,
                        'bg-white text-gray-700 hover:bg-gray-50 border border-gray-200' => $status !== $value,
                    ])>{{ $label }}</a>
                @endforeach
            </nav>

            <div class="card overflow-hidden rounded-lg">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Problema</th>
                                <th class="px-4 py-3">Situação</th>
                                <th class="px-4 py-3">Responsável</th>
                                <th class="px-4 py-3 text-right">Chamados</th>
                                <th class="px-4 py-3">Aberto em</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($problems as $problem)
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-3">
                                        <a href="{{ route('problems.show', $problem) }}" class="font-medium text-gray-900 hover:underline"><span class="text-gray-400">{{ $problem->number }}</span> {{ $problem->title }}</a>
                                    </td>
                                    <td class="px-4 py-3"><span class="badge {{ $problem->badgeClasses() }}">{{ $problem->statusLabel() }}</span></td>
                                    <td class="px-4 py-3 text-gray-700">{{ $problem->assignee?->name ?? '—' }}</td>
                                    <td class="px-4 py-3 text-right tabular-nums">
                                        {{ $problem->tickets_count }}
                                        @if ($problem->active_tickets_count)<span class="text-xs text-amber-700">({{ $problem->active_tickets_count }} em aberto)</span>@endif
                                    </td>
                                    <td class="px-4 py-3 text-gray-500">{{ $problem->created_at->format('d/m/Y') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-4 py-12 text-center text-gray-500">Nenhum problema aqui. Quando vários chamados tiverem a mesma causa, registre um problema e vincule-os.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{ $problems->links() }}
        </div>
    </div>
</x-app-layout>
