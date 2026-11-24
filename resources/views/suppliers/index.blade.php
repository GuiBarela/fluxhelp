<x-app-layout>
    <x-slot name="title">Fornecedores</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Fornecedores</h2>
                <p class="mt-1 text-sm text-gray-500">Contatos, compras feitas e a nota das entregas (prazo e qualidade), dada por Compras a cada entrega.</p>
            </div>
            @if ($manages)<a href="{{ route('suppliers.create') }}" class="btn-primary">+ Novo fornecedor</a>@endif
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-6xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8">
            <form method="GET" class="flex flex-wrap gap-2">
                <input name="q" type="search" value="{{ request('q') }}" placeholder="Nome, categoria ou CNPJ" class="form-control max-w-md">
                <label class="inline-flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" name="inativos" value="1" @checked(request()->boolean('inativos')) class="rounded border-gray-300"> Incluir inativos</label>
                <button class="btn-secondary">Buscar</button>
            </form>

            <div class="card overflow-hidden rounded-lg">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                        <tr><th class="px-4 py-3">Fornecedor</th><th class="px-4 py-3">Contato</th><th class="px-4 py-3 text-right">Compras</th><th class="px-4 py-3 text-right">Nota</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($suppliers as $s)
                            @php
                                $score = $s->score();
                            @endphp
                            <tr @class(['hover:bg-gray-50', 'opacity-60' => ! $s->active])>
                                <td class="px-4 py-3">
                                    <a href="{{ route('suppliers.show', $s) }}" class="font-medium text-gray-900 hover:text-indigo-700">{{ $s->name }}</a>
                                    <div class="text-xs text-gray-500">{{ collect([$s->category, $s->document])->filter()->join(' · ') }}</div>
                                </td>
                                <td class="px-4 py-3 text-gray-700">{{ collect([$s->contact_name, $s->phone])->filter()->join(' · ') ?: '—' }}</td>
                                <td class="px-4 py-3 text-right tabular-nums text-gray-700">{{ $s->purchases_count }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    @if ($score !== null)
                                        <span @class(['font-semibold tabular-nums', 'text-green-700' => $score >= 4, 'text-amber-600' => $score >= 3 && $score < 4, 'text-red-600' => $score < 3])>{{ $s->scoreLabel() }}</span>
                                        <span class="text-xs text-gray-400">({{ $s->ratings_count }})</span>
                                    @else
                                        <span class="text-xs text-gray-400">sem avaliação</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-12 text-center text-gray-500">Nenhum fornecedor cadastrado.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
