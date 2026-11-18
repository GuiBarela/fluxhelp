<x-app-layout>
    <x-slot name="title">Funcionários</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Funcionários</h2>
                <p class="mt-1 text-sm text-gray-500">Contatos, setores e ramais da empresa.</p>
            </div>
            @if ($canManage)
                <a href="{{ route('employees.create') }}" class="btn-primary">+ Novo funcionário</a>
            @endif
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            <form method="GET" class="card flex flex-wrap items-end gap-3 rounded-lg p-4">
                <div class="min-w-[14rem] grow">
                    <label for="q" class="form-label">Buscar</label>
                    <input id="q" name="q" type="search" value="{{ request('q') }}" placeholder="Nome, e-mail, cargo ou ramal" class="form-control">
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
                @if ($canManage)
                    <label class="inline-flex items-center gap-2 pb-2 text-sm text-gray-700">
                        <input type="checkbox" name="inativos" value="1" @checked(request()->boolean('inativos')) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        Incluir inativos
                    </label>
                @endif
                <button class="btn-primary">Filtrar</button>
                <x-export-links route="employees.export" class="ms-auto pb-2" />
            </form>

            <div class="card overflow-hidden rounded-lg">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Nome</th>
                                <th class="px-4 py-3">Setor</th>
                                <th class="px-4 py-3">E-mail</th>
                                <th class="px-4 py-3">Nº corporativo</th>
                                <th class="px-4 py-3">Ramal</th>
                                @if ($canManage)<th class="px-4 py-3"></th>@endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($employees as $e)
                                <tr @class(['hover:bg-gray-50', 'opacity-60' => ! $e->active])>
                                    <td class="px-4 py-3">
                                        <div class="font-medium text-gray-900">{{ $e->name }}
                                            @unless ($e->active)<span class="badge ms-1 bg-red-100 text-red-700">Inativo</span>@endunless
                                        </div>
                                        <div class="text-xs text-gray-500">{{ $e->job_title }}</div>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap text-gray-700">{{ $e->department ?? '—' }}</td>
                                    <td class="px-4 py-3">
                                        @if ($e->email)<a href="mailto:{{ $e->email }}" class="link font-normal">{{ $e->email }}</a>@else — @endif
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        @if ($e->phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $e->phone) }}" class="text-gray-700 hover:text-indigo-700">{{ $e->phone }}</a>@else — @endif
                                    </td>
                                    <td class="px-4 py-3">
                                        @if ($e->extension)<span class="rounded bg-gray-100 px-2 py-0.5 font-mono text-gray-800">{{ $e->extension }}</span>@else — @endif
                                    </td>
                                    @if ($canManage)
                                        <td class="px-4 py-3 text-right"><a href="{{ route('employees.edit', $e) }}" class="link">Editar</a></td>
                                    @endif
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-4 py-12 text-center text-gray-500">Nenhum funcionário encontrado.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div>{{ $employees->links() }}</div>

            @unless ($canManage)
                <p class="text-xs text-gray-500">Encontrou algum dado desatualizado? Avise o RH.</p>
            @endunless
        </div>
    </div>
</x-app-layout>
