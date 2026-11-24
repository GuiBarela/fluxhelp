<x-app-layout>
    <x-slot name="title">Auditoria</x-slot>
    <x-slot name="header">
        <div>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Auditoria</h2>
            <p class="mt-1 text-sm text-gray-500">Quem criou, alterou ou excluiu usuários, setores, permissões, configurações e cadastros, e as entradas no painel. Guardado por 1 ano.</p>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto space-y-4 px-4 sm:px-6 lg:px-8">
            @if ($failedToday >= 5)
                <p class="rounded-md border border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-900">
                    ⚠ {{ $failedToday }} tentativas de login com erro hoje.
                    <a href="{{ route('admin.audit.index', ['evento' => 'login_falhou', 'de' => today()->toDateString()]) }}" class="underline">Ver quais</a>
                </p>
            @endif

            <form method="GET" class="card grid gap-3 rounded-lg p-4 sm:grid-cols-3 lg:grid-cols-7">
                <div class="lg:col-span-2">
                    <label for="busca" class="form-label">Buscar</label>
                    <input id="busca" name="busca" value="{{ $filters['busca'] ?? '' }}" placeholder="Nome, e-mail, configuração…" class="form-control">
                </div>
                <div>
                    <label for="usuario" class="form-label">Quem fez</label>
                    <select id="usuario" name="usuario" class="form-control">
                        <option value="">Todos</option>
                        @foreach ($users as $u)
                            <option value="{{ $u->id }}" @selected((string) ($filters['usuario'] ?? '') === (string) $u->id)>{{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="tipo" class="form-label">O quê</label>
                    <select id="tipo" name="tipo" class="form-control">
                        <option value="">Tudo</option>
                        @foreach ($types as $t)
                            <option value="{{ $t }}" @selected(($filters['tipo'] ?? '') === $t)>{{ $t }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="evento" class="form-label">Ação</label>
                    <select id="evento" name="evento" class="form-control">
                        <option value="">Todas</option>
                        @foreach (\App\Models\AuditLog::EVENTS as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['evento'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="de" class="form-label">De</label>
                    <input id="de" name="de" type="date" max="9999-12-31" value="{{ $filters['de'] ?? '' }}" class="form-control">
                </div>
                <div>
                    <label for="ate" class="form-label">Até</label>
                    <input id="ate" name="ate" type="date" max="9999-12-31" value="{{ $filters['ate'] ?? '' }}" class="form-control">
                </div>
                <div class="flex items-end gap-2 sm:col-span-3 lg:col-span-7 lg:justify-end">
                    <a href="{{ route('admin.audit.index') }}" class="btn-secondary">Limpar</a>
                    <button class="btn-primary">Filtrar</button>
                </div>
            </form>

            <div class="card overflow-hidden rounded-lg">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Quando</th>
                                <th class="px-4 py-3">Quem</th>
                                <th class="px-4 py-3">Ação</th>
                                <th class="px-4 py-3">Detalhes</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($logs as $log)
                                <tr @class(['align-top', 'bg-red-50/50' => $log->event === 'login_falhou'])>
                                    <td class="whitespace-nowrap px-4 py-3 text-gray-600">{{ $log->created_at->format('d/m/Y H:i:s') }}</td>
                                    <td class="whitespace-nowrap px-4 py-3">
                                        <span class="text-gray-900">{{ $log->user_name ?? 'Sistema' }}</span>
                                        @if ($log->ip)<span class="block text-xs text-gray-400">{{ $log->ip }}</span>@endif
                                    </td>
                                    <td class="px-4 py-3">
                                        <span @class(['badge',
                                            'bg-green-100 text-green-800' => $log->event === 'criado',
                                            'bg-sky-100 text-sky-800' => $log->event === 'alterado',
                                            'bg-red-100 text-red-800' => in_array($log->event, ['excluido', 'login_falhou'], true),
                                            'bg-gray-100 text-gray-700' => in_array($log->event, ['login', 'logout', 'senha_redefinida'], true)])>{{ $log->eventLabel() }}</span>
                                        @if ($log->subject_type)<span class="ms-1 text-gray-700">{{ $log->subject_type }}</span>@endif
                                        @if ($log->subject_label)<span class="block text-xs text-gray-500">{{ $log->subject_label }}</span>@endif
                                    </td>
                                    <td class="px-4 py-3">
                                        @if ($log->changes)
                                            <ul class="space-y-0.5 text-xs">
                                                @foreach ($log->changes as $field => [$before, $after])
                                                    <li>
                                                        <span class="font-mono text-gray-500">{{ $field }}</span>:
                                                        @if ($log->event === 'alterado')<span class="text-red-700 line-through">{{ Str::limit((string) ($before ?? '—'), 80) }}</span> → @endif
                                                        <span class="text-green-800">{{ Str::limit((string) ($after ?? '—'), 80) }}</span>
                                                    </li>
                                                @endforeach
                                            </ul>
                                        @else
                                            <span class="text-gray-400">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="px-4 py-12 text-center text-gray-500">Nada registrado com esses filtros.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{ $logs->links() }}
        </div>
    </div>
</x-app-layout>
