@php
    $me = Auth::user();
    $isRequester = $sr->requester_id === $me->id;
@endphp

<x-app-layout>
    <x-slot name="title">{{ $sr->number }} {{ $sr->title }}</x-slot>
    <x-slot name="header">
        <a href="{{ route('sector-requests.index', $attendant && ! $isRequester ? ['aba' => 'fila'] : []) }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Pedidos aos setores</a>
        <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight"><span class="text-gray-400">{{ $sr->number }}</span> {{ $sr->title }}</h2>
        <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
            <span class="badge {{ $sr->badgeClasses() }}">{{ $sr->statusLabel() }}</span>
            <span class="text-gray-600">{{ $sr->sector->name }}{{ $sr->type ? ' · '.$sr->type->name : '' }}</span>
            @if ($sr->due_at && $sr->isActive())
                <span @class(['font-semibold text-red-600' => $sr->isOverdue(), 'text-gray-500' => ! $sr->isOverdue()])>· prazo {{ $sr->due_at->format('d/m H:i') }}</span>
            @endif
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto grid gap-6 px-4 sm:px-6 lg:grid-cols-3 lg:px-8">
            <div class="space-y-6 lg:col-span-2">
                <section class="card rounded-lg p-6">
                    <div class="mb-2 text-xs text-gray-500"><b class="text-gray-800">{{ $sr->requester?->name ?? '—' }}</b> · {{ $sr->created_at->format('d/m/Y H:i') }}</div>
                    <div class="whitespace-pre-line text-sm leading-relaxed text-gray-800">{{ $sr->description }}</div>
                </section>

                <section class="space-y-3">
                    @foreach ($sr->messages as $m)
                        @if ($m->event && ! $m->body)
                            <p class="text-center text-xs text-gray-400">{{ $m->event }} · {{ $m->user?->name }} · {{ $m->created_at->format('d/m H:i') }}</p>
                        @else
                            <div @class(['rounded-lg p-4 text-sm', 'border border-amber-200 bg-amber-50' => $m->internal, 'card' => ! $m->internal, 'ms-8' => $m->user_id !== $sr->requester_id && ! $m->internal])>
                                <div class="mb-1 text-xs text-gray-500">
                                    <b class="text-gray-800">{{ $m->user?->name ?? 'Sistema' }}</b> · {{ $m->created_at->format('d/m/Y H:i') }}
                                    @if ($m->internal)<span class="badge ms-1 bg-amber-100 text-amber-800">nota interna</span>@endif
                                    @if ($m->event) · {{ $m->event }} @endif
                                </div>
                                <div class="whitespace-pre-line text-gray-800">{{ $m->body }}</div>
                            </div>
                        @endif
                    @endforeach
                </section>

                @if ($sr->isActive() || $attendant)
                    <form method="POST" action="{{ route('sector-requests.reply', $sr) }}" enctype="multipart/form-data" class="card space-y-3 rounded-lg p-5" x-data="{ internal: false }">
                        @csrf
                        <label for="body" class="form-label">{{ $attendant ? 'Responder' : 'Escrever ao setor' }}</label>
                        <textarea id="body" name="body" rows="3" maxlength="10000" class="form-control" :class="internal && 'bg-amber-50'">{{ old('body') }}</textarea>
                        <x-input-error :messages="$errors->get('body')" />
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="flex flex-wrap items-center gap-3 text-sm">
                                <input name="files[]" type="file" multiple class="text-sm" aria-label="Anexos">
                                @if ($attendant)
                                    <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="internal" value="1" x-model="internal" class="rounded border-gray-300 text-amber-600"> Nota interna (só o setor vê)</label>
                                @endif
                            </div>
                            <div class="flex items-center gap-2">
                                @if ($attendant)
                                    <select name="status" class="form-control py-1.5 text-sm" x-show="! internal" aria-label="Situação depois da resposta">
                                        <option value="">Manter situação</option>
                                        <option value="aguardando">Aguardar quem pediu</option>
                                        <option value="concluido">Concluir</option>
                                    </select>
                                @endif
                                <button class="btn-primary">Enviar</button>
                            </div>
                        </div>
                    </form>
                @endif
            </div>

            <aside class="space-y-6">
                <section class="card space-y-3 rounded-lg p-5">
                    <h3 class="font-semibold text-gray-800">Detalhes</h3>
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between gap-4"><dt class="text-gray-500">Pedido por</dt><dd class="text-right text-gray-900">{{ $sr->requester?->name ?? '—' }}<br><span class="text-xs text-gray-500">{{ $sr->requester?->sector?->name }}</span></dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-gray-500">Responsável</dt><dd class="text-gray-900">{{ $sr->assignee?->name ?? 'ninguém ainda' }}</dd></div>
                        @if ($sr->resolved_at)<div class="flex justify-between gap-4"><dt class="text-gray-500">Encerrado em</dt><dd class="text-gray-900">{{ $sr->resolved_at->format('d/m/Y H:i') }}</dd></div>@endif
                    </dl>

                    @if ($attendant && $sr->isActive())
                        <form method="POST" action="{{ route('sector-requests.assign', $sr) }}" class="flex gap-2 border-t border-gray-100 pt-3">
                            @csrf
                            <select name="assignee_id" class="form-control py-1.5 text-sm" aria-label="Responsável">
                                @foreach ($members as $p)
                                    <option value="{{ $p->id }}" @selected(($sr->assignee_id ?? $me->id) === $p->id)>{{ $p->id === $me->id ? 'Eu' : $p->name }}</option>
                                @endforeach
                            </select>
                            <button class="btn-secondary whitespace-nowrap px-3 text-sm">{{ $sr->assignee_id || ! $members->contains('id', $me->id) ? 'Passar' : 'Assumir' }}</button>
                        </form>
                    @endif

                    <div class="flex flex-wrap gap-2 border-t border-gray-100 pt-3">
                        @if ($attendant && $sr->isActive())
                            <form method="POST" action="{{ route('sector-requests.status', $sr) }}">@csrf<input type="hidden" name="status" value="concluido"><button class="btn bg-green-600 text-sm text-white hover:bg-green-700">✓ Concluir</button></form>
                        @endif
                        @if ($sr->isActive() && ($isRequester || $attendant))
                            <form method="POST" action="{{ route('sector-requests.status', $sr) }}" onsubmit="return confirm('Cancelar este pedido?')">@csrf<input type="hidden" name="status" value="cancelado"><button class="btn border border-gray-300 bg-white text-sm text-gray-700 hover:bg-gray-50">Cancelar pedido</button></form>
                        @endif
                        @if (! $sr->isActive() && $sr->updated_at->gt(now()->subDays(15)))
                            <form method="POST" action="{{ route('sector-requests.status', $sr) }}">@csrf<input type="hidden" name="status" value="em_andamento"><button class="link text-sm">Reabrir</button></form>
                        @endif
                    </div>
                </section>

                <section class="card rounded-lg p-5">
                    <h3 class="mb-3 font-semibold text-gray-800">Arquivos</h3>
                    @forelse ($sr->attachments as $file)
                        <a href="{{ route('sector-requests.download', [$sr, $file]) }}" class="link block break-words py-0.5 text-sm">📎 {{ $file->name }}</a>
                    @empty
                        <p class="text-sm text-gray-500">Nenhum arquivo.</p>
                    @endforelse
                </section>
            </aside>
        </div>
    </div>
</x-app-layout>
