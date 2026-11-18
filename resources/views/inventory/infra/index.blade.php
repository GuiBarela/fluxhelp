@php
    use App\Models\Domain;
    $dateClass = fn ($d) => match (Domain::urgency($d)) {
        'vencido' => 'font-semibold text-red-600',
        'proximo' => 'font-semibold text-amber-600',
        default => 'text-gray-700',
    };
@endphp

<x-inventory-layout title="Servidores e domínios">
    <form method="GET" class="flex flex-wrap items-center gap-3">
        <input name="q" type="search" value="{{ request('q') }}" placeholder="Buscar por hostname, IP, função ou domínio" aria-label="Buscar" class="form-control max-w-md">
        <button class="btn-secondary">Buscar</button>
    </form>

    {{-- Servidores --}}
    <section class="card overflow-hidden rounded-lg">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-5 py-3">
            <h3 class="font-semibold text-gray-800">Servidores <span class="text-sm font-normal text-gray-500">({{ $servers->count() }})</span></h3>
            <a href="{{ route('servers.create') }}" class="btn-primary">+ Servidor</a>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-4 py-3">Hostname</th>
                        <th class="px-4 py-3">IP</th>
                        <th class="px-4 py-3">Funções</th>
                        <th class="px-4 py-3">Domínio AD</th>
                        <th class="px-4 py-3">Sistema</th>
                        <th class="px-4 py-3">Tipo / local</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($servers as $s)
                        <tr class="align-top hover:bg-gray-50">
                            <td class="px-4 py-3 font-mono font-medium text-gray-900">{{ $s->hostname }}</td>
                            <td class="px-4 py-3 font-mono text-gray-700">{{ $s->ip_address ?? '—' }}</td>
                            <td class="px-4 py-3 text-gray-700">{{ $s->roles ?? '—' }}</td>
                            <td class="px-4 py-3 text-gray-700">{{ $s->domain ?? '—' }}</td>
                            <td class="px-4 py-3 text-gray-700">{{ $s->operating_system ?? '—' }}</td>
                            <td class="px-4 py-3 text-gray-700">{{ $s->kindLabel() }}@if($s->location)<div class="text-xs text-gray-500">{{ $s->location }}</div>@endif</td>
                            <td class="px-4 py-3"><span class="badge {{ $s->statusClasses() }}">{{ $s->statusLabel() }}</span></td>
                            <td class="px-4 py-3 text-right"><a href="{{ route('servers.edit', $s) }}" class="link">Editar</a></td>
                        </tr>
                        @if ($s->notes)
                            <tr><td colspan="8" class="bg-gray-50/60 px-4 pb-3 pt-0 text-xs text-gray-600">{!! nl2br(e($s->notes)) !!}</td></tr>
                        @endif
                    @empty
                        <tr><td colspan="8" class="px-4 py-10 text-center text-gray-500">Nenhum servidor cadastrado.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- Domínios --}}
    <section class="card overflow-hidden rounded-lg">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-5 py-3">
            <h3 class="font-semibold text-gray-800">Domínios <span class="text-sm font-normal text-gray-500">({{ $domains->count() }})</span></h3>
            <a href="{{ route('domains.create') }}" class="btn-primary">+ Domínio</a>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-4 py-3">Domínio</th>
                        <th class="px-4 py-3">Tipo</th>
                        <th class="px-4 py-3">Registro / DNS</th>
                        <th class="px-4 py-3">Vence em</th>
                        <th class="px-4 py-3">Certificado SSL</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($domains as $d)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3 font-mono font-medium text-gray-900">
                                {{ $d->name }}
                                @if ($d->needsAttention())<span class="badge ms-1 bg-red-100 text-red-700">Atenção</span>@endif
                            </td>
                            <td class="px-4 py-3 text-gray-700">{{ $d->kindLabel() }}</td>
                            <td class="px-4 py-3 text-gray-700">{{ $d->registrar ?? '—' }}@if($d->dns_provider)<div class="text-xs text-gray-500">DNS: {{ $d->dns_provider }}</div>@endif</td>
                            <td class="px-4 py-3 whitespace-nowrap {{ $dateClass($d->expires_at) }}">{{ $d->expires_at?->format('d/m/Y') ?? '—' }}</td>
                            <td class="px-4 py-3 whitespace-nowrap {{ $dateClass($d->ssl_expires_at) }}">{{ $d->ssl_expires_at?->format('d/m/Y') ?? '—' }}</td>
                            <td class="px-4 py-3 text-right"><a href="{{ route('domains.edit', $d) }}" class="link">Editar</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-gray-500">Nenhum domínio cadastrado.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="border-t border-gray-100 px-5 py-2 text-xs text-gray-500">
            Datas em <span class="font-semibold text-amber-600">laranja</span> vencem em até {{ Domain::WARN_DAYS }} dias; em <span class="font-semibold text-red-600">vermelho</span> já venceram.
        </p>
    </section>

    <p class="text-xs text-gray-500">🔒 Não anote senhas aqui. Guarde credenciais de acesso num gerenciador de senhas da empresa.</p>
</x-inventory-layout>
