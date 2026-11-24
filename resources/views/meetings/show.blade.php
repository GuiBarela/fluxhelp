<x-app-layout>
    <x-slot name="title">{{ $meeting->title }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <a href="{{ route('meetings.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Reuniões e tarefas</a>
                <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $meeting->title }}</h2>
                <p class="mt-1 text-sm text-gray-500">{{ ucfirst($meeting->held_at->translatedFormat('l, d/m/Y \à\s H:i')) }}{{ $meeting->location ? " · {$meeting->location}" : '' }}</p>
            </div>
            @if ($manages)
                <div class="flex gap-2">
                    <a href="{{ route('meetings.edit', $meeting) }}" class="btn-secondary">Editar</a>
                    <form method="POST" action="{{ route('meetings.destroy', $meeting) }}" onsubmit="return confirm('Excluir esta reunião e as tarefas dela?')">
                        @csrf @method('DELETE')
                        <button class="btn border border-red-300 bg-white text-red-700 hover:bg-red-50">Excluir</button>
                    </form>
                </div>
            @endif
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto grid gap-6 px-4 sm:px-6 lg:grid-cols-3 lg:px-8">
            <div class="space-y-6 lg:col-span-2">
                @if ($decisions = $meeting->decisionList())
                    <section class="card rounded-lg border-l-4 border-indigo-400 p-6">
                        <h3 class="mb-2 text-sm font-semibold uppercase tracking-wide text-gray-500">Decisões</h3>
                        <ul class="space-y-1.5 text-sm text-gray-900">
                            @foreach ($decisions as $d)
                                <li class="flex gap-2"><span class="text-indigo-500">✔</span><span>{{ $d }}</span></li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                <section class="card overflow-hidden rounded-lg">
                    <h3 class="border-b border-gray-100 px-5 py-3 text-sm font-semibold uppercase tracking-wide text-gray-500">Tarefas</h3>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <tbody class="divide-y divide-gray-100">
                                @forelse ($meeting->tasks as $task)
                                    @include('meetings._task-row', ['task' => $task, 'showMeeting' => false])
                                @empty
                                    <tr><td class="px-5 py-6 text-center text-gray-500">Nenhuma tarefa saiu desta reunião.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>

                @foreach (['Pauta' => $meeting->agenda, 'Ata' => $meeting->minutes] as $label => $text)
                    @continue(! $text)
                    <section class="card rounded-lg p-6">
                        <h3 class="mb-2 text-sm font-semibold uppercase tracking-wide text-gray-500">{{ $label }}</h3>
                        <div class="whitespace-pre-line text-sm leading-relaxed text-gray-800">{{ $text }}</div>
                    </section>
                @endforeach
            </div>

            <aside class="space-y-6">
                <section class="card rounded-lg p-5">
                    <h3 class="mb-3 font-semibold text-gray-800">Participantes</h3>
                    @forelse ($meeting->participants as $p)
                        <div class="py-0.5 text-sm text-gray-700">{{ $p->name }}</div>
                    @empty
                        <p class="text-sm text-gray-500">Não informados.</p>
                    @endforelse
                    <p class="mt-3 text-xs text-gray-400">Registrada por {{ $meeting->creator?->name ?? '—' }} em {{ $meeting->created_at->format('d/m/Y') }}</p>
                </section>
            </aside>
        </div>
    </div>
</x-app-layout>
