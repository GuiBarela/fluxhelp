@php($open = $process->status === 'aberto')

<x-app-layout>
    <x-slot name="title">{{ $process->typeLabel() }}: {{ $process->person_name }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <a href="{{ route('employee-processes.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Admissões e desligamentos</a>
                <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $process->typeLabel() }}: {{ $process->person_name }}</h2>
                <p class="mt-1 text-sm text-gray-500">
                    {{ $process->isAdmission() ? 'Primeiro dia' : 'Último dia' }}: <b>{{ $process->effective_date->format('d/m/Y') }}</b>
                    {{ $process->sector ? '· '.$process->sector->name : '' }}{{ $process->job_title ? ' · '.$process->job_title : '' }}
                    · <span class="badge {{ $open ? 'bg-amber-100 text-amber-800' : 'bg-gray-200 text-gray-700' }}">{{ $process->statusLabel() }}</span>
                </p>
            </div>
            @if ($process->ticket)
                <a href="{{ route('tickets.show', $process->ticket) }}" class="btn-secondary">Chamado {{ $process->ticket->number }}</a>
            @endif
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8">
            <section class="card overflow-hidden rounded-lg">
                <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3">
                    <h3 class="font-semibold text-gray-800">Checklist da TI</h3>
                    <span class="text-sm tabular-nums text-gray-600">{{ $process->progressLabel() }}</span>
                </div>
                <ul>
                    @foreach ($process->items as $item)
                        <li class="flex items-start gap-3 border-b border-gray-50 px-5 py-3 last:border-0">
                            <form method="POST" action="{{ route('employee-processes.items.toggle', [$process, $item]) }}">
                                @csrf
                                <button @disabled(! $open) aria-label="{{ $item->done_at ? 'Desmarcar' : 'Marcar como feito' }}: {{ $item->title }}"
                                        @class(['mt-0.5 flex h-5 w-5 items-center justify-center rounded border text-xs',
                                            'border-green-600 bg-green-600 text-white' => $item->done_at,
                                            'border-gray-300 bg-white hover:border-indigo-500' => ! $item->done_at])>{{ $item->done_at ? '✓' : '' }}</button>
                            </form>
                            <div class="min-w-0 flex-1 text-sm">
                                <span @class(['text-gray-400 line-through' => $item->done_at, 'text-gray-900' => ! $item->done_at])>{{ $item->title }}</span>
                                @if ($item->link && ! $item->done_at)<a href="{{ $item->link }}" class="link ms-1 text-xs">abrir →</a>@endif
                                @if ($item->done_at)
                                    <span class="block text-xs text-gray-500">{{ $item->doneBy?->name }} · {{ $item->done_at->format('d/m H:i') }}</span>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
                @if ($open)
                    <form method="POST" action="{{ route('employee-processes.items.store', $process) }}" class="flex gap-2 border-t border-gray-100 px-5 py-3">
                        @csrf
                        <input name="title" required maxlength="255" placeholder="Acrescentar item…" aria-label="Novo item" class="form-control min-w-0 flex-1 py-1">
                        <button class="btn-secondary px-3 py-1">Acrescentar</button>
                    </form>
                @endif
            </section>

            @if ($process->notes)
                <section class="card rounded-lg p-5 text-sm">
                    <h3 class="mb-1 font-semibold text-gray-800">Observações</h3>
                    <p class="text-gray-700">{!! nl2br(e($process->notes)) !!}</p>
                </section>
            @endif

            {{-- LGPD: anonimizar depois do desligamento concluído --}}
            @if ($process->anonymized_at)
                <p class="rounded-md border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-700">
                    🔒 Dados pessoais anonimizados (LGPD) em {{ $process->anonymized_at->format('d/m/Y H:i') }} por {{ $process->anonymizedBy?->name ?? '—' }}.
                </p>
            @elseif ($process->canBeAnonymized() && Auth::user()->isAdmin())
                <form method="POST" action="{{ route('employee-processes.anonymize', $process) }}" class="card space-y-3 rounded-lg border border-amber-200 p-5"
                      x-data="{ typed: '' }">
                    @csrf
                    <h3 class="font-semibold text-gray-800">🔒 LGPD: anonimizar dados pessoais</h3>
                    <p class="text-sm text-gray-600">
                        O desligamento foi concluído. Pela LGPD, os dados pessoais de quem saiu não devem ficar guardados sem necessidade.
                        A anonimização troca o nome por <b>“Ex-funcionário #{{ $process->employee_id ?? $process->id }}”</b> e apaga e-mail, telefone, ramal e cargo da ficha.
                        <b>Os chamados e o histórico continuam</b>. Não dá para desfazer.
                    </p>
                    @if ($process->employee?->user)
                        <label class="flex items-start gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="conta" value="1" class="mt-0.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            <span>Anonimizar também a <b>conta do painel</b> ({{ $process->employee->user->email }})<br>
                                <span class="text-gray-500">Nome e e-mail trocados e conta desativada. Nos chamados antigos, a pessoa aparece como “Ex-usuário”.</span></span>
                        </label>
                    @endif
                    <div class="flex flex-wrap items-end gap-2">
                        <div>
                            <label for="confirmacao" class="form-label">Para confirmar, digite ANONIMIZAR</label>
                            <input id="confirmacao" name="confirmacao" x-model="typed" autocomplete="off" class="form-control w-48">
                        </div>
                        <button class="btn bg-amber-600 text-white hover:bg-amber-700" :disabled="typed !== 'ANONIMIZAR'">Anonimizar</button>
                    </div>
                    <x-input-error :messages="$errors->get('confirmacao')" />
                </form>
            @endif

            <div class="flex items-center justify-between text-xs text-gray-500">
                <span>Registrado por {{ $process->creator?->name ?? '—' }} em {{ $process->created_at->format('d/m/Y H:i') }}</span>
                @if ($open)
                    <form method="POST" action="{{ route('employee-processes.cancel', $process) }}" onsubmit="return confirm('Cancelar este processo?')">
                        @csrf
                        <button class="text-red-600 hover:text-red-800">Cancelar processo</button>
                    </form>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
