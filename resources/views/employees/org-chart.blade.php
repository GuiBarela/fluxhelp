<x-app-layout>
    <x-slot name="title">Organograma</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <a href="{{ route('employees.index') }}" class="no-print text-sm text-gray-500 hover:text-gray-700">&larr; Funcionários</a>
                <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">Organograma</h2>
                <p class="mt-1 text-sm text-gray-500">{{ $total }} pessoa(s) ativa(s) · {{ $bySector->count() }} setor(es)</p>
            </div>
            <div class="no-print flex flex-wrap gap-2">
                <div class="inline-flex overflow-hidden rounded-md border border-gray-300 text-sm" role="tablist">
                    <a href="{{ route('employees.org-chart') }}" role="tab" @if ($view === 'hierarquia') aria-selected="true" @endif
                       @class(['px-3 py-2', 'bg-indigo-600 text-white' => $view === 'hierarquia', 'bg-white text-gray-700 hover:bg-gray-50' => $view !== 'hierarquia'])>Hierarquia</a>
                    <a href="{{ route('employees.org-chart', ['ver' => 'setores']) }}" role="tab" @if ($view === 'setores') aria-selected="true" @endif
                       @class(['border-s border-gray-300 px-3 py-2', 'bg-indigo-600 text-white' => $view === 'setores', 'bg-white text-gray-700 hover:bg-gray-50' => $view !== 'setores'])>Por setor</a>
                </div>
                <a href="{{ route('employees.extensions') }}" class="btn-secondary">Lista de ramais</a>
                <button type="button" onclick="window.print()" class="btn-secondary">Imprimir</button>
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8">
            @unless ($hasHierarchy)
                <div class="no-print rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    Para montar a <b>hierarquia</b>, preencha o <b>gestor imediato</b> de cada pessoa: na ficha do funcionário
                    @if (Auth::user()->isAdmin()) ou na coluna <b>gestor</b> da planilha de importação (nome ou e-mail do gestor)@endif.
                    Enquanto isso, o organograma mostra as pessoas por setor.
                </div>
            @endunless

            @if ($total === 0)
                <p class="card rounded-lg px-5 py-12 text-center text-sm text-gray-500">Nenhum funcionário ativo cadastrado.</p>
            @elseif ($view === 'hierarquia')
                <div class="card overflow-x-auto rounded-lg p-5">
                    <ul class="space-y-3">
                        @foreach ($roots as $root)
                            @include('employees._org-node', ['node' => $root, 'depth' => 0])
                        @endforeach
                    </ul>
                </div>
                <p class="no-print text-xs text-gray-500">Clique numa pessoa para recolher ou abrir a equipe dela. O número mostra quantas pessoas respondem diretamente a ela.</p>
            @else
                <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($bySector as $sector => $people)
                        @php
                            // Gestor do setor (Administração → Setores) aparece primeiro.
                            $managerUserId = $people->first()->sector?->manager_id;
                            $people = $people->sortBy(fn ($p) => $managerUserId && $p->user_id === $managerUserId ? 0 : 1)->values();
                        @endphp
                        <section class="card print-break-avoid overflow-hidden rounded-lg">
                            <h3 class="flex items-center justify-between border-b border-gray-100 bg-gray-50 px-4 py-2 text-sm font-semibold text-gray-800">
                                {{ $sector }} <span class="text-xs font-normal text-gray-500">{{ $people->count() }}</span>
                            </h3>
                            <ul class="divide-y divide-gray-50 text-sm">
                                @foreach ($people as $p)
                                    <li class="flex items-center justify-between gap-3 px-4 py-2">
                                        <span class="min-w-0">
                                            <span class="block truncate text-gray-900">
                                                {{ $p->name }}
                                                @if ($managerUserId && $p->user_id === $managerUserId)<span class="badge ms-1 bg-indigo-100 text-indigo-700">Gestor</span>@endif
                                            </span>
                                            @if ($p->job_title)<span class="block truncate text-xs text-gray-500">{{ $p->job_title }}</span>@endif
                                        </span>
                                        @if ($p->extension)<span class="shrink-0 rounded bg-gray-100 px-1.5 py-0.5 font-mono text-xs text-gray-700">{{ $p->extension }}</span>@endif
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
