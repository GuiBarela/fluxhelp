<x-app-layout>
    <x-slot name="title">Políticas e documentos</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Políticas e documentos</h2>
                <p class="mt-1 text-sm text-gray-500">Regimento, código de conduta, procedimentos e modelos da empresa, sempre na versão atual.</p>
            </div>
            @if ($manages)<a href="{{ route('policies.create') }}" class="btn-primary">+ Novo documento</a>@endif
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8">
            @if ($pending)
                <div class="rounded-lg border-l-4 border-indigo-500 bg-indigo-50 px-4 py-3 text-sm text-indigo-900">
                    Você tem <b>{{ $pending }}</b> documento(s) para ler e aceitar (marcados abaixo).
                </div>
            @endif

            <form method="GET" class="flex gap-2">
                <input name="q" type="search" value="{{ request('q') }}" placeholder="Buscar documento" class="form-control max-w-md">
                <button class="btn-secondary">Buscar</button>
            </form>

            @forelse ($groups as $category => $policies)
                <section class="card overflow-hidden rounded-lg">
                    <h3 class="border-b border-gray-100 bg-gray-50 px-5 py-2 text-sm font-semibold text-gray-700">{{ $category }}</h3>
                    <ul class="divide-y divide-gray-100">
                        @foreach ($policies as $p)
                            @php
                                $v = $p->currentVersion;
                                $needs = $p->active && $p->requires_acceptance && $v && ! $v->accepted_by_me;
                            @endphp
                            <li>
                                <a href="{{ route('policies.show', $p) }}" @class(['flex flex-wrap items-center justify-between gap-3 px-5 py-3 hover:bg-gray-50', 'opacity-60' => ! $p->active])>
                                    <div class="min-w-0">
                                        <div class="font-medium text-gray-900">{{ $p->title }} <span class="text-xs font-normal text-gray-400">v{{ $v?->number }}</span></div>
                                        @if ($p->summary)<div class="truncate text-xs text-gray-500">{{ $p->summary }}</div>@endif
                                    </div>
                                    <div class="flex shrink-0 gap-2 text-xs">
                                        @if (! $p->active)<span class="badge bg-gray-200 text-gray-700">Arquivado</span>@endif
                                        @if ($needs)
                                            <span class="badge bg-indigo-100 text-indigo-800">Ler e aceitar</span>
                                        @elseif ($p->requires_acceptance && $v?->accepted_by_me)
                                            <span class="badge bg-green-100 text-green-800">✓ Aceito</span>
                                        @endif
                                        @if ($manages && $p->requires_acceptance && $v)
                                            <span class="badge bg-gray-100 text-gray-700">{{ $v->acceptances_count }}/{{ $audience }} aceites</span>
                                        @endif
                                    </div>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @empty
                <div class="card rounded-lg p-12 text-center text-sm text-gray-500">Nenhum documento publicado ainda.</div>
            @endforelse
        </div>
    </div>
</x-app-layout>
