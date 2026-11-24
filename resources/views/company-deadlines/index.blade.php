@php
    $brl = fn (float $v) => 'R$ '.number_format($v, 2, ',', '.');
@endphp

<x-app-layout>
    <x-slot name="title">Vencimentos da empresa</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Vencimentos da empresa</h2>
                <p class="mt-1 text-sm text-gray-500">Aluguel, seguros, alvarás, AVCB, certificados e outros documentos com validade. O painel avisa antes de vencer.</p>
            </div>
            @if ($manages)
                <a href="{{ route('deadlines.create') }}" class="btn-primary">+ Novo vencimento</a>
            @endif
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                @foreach ([
                    ['Vencidos', $counts['vencido'], $counts['vencido'] ? 'text-red-600' : 'text-gray-400'],
                    ['Vencendo (no prazo de aviso)', $counts['avisar'], $counts['avisar'] ? 'text-amber-600' : 'text-gray-400'],
                    ['Em dia', $counts['em_dia'], 'text-green-700'],
                    ['Custo recorrente', $brl($monthly), 'text-gray-900'],
                ] as [$label, $value, $color])
                    <div class="card rounded-lg p-5">
                        <div class="text-sm text-gray-500">{{ $label }}</div>
                        <div class="mt-1 whitespace-nowrap text-2xl font-semibold tabular-nums {{ $color }}">{{ $value }}</div>
                        @if ($loop->last)<div class="text-xs text-gray-400">por mês (anuais divididos por 12)</div>@endif
                    </div>
                @endforeach
            </div>

            <form method="GET" class="card flex flex-wrap items-end gap-3 rounded-lg p-4">
                <div class="min-w-[12rem] grow">
                    <label for="q" class="form-label">Buscar</label>
                    <input id="q" name="q" type="search" value="{{ request('q') }}" placeholder="Nome ou órgão / empresa" class="form-control">
                </div>
                <div>
                    <label for="tipo" class="form-label">Tipo</label>
                    <select id="tipo" name="tipo" class="form-control">
                        <option value="">Todos</option>
                        @foreach (\App\Models\CompanyDeadline::KINDS as $key => $label)
                            <option value="{{ $key }}" @selected(request('tipo') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="setor" class="form-label">Setor</label>
                    <select id="setor" name="setor" class="form-control">
                        <option value="">Todos</option>
                        @foreach ($sectors as $sector)
                            <option value="{{ $sector->id }}" @selected((string) request('setor') === (string) $sector->id)>{{ $sector->name }}</option>
                        @endforeach
                    </select>
                </div>
                <label class="inline-flex items-center gap-2 pb-2 text-sm text-gray-700">
                    <input type="checkbox" name="encerrados" value="1" @checked(request()->boolean('encerrados')) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    Incluir encerrados
                </label>
                <button class="btn-primary">Filtrar</button>
            </form>

            <div class="card overflow-hidden rounded-lg">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Item</th>
                                <th class="px-4 py-3">Validade</th>
                                <th class="px-4 py-3">Responsável</th>
                                <th class="px-4 py-3 text-right">Valor</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        @forelse ($items as $d)
                            <tbody class="border-t border-gray-100" x-data="{ renew: false }">
                                <tr @class(['align-top hover:bg-gray-50', 'opacity-60' => ! $d->active])>
                                    <td class="px-4 py-3">
                                        <a href="{{ route('deadlines.edit', $d) }}" class="font-medium text-gray-900 hover:text-indigo-700">{{ $d->name }}</a>
                                        <div class="text-xs text-gray-500">
                                            {{ $d->kindLabel() }}{{ $d->issuer ? " · {$d->issuer}" : '' }}{{ $d->sector ? " · {$d->sector->name}" : '' }}
                                        </div>
                                        @if ($d->document_path)
                                            <a href="{{ route('deadlines.document', $d) }}" class="link text-xs">📎 {{ Str::limit($d->document_name, 40) }}</a>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3">
                                        <div class="tabular-nums text-gray-900">{{ $d->expires_at->format('d/m/Y') }}</div>
                                        @if ($d->active)
                                            <span class="badge {{ $d->situationClasses() }}">{{ $d->situationLabel() }}</span>
                                        @else
                                            <span class="badge bg-gray-200 text-gray-700">Encerrado</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-gray-700">{{ $d->responsible?->name ?? '—' }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-gray-700">{{ $d->costLabel() ?? '—' }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
                                        @if ($d->active && $d->situation() !== 'em_dia')
                                            <button type="button" @click="renew = ! renew" class="btn-secondary px-3 py-1 text-xs">Renovado</button>
                                        @endif
                                        <a href="{{ route('deadlines.edit', $d) }}" class="link ms-2">Editar</a>
                                    </td>
                                </tr>
                                {{-- Registrar a renovação: nova validade (e documento novo, se tiver) --}}
                                <tr x-show="renew" x-cloak>
                                    <td colspan="5" class="bg-gray-50 px-4 py-3">
                                        <form method="POST" action="{{ route('deadlines.renew', $d) }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3">
                                            @csrf
                                            <div>
                                                <label class="form-label" for="renew-{{ $d->id }}">Nova validade de “{{ $d->name }}”</label>
                                                <input id="renew-{{ $d->id }}" type="date" name="expires_at" required value="{{ $d->suggestedRenewal()->format('Y-m-d') }}" class="form-control py-1">
                                            </div>
                                            <div>
                                                <label class="form-label" for="doc-{{ $d->id }}">Documento novo (opcional)</label>
                                                <input id="doc-{{ $d->id }}" type="file" name="document" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" class="block text-sm">
                                            </div>
                                            <button class="btn-primary">Salvar renovação</button>
                                            <button type="button" @click="renew = false" class="btn-secondary">Cancelar</button>
                                        </form>
                                    </td>
                                </tr>
                            </tbody>
                        @empty
                            <tbody>
                                <tr><td colspan="5" class="px-4 py-12 text-center text-gray-500">
                                    Nenhum vencimento cadastrado.
                                    @if ($manages) Comece pelo que costuma "pegar de surpresa": alvará, AVCB, seguro e certificado digital. @endif
                                </td></tr>
                            </tbody>
                        @endforelse
                    </table>
                </div>
            </div>
            <x-input-error :messages="$errors->get('expires_at')" />

            <p class="text-xs text-gray-500">
                Avisos por e-mail e no sininho para o responsável e para quem cuida dos vencimentos: no início do prazo de aviso, a 30, 15, 7 e 1 dia(s) e no dia.
                Depois de vencido, toda semana até ser renovado ou encerrado.
            </p>
        </div>
    </div>
</x-app-layout>
