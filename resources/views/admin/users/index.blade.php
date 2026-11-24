@php use App\Enums\Role; @endphp

<x-app-layout>
    <x-slot name="title">Usuários</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Usuários</h2>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('admin.users.import') }}" class="btn-secondary">⇪ Importar planilha</a>
                <a href="{{ route('admin.users.create') }}" class="btn-primary">+ Novo usuário</a>
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            <form method="GET" class="card flex flex-wrap items-end gap-3 rounded-lg p-4">
                <div class="grow">
                    <label for="q" class="form-label">Buscar</label>
                    <input id="q" name="q" type="search" value="{{ request('q') }}" placeholder="Nome, e-mail ou setor" class="form-control">
                </div>
                <div>
                    <label for="setor" class="form-label">Setor</label>
                    <select id="setor" name="setor" class="form-control">
                        <option value="">Todos</option>
                        @foreach ($sectors as $sector)
                            <option value="{{ $sector->id }}" @selected((string) request('setor') === (string) $sector->id)>{{ $sector->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="role" class="form-label">Perfil</label>
                    <select id="role" name="role" class="form-control">
                        <option value="">Todos</option>
                        @foreach (Role::cases() as $r)
                            <option value="{{ $r->value }}" @selected(request('role') === $r->value)>{{ $r->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="btn-primary">Filtrar</button>
            </form>

            <div class="card overflow-hidden rounded-lg">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Nome</th>
                                <th class="px-4 py-3">Setor</th>
                                <th class="px-4 py-3">Perfil</th>
                                <th class="px-4 py-3">Situação</th>
                                <th class="px-4 py-3 text-right">Abertos / Atribuídos</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($users as $user)
                                <tr @class(['hover:bg-gray-50', 'opacity-60' => ! $user->active])>
                                    <td class="px-4 py-3">
                                        <div class="font-medium text-gray-900">{{ $user->name }}</div>
                                        <div class="text-xs text-gray-500">{{ $user->email }}</div>
                                    </td>
                                    <td class="px-4 py-3 text-gray-700">{{ $user->sector?->name ?? 'Sem setor' }}</td>
                                    <td class="px-4 py-3">
                                        <span @class([
                                            'badge',
                                            'bg-gray-100 text-gray-700' => $user->role === Role::Usuario,
                                            'bg-purple-100 text-purple-700' => $user->role === Role::Admin,
                                            'bg-indigo-600 text-white' => $user->role === Role::SuperAdmin,
                                        ])>{{ $user->role->label() }}</span>
                                    </td>
                                    <td class="px-4 py-3">
                                        @if ($user->active)
                                            <span class="badge bg-green-100 text-green-700">Ativo</span>
                                        @else
                                            <span class="badge bg-red-100 text-red-700">Inativo</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right text-gray-700">{{ $user->requested_tickets_count }} / {{ $user->assigned_tickets_count }}</td>
                                    <td class="px-4 py-3 text-right">
                                        @if ($user->isSuperAdmin() && ! Auth::user()->isSuperAdmin())
                                            <span class="text-xs text-gray-400" title="Só um superadministrador altera esta conta">🔒</span>
                                        @else
                                            <a href="{{ route('admin.users.edit', $user) }}" class="link">Editar</a>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-4 py-12 text-center text-gray-500">Nenhum usuário encontrado.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div>{{ $users->links() }}</div>
        </div>
    </div>
</x-app-layout>
