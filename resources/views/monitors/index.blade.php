<x-app-layout>
    <x-slot name="title">Monitoramento</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Monitoramento</h2>
                <p class="mt-1 text-sm text-gray-500">
                    Testes automáticos a cada minuto. Depois de {{ \App\Models\Monitor::DOWN_AFTER }} falhas seguidas, o painel abre um incidente para a TI e
                    publica o aviso no topo; quando volta, resolve os dois sozinho.
                </p>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('services.index') }}" class="btn-secondary">Mapa de serviços</a>
                <a href="{{ route('monitors.create') }}" class="btn-primary">+ Novo monitor</a>
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="card overflow-hidden rounded-lg">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Monitor</th>
                                <th class="px-4 py-3">Situação</th>
                                <th class="px-4 py-3">Último teste</th>
                                <th class="px-4 py-3">Serviço</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($monitors as $monitor)
                                <tr @class(['bg-red-50/60' => $monitor->status === 'fora', 'opacity-50' => ! $monitor->active])>
                                    <td class="px-4 py-3">
                                        <div class="font-medium text-gray-900">{{ $monitor->name }} @unless ($monitor->active)<span class="badge bg-gray-200 text-gray-600">pausado</span>@endunless</div>
                                        <div class="text-xs text-gray-500">{{ \App\Models\Monitor::TYPES[$monitor->type] }} · {{ $monitor->targetLabel() }}</div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <span class="badge {{ $monitor->statusClasses() }}">{{ $monitor->statusLabel() }}</span>
                                        @if ($monitor->status_changed_at)<div class="text-xs text-gray-500">desde {{ $monitor->status_changed_at->format('d/m H:i') }}</div>@endif
                                        @if ($monitor->ticket)<a href="{{ route('tickets.show', $monitor->ticket) }}" class="link text-xs">{{ $monitor->ticket->number }}</a>@endif
                                    </td>
                                    <td class="px-4 py-3 text-gray-700">
                                        @if ($monitor->last_checked_at)
                                            {{ $monitor->last_checked_at->format('H:i') }}
                                            @if ($monitor->latency_ms !== null)<span class="text-xs text-gray-500">· {{ $monitor->latency_ms === 0 ? '<1' : $monitor->latency_ms }} ms</span>@endif
                                            @if ($monitor->last_error)<div class="text-xs text-red-600">{{ Str::limit($monitor->last_error, 60) }} ({{ $monitor->failures }}× seguidas)</div>@endif
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="px-4 py-3">
                                        @if ($monitor->service)<a href="{{ route('services.show', $monitor->service) }}" class="link">{{ $monitor->service->name }}</a>@else — @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
                                        <form method="POST" action="{{ route('monitors.test', $monitor) }}" class="inline">
                                            @csrf
                                            <button class="link">Testar agora</button>
                                        </form>
                                        · <a href="{{ route('monitors.edit', $monitor) }}" class="link">Editar</a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-4 py-12 text-center text-gray-500">Nenhum monitor. Sugestões: ping no servidor, porta 443 do firewall, site do sistema da empresa.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script>setTimeout(() => location.reload(), 60000);</script>
</x-app-layout>
