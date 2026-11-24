@php
    use App\Models\SectorRequest;
@endphp

<x-app-layout>
    <x-slot name="title">Pedidos aos setores</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Pedidos aos setores</h2>
                <p class="mt-1 text-sm text-gray-500">Peça ao RH, ao Financeiro, à Manutenção… Cada setor tem a sua fila e o seu prazo. Problemas de TI continuam em Chamados.</p>
            </div>
            <div class="flex gap-2">
                @if ($manages)
                    <a href="{{ route('sector-requests.types') }}" class="btn-secondary">Tipos de pedido</a>
                @endif
                <a href="{{ route('sector-requests.create') }}" class="btn-primary">+ Novo pedido</a>
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8">
            <nav class="flex gap-2 border-b border-gray-200 text-sm">
                <a href="{{ route('sector-requests.index') }}" @class(['-mb-px border-b-2 px-3 py-2 font-medium', 'border-indigo-600 text-indigo-700' => $tab === 'meus', 'border-transparent text-gray-500 hover:text-gray-700' => $tab !== 'meus'])>Meus pedidos</a>
                @if ($attends)
                    <a href="{{ route('sector-requests.index', ['aba' => 'fila']) }}" @class(['-mb-px border-b-2 px-3 py-2 font-medium', 'border-indigo-600 text-indigo-700' => $tab === 'fila', 'border-transparent text-gray-500 hover:text-gray-700' => $tab !== 'fila'])>
                        Fila do {{ Auth::user()->isAdmin() ? 'setor' : 'meu setor' }}
                        @if ($queue['unassigned'])<span class="ms-1 rounded-full bg-indigo-100 px-1.5 text-xs text-indigo-700">{{ $queue['unassigned'] }} sem responsável</span>@endif
                        @if ($queue['overdue'])<span class="ms-1 rounded-full bg-red-100 px-1.5 text-xs text-red-700">{{ $queue['overdue'] }} atrasado(s)</span>@endif
                    </a>
                @endif
            </nav>

            <form method="GET" class="card flex flex-wrap items-end gap-3 rounded-lg p-4">
                <input type="hidden" name="aba" value="{{ $tab }}">
                <div class="min-w-[12rem] grow">
                    <label for="q" class="form-label">Buscar</label>
                    <input id="q" name="q" type="search" value="{{ request('q') }}" placeholder="Nº ou assunto" class="form-control">
                </div>
                <div>
                    <label for="situacao" class="form-label">Situação</label>
                    <select id="situacao" name="situacao" class="form-control">
                        <option value="ativos">Em aberto</option>
                        @foreach (SectorRequest::STATUSES as $key => [$label])
                            <option value="{{ $key }}" @selected(request('situacao') === $key)>{{ $label }}</option>
                        @endforeach
                        <option value="todos" @selected(request('situacao') === 'todos')>Todos</option>
                    </select>
                </div>
                @if ($tab === 'fila')
                    <div>
                        <label for="responsavel" class="form-label">Responsável</label>
                        <select id="responsavel" name="responsavel" class="form-control">
                            <option value="">Qualquer um</option>
                            <option value="eu" @selected(request('responsavel') === 'eu')>Comigo</option>
                            <option value="ninguem" @selected(request('responsavel') === 'ninguem')>Sem responsável</option>
                        </select>
                    </div>
                    @if ($sectors->isNotEmpty())
                        <div>
                            <label for="setor" class="form-label">Setor</label>
                            <select id="setor" name="setor" class="form-control">
                                <option value="">Todos</option>
                                @foreach ($sectors as $s)
                                    <option value="{{ $s->id }}" @selected((string) request('setor') === (string) $s->id)>{{ $s->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                @endif
                <button class="btn-primary">Filtrar</button>
            </form>

            <div class="card overflow-hidden rounded-lg">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Pedido</th>
                                <th class="px-4 py-3">{{ $tab === 'fila' ? 'Quem pediu' : 'Setor' }}</th>
                                <th class="px-4 py-3">Situação</th>
                                <th class="px-4 py-3">Responsável</th>
                                <th class="px-4 py-3 text-right">Prazo</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($requests as $r)
                                <tr class="align-top hover:bg-gray-50">
                                    <td class="px-4 py-3">
                                        <a href="{{ route('sector-requests.show', $r) }}" class="font-medium text-gray-900 hover:text-indigo-700"><span class="text-gray-400">{{ $r->number }}</span> {{ $r->title }}</a>
                                        <div class="text-xs text-gray-500">{{ $r->type?->name }} · {{ $r->created_at->format('d/m/Y H:i') }}</div>
                                    </td>
                                    <td class="px-4 py-3 text-gray-700">{{ $tab === 'fila' ? ($r->requester?->name ?? '—') : $r->sector->name }}</td>
                                    <td class="px-4 py-3"><span class="badge {{ $r->badgeClasses() }}">{{ $r->statusLabel() }}</span></td>
                                    <td class="px-4 py-3 text-gray-700">{{ $r->assignee?->name ?? '—' }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">
                                        @if ($r->due_at && $r->isActive())
                                            <span @class(['font-semibold text-red-600' => $r->isOverdue(), 'text-gray-700' => ! $r->isOverdue()])>{{ $r->due_at->format('d/m H:i') }}</span>
                                        @else
                                            <span class="text-gray-400">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-4 py-12 text-center text-gray-500">
                                    {{ $tab === 'fila' ? 'Nenhum pedido na fila.' : 'Você ainda não fez pedidos.' }}
                                    @if ($tab === 'meus') <a href="{{ route('sector-requests.create') }}" class="link">Fazer um pedido</a> @endif
                                </td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            {{ $requests->links() }}
        </div>
    </div>
</x-app-layout>
