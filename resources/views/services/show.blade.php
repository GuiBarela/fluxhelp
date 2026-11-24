@php
    [$label, $classes, $icon] = \App\Models\ItService::STATUS_LABELS[$status];
    $routes = ['servidor' => null, 'dominio' => null, 'ativo' => 'assets.show', 'contrato' => null, 'servico' => 'services.show'];
    $name = fn ($type, $m) => match ($type) {
        'servidor' => $m->hostname.($m->ip_address ? " ({$m->ip_address})" : ''),
        'ativo' => $m->label(),
        'contrato' => $m->name.($m->supplier ? " — {$m->supplier}" : ''),
        default => $m->name,
    };
@endphp

<x-app-layout>
    <x-slot name="title">{{ $service->name }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <a href="{{ route('services.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Mapa de serviços</a>
                <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $service->name }}</h2>
                <div class="mt-2 flex flex-wrap gap-2">
                    <span class="badge {{ $classes }}">{{ $icon }} {{ $label }}</span>
                    <span class="badge bg-gray-100 text-gray-700">Criticidade {{ Str::lower($service->criticalityLabel()) }}</span>
                </div>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('monitors.create', ['servico' => $service->id]) }}" class="btn-secondary">+ Monitor</a>
                <a href="{{ route('services.edit', $service) }}" class="btn-primary">Editar</a>
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-6xl mx-auto grid gap-6 px-4 sm:px-6 lg:grid-cols-3 lg:px-8">
            <div class="space-y-6 lg:col-span-2">
                @if ($service->description)
                    <section class="card rounded-lg p-5 text-sm text-gray-800">{!! nl2br(e($service->description)) !!}</section>
                @endif

                <section class="card rounded-lg p-5">
                    <h3 class="mb-3 font-semibold text-gray-800">Depende de</h3>
                    @forelse ($components as $type => $models)
                        <h4 class="mt-3 text-xs font-semibold uppercase tracking-wide text-gray-500 first:mt-0">{{ \App\Models\ItService::COMPONENT_TYPES[$type][1] }}</h4>
                        <ul class="mt-1 space-y-0.5 text-sm">
                            @foreach ($models as $m)
                                <li>
                                    @if ($routes[$type] && ($type !== 'ativo' || Gate::allows('inventario')))
                                        <a href="{{ route($routes[$type], $m) }}" class="link">{{ $name($type, $m) }}</a>
                                    @else
                                        {{ $name($type, $m) }}
                                    @endif
                                    @if ($type === 'servico')
                                        @php([$l, $c, $i] = \App\Models\ItService::STATUS_LABELS[$m->status()])
                                        <span class="badge {{ $c }}">{{ $i }} {{ $l }}</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @empty
                        <p class="text-sm text-gray-500">Nenhuma dependência cadastrada. <a href="{{ route('services.edit', $service) }}" class="link">Informar</a></p>
                    @endforelse
                </section>

                <section class="card overflow-hidden rounded-lg">
                    <h3 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Monitoramento</h3>
                    @forelse ($service->monitors as $monitor)
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-50 px-5 py-2.5 text-sm last:border-0">
                            <span>{{ $monitor->name }} <span class="text-xs text-gray-500">{{ $monitor->targetLabel() }}</span></span>
                            <span class="flex items-center gap-2">
                                @if ($monitor->ticket)<a href="{{ route('tickets.show', $monitor->ticket) }}" class="link text-xs">{{ $monitor->ticket->number }}</a>@endif
                                <span class="badge {{ $monitor->statusClasses() }}">{{ $monitor->statusLabel() }}</span>
                            </span>
                        </div>
                    @empty
                        <p class="px-5 py-4 text-sm text-gray-500">Sem monitor: o painel não sabe se este serviço está no ar. <a href="{{ route('monitors.create', ['servico' => $service->id]) }}" class="link">Criar monitor</a></p>
                    @endforelse
                </section>
            </div>

            <aside class="space-y-6">
                <section class="card rounded-lg p-5 text-sm">
                    <h3 class="mb-2 font-semibold text-gray-800">Quem é afetado se cair</h3>
                    @forelse ($dependents as $d)
                        <a href="{{ route('services.show', $d) }}" class="link block">{{ $d->name }}</a>
                    @empty
                        <p class="text-gray-500">Nenhum outro serviço depende deste.</p>
                    @endforelse
                    <p class="mt-3 text-xs text-gray-500">Responsável: {{ $service->owner?->name ?? '—' }}</p>
                </section>

                <section class="card rounded-lg p-5 text-sm">
                    <h3 class="mb-2 font-semibold text-gray-800">Mudanças previstas</h3>
                    @forelse ($changes as $change)
                        <a href="{{ route('changes.show', $change) }}" class="block py-0.5 hover:underline">
                            <span class="text-gray-400">{{ $change->number }}</span> {{ $change->title }}
                            <span class="block text-xs text-gray-500">{{ $change->windowLabel() }} · {{ $change->statusLabel() }}</span>
                        </a>
                    @empty
                        <p class="text-gray-500">Nenhuma.</p>
                    @endforelse
                </section>
            </aside>
        </div>
    </div>
</x-app-layout>
