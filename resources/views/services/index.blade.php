<x-app-layout>
    <x-slot name="title">Mapa de serviços</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Mapa de serviços</h2>
                <p class="mt-1 text-sm text-gray-500">O que as pessoas usam (e-mail, internet, sistemas) e do que cada um depende. Mostra quem é afetado quando algo cai ou muda.</p>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('monitors.index') }}" class="btn-secondary">Monitoramento</a>
                <a href="{{ route('services.create') }}" class="btn-primary">+ Novo serviço</a>
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @forelse ($services as ['service' => $service, 'status' => $status])
                    @php([$label, $classes, $icon] = \App\Models\ItService::STATUS_LABELS[$status])
                    <a href="{{ route('services.show', $service) }}" class="card block rounded-lg p-5 transition hover:shadow-md">
                        <div class="flex items-start justify-between gap-2">
                            <h3 class="font-semibold text-gray-900">{{ $service->name }}</h3>
                            <span class="badge shrink-0 {{ $classes }}">{{ $icon }} {{ $label }}</span>
                        </div>
                        @if ($service->description)<p class="mt-1 line-clamp-2 text-sm text-gray-600">{{ $service->description }}</p>@endif
                        <p class="mt-2 text-xs text-gray-500">
                            Criticidade {{ Str::lower($service->criticalityLabel()) }} ·
                            {{ $service->components->count() }} dependência(s) · {{ $service->monitors->count() }} monitor(es)
                            {{ $service->owner ? '· '.$service->owner->name : '' }}
                        </p>
                    </a>
                @empty
                    <div class="card rounded-lg p-8 text-center text-sm text-gray-500 sm:col-span-2 lg:col-span-3">
                        Nenhum serviço cadastrado. Comece pelos principais: <b>Internet</b>, <b>E-mail</b>, <b>Painel</b>, <b>Sistema financeiro</b>…
                    </div>
                @endforelse
            </div>
        </div>
    </div>
</x-app-layout>
