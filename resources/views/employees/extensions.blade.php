<x-app-layout>
    <x-slot name="title">Lista de ramais</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <a href="{{ route('employees.index') }}" class="no-print text-sm text-gray-500 hover:text-gray-700">&larr; Funcionários</a>
                <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">Lista de ramais{{ $location ? " · {$location}" : '' }}</h2>
                <p class="mt-1 text-sm text-gray-500">{{ $total }} ramal(is) · atualizada em {{ now()->format('d/m/Y') }}</p>
            </div>
            <div class="no-print flex gap-2">
                <a href="{{ route('employees.org-chart') }}" class="btn-secondary">Organograma</a>
                <button type="button" onclick="window.print()" class="btn-primary">Imprimir</button>
            </div>
        </div>
    </x-slot>

    {{-- Busca na própria página (sem recarregar), ignorando acentos e maiúsculas --}}
    <div class="py-8" x-data="{
            q: '',
            has(text) {
                const term = this.q.trim().toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
                return term === '' || text.includes(term);
            },
         }">
        <div class="max-w-7xl mx-auto space-y-4 px-4 sm:px-6 lg:px-8">
            <nav class="no-print flex flex-wrap gap-1 border-b border-gray-200 text-sm" aria-label="Locais">
                @foreach (array_merge(['' => 'Todos'], array_combine(\App\Models\Employee::locations(), \App\Models\Employee::locations())) as $key => $label)
                    <a href="{{ route('employees.extensions', $key !== '' ? ['local' => $key] : []) }}"
                       @class(['-mb-px border-b-2 px-3 py-2 font-medium', 'border-indigo-600 text-indigo-700' => (string) $location === (string) $key, 'border-transparent text-gray-500 hover:text-gray-700' => (string) $location !== (string) $key])>{{ $label }}</a>
                @endforeach
            </nav>

            <div class="no-print">
                <label for="busca" class="sr-only">Buscar</label>
                <input id="busca" type="search" x-model="q" placeholder="Buscar por nome, setor ou ramal…" class="form-control max-w-md">
            </div>

            @if ($groups->isEmpty())
                <p class="card rounded-lg px-5 py-12 text-center text-sm text-gray-500">Nenhum funcionário ativo com ramal cadastrado.</p>
            @endif

            <div class="columns-1 gap-4 sm:columns-2 lg:columns-3">
                @foreach ($groups as $sector => $people)
                    @php
                        $rows = $people->map(fn ($e) => [$e, Str::lower(Str::ascii("{$e->name} {$e->job_title} {$e->extension} {$sector}"))]);
                    @endphp
                    <section class="card print-break-avoid mb-4 break-inside-avoid overflow-hidden rounded-lg"
                             x-show="has({{ Js::from($rows->pluck(1)->join(' | ')) }})">
                        <h3 class="border-b border-gray-100 bg-gray-50 px-4 py-2 text-xs font-semibold uppercase tracking-wide text-gray-600">{{ $sector }}</h3>
                        <ul class="divide-y divide-gray-50 text-sm">
                            @foreach ($rows as [$e, $text])
                                <li class="flex items-center justify-between gap-3 px-4 py-1.5" x-show="has({{ Js::from($text) }})">
                                    <span class="min-w-0">
                                        <span class="block truncate text-gray-900">{{ $e->name }}</span>
                                        @if ($e->job_title)<span class="block truncate text-xs text-gray-500">{{ $e->job_title }}</span>@endif
                                    </span>
                                    <span class="shrink-0 rounded bg-gray-100 px-2 py-0.5 font-mono font-semibold text-gray-800">{{ $e->extension }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>
        </div>
    </div>
</x-app-layout>
