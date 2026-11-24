<x-app-layout>
    <x-slot name="title">{{ $problem->number }} {{ $problem->title }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <a href="{{ route('problems.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Problemas</a>
                <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight"><span class="text-gray-400">{{ $problem->number }}</span> {{ $problem->title }}</h2>
                <div class="mt-2"><span class="badge {{ $problem->badgeClasses() }}">{{ $problem->statusLabel() }}</span></div>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('knowledge.create', ['problema' => $problem->id]) }}" class="btn-secondary" title="Publica a solução de contorno para a equipe (erro conhecido)">📘 Registrar erro conhecido</a>
                <a href="{{ route('changes.create', ['problema' => $problem->id]) }}" class="btn-secondary">+ Planejar mudança</a>
                <a href="{{ route('problems.edit', $problem) }}" class="btn-primary">Editar</a>
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto grid gap-6 px-4 sm:px-6 lg:grid-cols-3 lg:px-8">
            <div class="space-y-6 lg:col-span-2">
                @foreach ([
                    'O que está acontecendo' => $problem->description,
                    'Causa raiz' => $problem->root_cause,
                    'Solução de contorno' => $problem->workaround,
                    'Solução definitiva' => $problem->solution,
                ] as $label => $text)
                    @continue(! $text && $label !== 'O que está acontecendo' && $label !== 'Causa raiz')
                    <section class="card rounded-lg p-6">
                        <h3 class="mb-2 text-sm font-semibold uppercase tracking-wide text-gray-500">{{ $label }}</h3>
                        <div class="text-sm leading-relaxed text-gray-800">{!! $text ? nl2br(e($text)) : '<span class="text-gray-400">Ainda não identificada.</span>' !!}</div>
                    </section>
                @endforeach

                <section class="card overflow-hidden rounded-lg">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-5 py-3">
                        <h3 class="font-semibold text-gray-800">Chamados vinculados ({{ $problem->tickets->count() }})</h3>
                        <form method="POST" action="{{ route('problems.tickets.attach', $problem) }}" class="flex gap-2">
                            @csrf
                            <input name="ticket" value="{{ old('ticket') }}" required placeholder="Nº do chamado" aria-label="Número do chamado" class="form-control w-36 py-1">
                            <button class="btn-secondary px-3 py-1">Vincular</button>
                        </form>
                    </div>
                    <x-input-error :messages="$errors->get('ticket')" class="px-5 pt-2" />
                    @forelse ($problem->tickets as $t)
                        <div class="flex items-center justify-between gap-4 border-b border-gray-50 px-5 py-2.5 text-sm last:border-0">
                            <a href="{{ route('tickets.show', $t) }}" class="min-w-0 truncate hover:underline">
                                <span class="text-gray-400">{{ $t->number }}</span> {{ $t->title }}
                                <span class="text-xs text-gray-500">· {{ $t->requester->name }} · {{ $t->created_at->format('d/m/Y') }}</span>
                            </a>
                            <span class="flex shrink-0 items-center gap-3">
                                <x-status-badge :status="$t->status" />
                                <form method="POST" action="{{ route('problems.tickets.detach', [$problem, $t]) }}">
                                    @csrf @method('DELETE')
                                    <button class="text-xs text-gray-400 hover:text-red-600" title="Desvincular">✕</button>
                                </form>
                            </span>
                        </div>
                    @empty
                        <p class="px-5 py-6 text-center text-sm text-gray-500">Nenhum chamado vinculado. Vincule pelo número aqui ou pelo campo “Problema” na página do chamado.</p>
                    @endforelse
                </section>
            </div>

            <aside class="space-y-6">
                <section class="card rounded-lg p-5">
                    <h3 class="mb-3 font-semibold text-gray-800">Detalhes</h3>
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between gap-4"><dt class="text-gray-500">Responsável</dt><dd class="text-gray-900">{{ $problem->assignee?->name ?? '—' }}</dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-gray-500">Registrado por</dt><dd class="text-gray-900">{{ $problem->creator?->name ?? '—' }}</dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-gray-500">Aberto em</dt><dd class="text-gray-900">{{ $problem->created_at->format('d/m/Y H:i') }}</dd></div>
                        @if ($problem->resolved_at)
                            <div class="flex justify-between gap-4"><dt class="text-gray-500">Resolvido em</dt><dd class="text-gray-900">{{ $problem->resolved_at->format('d/m/Y H:i') }}</dd></div>
                        @endif
                    </dl>
                </section>

                <section class="card rounded-lg p-5">
                    <h3 class="mb-3 font-semibold text-gray-800">Mudanças relacionadas</h3>
                    @forelse ($problem->changes as $change)
                        <a href="{{ route('changes.show', $change) }}" class="block py-1 text-sm hover:underline">
                            <span class="text-gray-400">{{ $change->number }}</span> {{ $change->title }}
                            <span class="badge {{ $change->badgeClasses() }}">{{ $change->statusLabel() }}</span>
                        </a>
                    @empty
                        <p class="text-sm text-gray-500">Nenhuma. Se a solução exige mexer em algo (servidor, rede...), planeje uma mudança.</p>
                    @endforelse
                </section>
            </aside>
        </div>
    </div>
</x-app-layout>
