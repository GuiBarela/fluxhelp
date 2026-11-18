@php
    use App\Enums\TicketPriority;
    use App\Enums\TicketStatus;
    $isStaff = Auth::user()->isStaff();
@endphp

<x-app-layout>
    <x-slot name="title">Chamados</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ $isStaff ? 'Chamados' : 'Meus chamados' }}
            </h2>
            @can('chamados.abrir')
                <a href="{{ route('tickets.create') }}" class="btn-primary">+ Abrir chamado</a>
            @endcan
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">

            {{-- Filtros --}}
            <form method="GET" class="card rounded-lg p-4">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
                    <div class="lg:col-span-2">
                        <label for="q" class="form-label">Buscar</label>
                        <input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" placeholder="Título ou nº do chamado" class="form-control">
                    </div>

                    <div>
                        <label for="status" class="form-label">Status</label>
                        <select id="status" name="status" class="form-control">
                            <option value="ativos" @selected($filters['status'] === 'ativos')>Em aberto (todos ativos)</option>
                            <option value="atrasados" @selected($filters['status'] === 'atrasados')>Atrasados</option>
                            @foreach (TicketStatus::cases() as $s)
                                <option value="{{ $s->value }}" @selected($filters['status'] === $s->value)>{{ $s->label() }}</option>
                            @endforeach
                            <option value="todos" @selected($filters['status'] === 'todos')>Todos</option>
                        </select>
                    </div>

                    <div>
                        <label for="priority" class="form-label">Prioridade</label>
                        <select id="priority" name="priority" class="form-control">
                            <option value="">Todas</option>
                            @foreach (TicketPriority::cases() as $p)
                                <option value="{{ $p->value }}" @selected(($filters['priority'] ?? '') === $p->value)>{{ $p->label() }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="category" class="form-label">Categoria</label>
                        <select id="category" name="category" class="form-control">
                            <option value="">Todas</option>
                            @foreach ($categories as $c)
                                <option value="{{ $c->id }}" @selected((string) ($filters['category'] ?? '') === (string) $c->id)>{{ $c->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    @if ($isStaff)
                        <div>
                            <label for="assignee" class="form-label">Responsável</label>
                            <select id="assignee" name="assignee" class="form-control">
                                <option value="">Qualquer</option>
                                <option value="meus" @selected(($filters['assignee'] ?? '') === 'meus')>Atribuídos a mim</option>
                                <option value="nenhum" @selected(($filters['assignee'] ?? '') === 'nenhum')>Sem responsável</option>
                                @foreach ($staff as $s)
                                    <option value="{{ $s->id }}" @selected(($filters['assignee'] ?? '') === (string) $s->id)>{{ $s->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                </div>

                <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-2">
                        <label for="sort" class="text-sm text-gray-600">Ordenar por</label>
                        <select id="sort" name="sort" class="form-control w-auto py-1">
                            <option value="recentes" @selected(($filters['sort'] ?? '') === 'recentes')>Atualização recente</option>
                            <option value="prioridade" @selected(($filters['sort'] ?? '') === 'prioridade')>Prioridade</option>
                            <option value="prazo" @selected(($filters['sort'] ?? '') === 'prazo')>Prazo (SLA)</option>
                        </select>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <x-export-links route="tickets.export" class="me-2" />
                        <a href="{{ route('tickets.index') }}" class="btn-secondary">Limpar</a>
                        <button type="submit" class="btn-primary">Filtrar</button>
                    </div>
                </div>
            </form>

            {{-- Tabela --}}
            <div class="card overflow-hidden rounded-lg">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Chamado</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3">Prioridade</th>
                                @if ($isStaff)
                                    <th class="px-4 py-3">Solicitante</th>
                                @endif
                                <th class="px-4 py-3">Responsável</th>
                                <th class="px-4 py-3">Prazo</th>
                                <th class="px-4 py-3">Atualizado</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($tickets as $ticket)
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-3 min-w-[16rem]">
                                        <a href="{{ route('tickets.show', $ticket) }}" class="block max-w-md">
                                            <span class="text-gray-400">{{ $ticket->number }}</span>
                                            <span class="font-medium text-gray-900 hover:text-indigo-700">{{ $ticket->title }}</span>
                                            <span class="block text-xs text-gray-500">{{ $ticket->category?->name ?? 'Sem categoria' }}</span>
                                        </a>
                                    </td>
                                    <td class="px-4 py-3"><x-status-badge :status="$ticket->status" /></td>
                                    <td class="px-4 py-3"><x-priority-badge :priority="$ticket->priority" /></td>
                                    @if ($isStaff)
                                        <td class="px-4 py-3 whitespace-nowrap text-gray-700">{{ $ticket->requester->name }}</td>
                                    @endif
                                    <td class="px-4 py-3 whitespace-nowrap text-gray-700">{{ $ticket->assignee?->name ?? '—' }}</td>
                                    <td class="px-4 py-3"><x-due-date :ticket="$ticket" /></td>
                                    <td class="px-4 py-3 whitespace-nowrap text-gray-500" title="{{ $ticket->updated_at->format('d/m/Y H:i') }}">
                                        {{ $ticket->updated_at->diffForHumans() }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="px-4 py-12 text-center text-gray-500">
                                        Nenhum chamado encontrado com esses filtros.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div>{{ $tickets->links() }}</div>
        </div>
    </div>
</x-app-layout>
