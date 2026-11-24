@php
    use App\Enums\TicketPriority;
    use App\Enums\TicketStatus;
    $isStaff = Auth::user()->isStaff();
    // Fila ativa: os filtros da tela batem com os da fila (sem contar página e vazios).
    $current = collect(request()->only(['q', 'status', 'priority', 'category', 'assignee', 'sort']))->filter(fn ($v) => filled($v))->sortKeys()->all();
    $isCurrent = fn (array $f) => collect($f)->filter(fn ($v) => filled($v))->sortKeys()->all() == $current;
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
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4" x-data="{ selected: [], all: false }">

            {{-- Filas: atalhos prontos + as salvas por você --}}
            @if ($views->isNotEmpty() || $isStaff)
                <div class="flex flex-wrap items-center gap-2" x-data="{ saving: false }">
                    @foreach ($views as $view)
                        <span @class([
                            'inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm transition',
                            'border-indigo-400 bg-indigo-50 text-indigo-800' => $isCurrent($view['filters']),
                            'border-gray-200 bg-white text-gray-700 hover:border-gray-300' => ! $isCurrent($view['filters']),
                        ])>
                            <a href="{{ route('tickets.index', $view['filters']) }}">{{ $view['name'] }}</a>
                            <span class="rounded-full bg-gray-100 px-1.5 text-xs tabular-nums text-gray-600">{{ $view['count'] }}</span>
                            @if ($view['id'])
                                <form method="POST" action="{{ route('tickets.views.destroy', $view['id']) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from('Remover a fila '.$view['name'].'?') }})">
                                    @csrf @method('DELETE')
                                    <button class="text-gray-400 hover:text-red-600" title="Remover esta fila" aria-label="Remover a fila {{ $view['name'] }}">×</button>
                                </form>
                            @endif
                        </span>
                    @endforeach

                    <button type="button" x-show="! saving" @click="saving = true; $nextTick(() => $refs.viewName.focus())" class="text-sm text-gray-500 hover:text-indigo-700">+ Salvar estes filtros como fila</button>
                    <form x-show="saving" x-cloak method="POST" action="{{ route('tickets.views.store') }}" class="flex items-center gap-2">
                        @csrf
                        <input type="hidden" name="query" value="{{ http_build_query($current) }}">
                        <input x-ref="viewName" name="name" required maxlength="60" placeholder="Nome da fila (ex.: Impressoras)" class="form-control w-56 py-1">
                        <button class="btn-primary py-1">Salvar</button>
                        <button type="button" @click="saving = false" class="text-sm text-gray-500">Cancelar</button>
                    </form>
                </div>
            @endif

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
                            <option value="em_risco" @selected($filters['status'] === 'em_risco')>Vencem nas próximas 2 horas</option>
                            <option value="sem_resposta" @selected($filters['status'] === 'sem_resposta')>Sem 1ª resposta (prazo vencido)</option>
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

            {{-- Ações em lote (equipe): aparecem quando algum chamado é marcado --}}
            @if ($isStaff)
                <form id="bulk-form" method="POST" action="{{ route('tickets.bulk') }}" x-show="selected.length" x-cloak
                      class="card sticky top-14 z-20 flex flex-wrap items-end gap-3 rounded-lg border border-indigo-200 p-4 lg:top-2"
                      onsubmit="return confirm('Aplicar as mudanças nos chamados marcados?')">
                    @csrf
                    <template x-for="id in selected" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
                    <div class="self-center text-sm font-medium text-indigo-800"><span x-text="selected.length"></span> marcado(s)</div>
                    <div>
                        <label for="bulk-assignee" class="form-label">Responsável</label>
                        <select id="bulk-assignee" name="assignee" class="form-control py-1">
                            <option value="">— não mudar —</option>
                            <option value="eu">Atribuir a mim</option>
                            <option value="nenhum">Tirar o responsável</option>
                            @foreach ($staff as $s)
                                <option value="{{ $s->id }}">{{ $s->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="bulk-status" class="form-label">Status</label>
                        <select id="bulk-status" name="status" class="form-control py-1">
                            <option value="">— não mudar —</option>
                            @foreach (TicketStatus::manageable() as $s)
                                <option value="{{ $s->value }}">{{ $s->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="bulk-priority" class="form-label">Prioridade</label>
                        <select id="bulk-priority" name="priority" class="form-control py-1">
                            <option value="">— não mudar —</option>
                            @foreach (TicketPriority::cases() as $p)
                                <option value="{{ $p->value }}">{{ $p->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="bulk-category" class="form-label">Categoria</label>
                        <select id="bulk-category" name="category_id" class="form-control py-1">
                            <option value="">— não mudar —</option>
                            @foreach ($categories as $c)
                                <option value="{{ $c->id }}">{{ $c->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex gap-2">
                        <button class="btn-primary py-1.5">Aplicar</button>
                        <button type="button" @click="selected = []; all = false" class="btn-secondary py-1.5">Desmarcar</button>
                    </div>
                </form>
            @endif

            {{-- Tabela --}}
            <div class="card overflow-hidden rounded-lg">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr>
                                @if ($isStaff)
                                    <th class="w-10 px-4 py-3">
                                        <input type="checkbox" x-model="all" aria-label="Marcar todos desta página"
                                               @change="selected = all ? @js($tickets->pluck('id')->all()) : []"
                                               class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                    </th>
                                @endif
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
                                <tr class="hover:bg-gray-50" :class="selected.includes({{ $ticket->id }}) && 'bg-indigo-50/60'">
                                    @if ($isStaff)
                                        <td class="px-4 py-3">
                                            <input type="checkbox" value="{{ $ticket->id }}" x-model.number="selected" aria-label="Marcar {{ $ticket->number }}"
                                                   class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                        </td>
                                    @endif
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
                                    <td colspan="8" class="px-4 py-12 text-center text-gray-500">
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
