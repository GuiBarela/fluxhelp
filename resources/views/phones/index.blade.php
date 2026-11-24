<x-app-layout>
    <x-slot name="title">Celulares</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">📱 Celulares</h2>
                <p class="mt-1 text-sm text-gray-500">Aparelhos da empresa: linha, IMEI, a conta configurada e com quem está. Toda alteração fica no histórico.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('phones.logs') }}" class="btn-secondary">Histórico de acessos</a>
                <a href="{{ route('phones.export', array_merge(['format' => 'xlsx'], request()->query())) }}" class="btn-secondary">Baixar planilha</a>
                <a href="{{ route('phones.create') }}" class="btn-primary">+ Novo celular</a>
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto space-y-4 px-4 sm:px-6 lg:px-8">
            <form method="GET" class="card flex flex-wrap items-end gap-3 rounded-lg p-4">
                <div class="min-w-[14rem] grow">
                    <label for="q" class="form-label">Buscar</label>
                    <input id="q" name="q" type="search" value="{{ request('q') }}" placeholder="Modelo, número, IMEI, e-mail ou com quem está" class="form-control">
                </div>
                <div>
                    <label for="marca" class="form-label">Marca</label>
                    <select id="marca" name="marca" class="form-control" onchange="this.form.submit()">
                        <option value="">Todas ({{ $total }})</option>
                        @foreach ($brands as $brand => $count)
                            <option value="{{ $brand }}" @selected(request('marca') === $brand)>{{ $brand }} ({{ $count }})</option>
                        @endforeach
                    </select>
                </div>
                @if (request()->hasAny(['q', 'marca']))
                    <a href="{{ route('phones.index') }}" class="btn-secondary">Limpar</a>
                @endif
                <button class="btn-primary">Filtrar</button>
            </form>

            <div class="card overflow-hidden rounded-lg">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Aparelho</th>
                                <th class="px-4 py-3">Número</th>
                                <th class="px-4 py-3">IMEI</th>
                                <th class="px-4 py-3">Conta</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($phones as $p)
                                <tr class="align-top hover:bg-gray-50">
                                    <td class="px-4 py-3">
                                        <div class="font-medium text-gray-900">{{ $p->brand }} {{ $p->model }}</div>
                                        <div class="text-xs text-gray-500">{{ collect([$p->color, $p->employee?->name ? 'com '.$p->employee->name : null])->filter()->join(' · ') }}</div>
                                        @if ($p->notes)<div class="mt-0.5 max-w-xs truncate text-xs text-gray-400" title="{{ $p->notes }}">{{ $p->notes }}</div>@endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 tabular-nums text-gray-800">{{ $p->phone_number ?? '—' }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 font-mono text-xs text-gray-700">
                                        {{ $p->imei ?? '—' }}
                                        @if ($p->imei2)<div class="text-gray-500">{{ $p->imei2 }}</div>@endif
                                    </td>
                                    <td class="px-4 py-3 text-gray-700">
                                        {{ $p->email ?? '—' }}
                                        @if ($p->recovery_email)<div class="text-xs text-gray-500">recuperação: {{ $p->recovery_email }}</div>@endif
                                    </td>
                                    <td class="px-4 py-3 text-right"><a href="{{ route('phones.edit', $p) }}" class="link">Editar</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-4 py-12 text-center text-gray-500">
                                    {{ request()->hasAny(['q', 'marca']) ? 'Nenhum celular com esses filtros.' : 'Nenhum celular cadastrado.' }}
                                    <a href="{{ route('phones.create') }}" class="link">Cadastrar</a>
                                </td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div>{{ $phones->links() }}</div>

        </div>
    </div>
</x-app-layout>
