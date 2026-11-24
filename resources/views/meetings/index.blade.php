<x-app-layout>
    <x-slot name="title">Reuniões e tarefas</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Reuniões e tarefas</h2>
                <p class="mt-1 text-sm text-gray-500">Ata, decisões e o que cada um ficou de fazer, com prazo. O painel cobra os prazos.</p>
            </div>
            @if ($manages)
                <a href="{{ route('meetings.create') }}" class="btn-primary">+ Registrar reunião</a>
            @endif
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8">
            <nav class="flex gap-2 border-b border-gray-200 text-sm">
                @foreach (['reunioes' => 'Reuniões', 'tarefas' => 'Tarefas'] as $key => $label)
                    <a href="{{ route('meetings.index', ['aba' => $key]) }}"
                       @class(['-mb-px border-b-2 px-3 py-2 font-medium', 'border-indigo-600 text-indigo-700' => $tab === $key, 'border-transparent text-gray-500 hover:text-gray-700' => $tab !== $key])>
                        {{ $label }}
                        @if ($key === 'tarefas' && $myOpen)<span class="ms-1 rounded-full bg-indigo-100 px-1.5 text-xs text-indigo-700">{{ $myOpen }} minha(s)</span>@endif
                        @if ($key === 'tarefas' && $overdueAll)<span class="ms-1 rounded-full bg-red-100 px-1.5 text-xs text-red-700">{{ $overdueAll }} atrasada(s)</span>@endif
                    </a>
                @endforeach
            </nav>

            @if ($tab === 'reunioes')
                <form method="GET" class="flex gap-2">
                    <input type="hidden" name="aba" value="reunioes">
                    <input name="q" type="search" value="{{ request('q') }}" placeholder="Buscar no assunto, nas decisões ou na ata" class="form-control max-w-md">
                    <button class="btn-secondary">Buscar</button>
                </form>

                <div class="card overflow-hidden rounded-lg">
                    <ul class="divide-y divide-gray-100">
                        @forelse ($meetings as $m)
                            <li>
                                <a href="{{ route('meetings.show', $m) }}" class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 hover:bg-gray-50">
                                    <div class="min-w-0">
                                        <div class="font-medium text-gray-900">{{ $m->title }}</div>
                                        <div class="text-xs text-gray-500">{{ $m->held_at->translatedFormat('D, d/m/Y H:i') }}{{ $m->location ? " · {$m->location}" : '' }}</div>
                                    </div>
                                    <div class="flex flex-wrap gap-2 text-xs">
                                        @if ($m->tasks_count)
                                            <span class="badge bg-gray-100 text-gray-700">{{ $m->tasks_count - $m->open_tasks_count }}/{{ $m->tasks_count }} tarefa(s) feitas</span>
                                        @endif
                                        @if ($m->overdue_tasks_count)
                                            <span class="badge bg-red-100 text-red-800">{{ $m->overdue_tasks_count }} atrasada(s)</span>
                                        @endif
                                    </div>
                                </a>
                            </li>
                        @empty
                            <li class="px-5 py-12 text-center text-sm text-gray-500">
                                Nenhuma reunião registrada{{ request('q') ? ' com essa busca' : '' }}.
                                @if ($manages && ! request('q')) Registre a próxima reunião de diretoria com as decisões e as tarefas. @endif
                            </li>
                        @endforelse
                    </ul>
                </div>
                {{ $meetings->links() }}
            @else
                <form method="GET" class="card flex flex-wrap items-end gap-3 rounded-lg p-4">
                    <input type="hidden" name="aba" value="tarefas">
                    <div>
                        <label for="situacao" class="form-label">Situação</label>
                        <select id="situacao" name="situacao" class="form-control">
                            @foreach (['pendentes' => 'Pendentes', 'atrasadas' => 'Atrasadas', 'concluidas' => 'Concluídas', 'todas' => 'Todas'] as $key => $label)
                                <option value="{{ $key }}" @selected(request('situacao', 'pendentes') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    @if ($manages)
                        <div>
                            <label for="responsavel" class="form-label">Responsável</label>
                            <select id="responsavel" name="responsavel" class="form-control">
                                <option value="">Todos</option>
                                @foreach ($people as $p)
                                    <option value="{{ $p->id }}" @selected((string) request('responsavel') === (string) $p->id)>{{ $p->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <button class="btn-primary">Filtrar</button>
                </form>

                <div class="card overflow-hidden rounded-lg">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                                <tr>
                                    <th class="px-4 py-3">Tarefa</th>
                                    <th class="px-4 py-3">Responsável</th>
                                    <th class="px-4 py-3">Prazo</th>
                                    <th class="px-4 py-3"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @forelse ($tasks as $task)
                                    @include('meetings._task-row', ['task' => $task, 'showMeeting' => true])
                                @empty
                                    <tr><td colspan="4" class="px-4 py-12 text-center text-gray-500">Nenhuma tarefa aqui. 🎉</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
