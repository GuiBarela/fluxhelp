<x-app-layout>
    <x-slot name="title">Mudanças</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Mudanças planejadas</h2>
                <p class="mt-1 text-sm text-gray-500">Antes de mexer em algo que afeta as pessoas (servidor, rede, firewall...), registre aqui: risco, impacto e como desfazer. Um administrador aprova.</p>
            </div>
            <a href="{{ route('changes.create') }}" class="btn-primary">+ Nova mudança</a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-6xl mx-auto space-y-8 px-4 sm:px-6 lg:px-8">
            @foreach (['Próximas e em andamento' => $pending, 'Encerradas (últimas 30)' => $finished] as $title => $changes)
                <section class="card overflow-hidden rounded-lg">
                    <h3 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">{{ $title }}</h3>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                                <tr>
                                    <th class="px-4 py-3">Mudança</th>
                                    <th class="px-4 py-3">Janela</th>
                                    <th class="px-4 py-3">Risco</th>
                                    <th class="px-4 py-3">Situação</th>
                                    <th class="px-4 py-3">Responsável</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @forelse ($changes as $change)
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-4 py-3"><a href="{{ route('changes.show', $change) }}" class="font-medium text-gray-900 hover:underline"><span class="text-gray-400">{{ $change->number }}</span> {{ $change->title }}</a></td>
                                        <td class="whitespace-nowrap px-4 py-3 text-gray-700">{{ $change->windowLabel() }}</td>
                                        <td class="px-4 py-3"><span class="badge {{ $change->riskClasses() }}">{{ $change->riskLabel() }}</span></td>
                                        <td class="px-4 py-3"><span class="badge {{ $change->badgeClasses() }}">{{ $change->statusLabel() }}</span></td>
                                        <td class="px-4 py-3 text-gray-700">{{ $change->assignee?->name ?? '—' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="px-4 py-10 text-center text-gray-500">Nada por aqui.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            @endforeach
        </div>
    </div>
</x-app-layout>
