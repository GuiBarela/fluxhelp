@php
    $me = Auth::user();
    $buttons = [
        'aprovada' => ['✓ Aprovar', 'bg-green-600 text-white hover:bg-green-700'],
        'em_execucao' => ['▶ Iniciar execução', 'btn-primary'],
        'concluida' => ['✓ Concluída', 'bg-green-600 text-white hover:bg-green-700'],
        'falhou' => ['✕ Falhou / desfeita', 'border border-red-300 bg-white text-red-700 hover:bg-red-50'],
        'cancelada' => ['Cancelar mudança', 'border border-gray-300 bg-white text-gray-700 hover:bg-gray-50'],
    ];
    $activeNotice = $change->notices->firstWhere('resolved_at', null);
    // Próximos passos possíveis (aprovar só aparece para administrador).
    $next = collect(\App\Models\ChangeRequest::TRANSITIONS[$change->status])->reject(fn ($s) => $s === 'aprovada' && ! $me->isAdmin());
@endphp

<x-app-layout>
    <x-slot name="title">{{ $change->number }} {{ $change->title }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <a href="{{ route('changes.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Mudanças</a>
                <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight"><span class="text-gray-400">{{ $change->number }}</span> {{ $change->title }}</h2>
                <div class="mt-2 flex flex-wrap gap-2">
                    <span class="badge {{ $change->badgeClasses() }}">{{ $change->statusLabel() }}</span>
                    <span class="badge {{ $change->riskClasses() }}">Risco {{ Str::lower($change->riskLabel()) }}</span>
                </div>
            </div>
            @unless ($change->isFinished())
                <a href="{{ route('changes.edit', $change) }}" class="btn-secondary">Editar</a>
            @endunless
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto grid gap-6 px-4 sm:px-6 lg:grid-cols-3 lg:px-8">
            <div class="space-y-6 lg:col-span-2">
                @if ($change->status === 'planejada')
                    <div class="rounded-lg border border-yellow-200 bg-yellow-50 p-4 text-sm text-yellow-900">
                        ✋ Aguardando a aprovação de um administrador.
                        @unless ($me->isAdmin()) Os administradores podem aprovar nesta página. @endunless
                    </div>
                @endif

                @foreach ([
                    'O que será feito' => $change->description,
                    'Impacto para as pessoas' => $change->impact,
                    'Como desfazer se der errado' => $change->rollback_plan,
                    'Resultado' => $change->result_notes,
                ] as $label => $text)
                    @continue(! $text)
                    <section class="card rounded-lg p-6">
                        <h3 class="mb-2 text-sm font-semibold uppercase tracking-wide text-gray-500">{{ $label }}</h3>
                        <div class="text-sm leading-relaxed text-gray-800">{!! nl2br(e($text)) !!}</div>
                    </section>
                @endforeach

                {{-- Andamento --}}
                @if ($next->isNotEmpty())
                    <form method="POST" action="{{ route('changes.transition', $change) }}" class="card space-y-3 rounded-lg p-6">
                        @csrf
                        <h3 class="font-semibold text-gray-800">Andamento</h3>
                        @if ($change->status === 'em_execucao')
                            <textarea name="result_notes" rows="2" maxlength="5000" class="form-control" placeholder="Como foi? (opcional) Ex.: concluída às 10h, sem impacto.">{{ old('result_notes') }}</textarea>
                        @endif
                        <div class="flex flex-wrap justify-end gap-2">
                            @foreach ($next as $status)
                                <button name="status" value="{{ $status }}" class="btn {{ $buttons[$status][1] }}">{{ $buttons[$status][0] }}</button>
                            @endforeach
                        </div>
                    </form>
                @endif
            </div>

            <aside class="space-y-6">
                <section class="card rounded-lg p-5">
                    <h3 class="mb-3 font-semibold text-gray-800">Detalhes</h3>
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between gap-4"><dt class="text-gray-500">Janela</dt><dd class="text-right text-gray-900">{{ $change->windowLabel() }}</dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-gray-500">Quem executa</dt><dd class="text-gray-900">{{ $change->assignee?->name ?? '—' }}</dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-gray-500">Registrada por</dt><dd class="text-gray-900">{{ $change->creator?->name ?? '—' }}</dd></div>
                        @if ($change->approved_at)
                            <div class="flex justify-between gap-4"><dt class="text-gray-500">Aprovada por</dt><dd class="text-right text-gray-900">{{ $change->approvedBy?->name ?? '—' }}<br><span class="text-xs text-gray-500">{{ $change->approved_at->format('d/m/Y H:i') }}</span></dd></div>
                        @endif
                        @if ($change->finished_at)
                            <div class="flex justify-between gap-4"><dt class="text-gray-500">Encerrada em</dt><dd class="text-gray-900">{{ $change->finished_at->format('d/m/Y H:i') }}</dd></div>
                        @endif
                        @if ($change->services->isNotEmpty())
                            <div class="flex justify-between gap-4"><dt class="text-gray-500">Afeta</dt><dd class="text-right">
                                @foreach ($change->services as $s)<a href="{{ route('services.show', $s) }}" class="link">{{ $s->name }}</a>@if (! $loop->last), @endif @endforeach
                            </dd></div>
                        @endif
                        @if ($change->problem)
                            <div class="flex justify-between gap-4"><dt class="text-gray-500">Problema</dt><dd class="text-right"><a href="{{ route('problems.show', $change->problem) }}" class="link">{{ $change->problem->number }}</a></dd></div>
                        @endif
                    </dl>
                </section>

                @unless ($change->isFinished())
                    <section class="card space-y-3 rounded-lg p-5">
                        <h3 class="font-semibold text-gray-800">🛠 Aviso de manutenção</h3>
                        @if ($activeNotice)
                            <p class="text-sm text-gray-700">Publicado: aparece no topo do painel de <b>{{ $activeNotice->starts_at?->format('d/m H:i') ?? 'agora' }}</b>
                                até <b>{{ $activeNotice->ends_at?->format('d/m H:i') ?? 'a mudança terminar' }}</b>.</p>
                            <a href="{{ route('notices.edit', $activeNotice) }}" class="link text-sm">Editar o aviso</a>
                        @else
                            <p class="text-sm text-gray-600">Avise todo mundo no topo do painel, de 24 horas antes até o fim da janela. Sai do ar sozinho quando a mudança for encerrada.</p>
                        @endif
                        <form method="POST" action="{{ route('changes.announce', $change) }}">
                            @csrf
                            <button class="btn-secondary w-full">{{ $activeNotice ? 'Atualizar com a janela atual' : 'Publicar aviso' }}</button>
                        </form>
                    </section>
                @endunless
            </aside>
        </div>
    </div>
</x-app-layout>
