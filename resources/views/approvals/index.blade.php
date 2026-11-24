@php
    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $total = $pending->count() + $purchases->count() + $expenses->count();
    $me = Auth::user();
@endphp

<x-app-layout>
    <x-slot name="title">Aprovações</x-slot>
    <x-slot name="header">
        <div>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Aprovações</h2>
            <p class="mt-1 text-sm text-gray-500">Tudo o que espera a sua decisão num só lugar: compras, reembolsos e solicitações do catálogo de TI.</p>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <x-input-error :messages="$errors->get('decision')" />

            @if ($actingFor->isNotEmpty())
                <div class="rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">
                    Hoje você também aprova por: <b>{{ $actingFor->map(fn ($d) => $d->user->name.' (até '.$d->ends_on->format('d/m').')')->join(', ') }}</b>.
                </div>
            @endif

            @if ($total === 0)
                <div class="card rounded-lg p-10 text-center text-sm text-gray-500">Nada esperando a sua aprovação. 🎉</div>
            @endif

            {{-- Compras --}}
            @if ($purchases->isNotEmpty())
                <section class="card overflow-hidden rounded-lg">
                    <h3 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">🛒 Compras <span class="text-sm font-normal text-gray-500">({{ $purchases->count() }})</span></h3>
                    <ul class="divide-y divide-gray-100">
                        @foreach ($purchases as $p)
                            <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                                <div class="min-w-0">
                                    <a href="{{ route('purchases.show', $p) }}" class="font-medium text-gray-900 hover:text-indigo-700"><span class="text-gray-400">{{ $p->number }}</span> {{ $p->title }}</a>
                                    <div class="text-xs text-gray-500">
                                        {{ $p->requester?->name }}{{ $p->sector ? " · {$p->sector->name}" : '' }} · {{ $p->items_count }} item(ns) ·
                                        <span @class(['font-semibold text-red-600' => $p->isStalled()])>há {{ $p->daysInStatus() }} dia(s)</span>
                                        @if ($p->approver_id && $p->approver_id !== $me->id) · <span class="text-sky-700">no lugar de {{ $p->approver?->name }}</span>@endif
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span class="font-semibold tabular-nums text-gray-900">{{ $brl($p->estimated_total) }}</span>
                                    <form method="POST" action="{{ route('purchases.decide', $p) }}">@csrf<button name="decision" value="aprovada" class="btn bg-green-600 px-3 py-1.5 text-sm text-white hover:bg-green-700">✓ Aprovar</button></form>
                                    <a href="{{ route('purchases.show', $p) }}" class="btn-secondary px-3 py-1.5 text-sm">Abrir</a>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            {{-- Reembolsos --}}
            @if ($expenses->isNotEmpty())
                <section class="card overflow-hidden rounded-lg">
                    <h3 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">🧾 Reembolsos <span class="text-sm font-normal text-gray-500">({{ $expenses->count() }})</span></h3>
                    <ul class="divide-y divide-gray-100">
                        @foreach ($expenses as $c)
                            <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                                <div class="min-w-0">
                                    <a href="{{ route('expenses.show', $c) }}" class="font-medium text-gray-900 hover:text-indigo-700"><span class="text-gray-400">{{ $c->number }}</span> {{ $c->title }}</a>
                                    <div class="text-xs text-gray-500">
                                        {{ $c->requester?->name }}{{ $c->sector ? " · {$c->sector->name}" : '' }} · {{ $c->items_count }} gasto(s) · enviado {{ $c->created_at->diffForHumans() }}
                                        @if ($c->approver_id && $c->approver_id !== $me->id) · <span class="text-sky-700">no lugar de {{ $c->approver?->name }}</span>@endif
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span class="font-semibold tabular-nums text-gray-900">{{ $brl($c->total) }}</span>
                                    <a href="{{ route('expenses.show', $c) }}" class="btn-primary px-3 py-1.5 text-sm" title="Confira os comprovantes antes de aprovar">Ver comprovantes</a>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            {{-- Catálogo de TI --}}
            @if ($pending->isNotEmpty())
                <h3 class="font-semibold text-gray-800">💻 Solicitações do catálogo de TI <span class="text-sm font-normal text-gray-500">({{ $pending->count() }})</span></h3>
            @endif
            @foreach ($pending as $ticket)
                <article class="card rounded-lg p-5" x-data="{ recusar: {{ old('decision') === 'recusar' ? 'true' : 'false' }} }">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <a href="{{ route('tickets.show', $ticket) }}" class="font-semibold text-gray-900 hover:text-indigo-700">
                                <span class="text-gray-400">{{ $ticket->number }}</span> {{ $ticket->title }}
                            </a>
                            <p class="text-sm text-gray-500">
                                {{ $ticket->requester->name }}{{ $ticket->requester->sector ? ' · '.$ticket->requester->sector->name : '' }}
                                · pedido {{ $ticket->created_at->diffForHumans() }}
                            </p>
                        </div>
                        <x-status-badge :status="$ticket->status" />
                    </div>

                    <div class="mt-3 whitespace-pre-line rounded-md bg-gray-50 p-3 text-sm text-gray-800">{{ $ticket->description }}</div>

                    <form method="POST" action="{{ route('approvals.decide', $ticket) }}" class="mt-4 space-y-3">
                        @csrf
                        <textarea name="comment" rows="2" maxlength="2000" class="form-control"
                                  :placeholder="recusar ? 'Motivo da recusa (obrigatório)' : 'Comentário para quem pediu (opcional)'">{{ old('comment') }}</textarea>
                        <x-input-error :messages="$errors->get('comment')" />
                        <div class="flex flex-wrap justify-end gap-2">
                            <button name="decision" value="recusar" @click="recusar = true" class="btn border border-red-300 bg-white text-red-700 hover:bg-red-50">✕ Recusar</button>
                            <button name="decision" value="aprovar" class="btn bg-green-600 text-white hover:bg-green-700">✓ Aprovar e enviar para a TI</button>
                        </div>
                    </form>
                </article>
            @endforeach

            {{-- Substituto --}}
            <section class="card rounded-lg p-5" x-data="{ open: {{ $errors->hasAny(['delegate_id', 'starts_on', 'ends_on']) ? 'true' : 'false' }} }">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h3 class="font-semibold text-gray-800">Substituto nas suas ausências</h3>
                        <p class="text-sm text-gray-500">Vai sair de férias ou viajar? Indique quem aprova por você no período: nada fica parado.</p>
                    </div>
                    <button type="button" @click="open = ! open" class="btn-secondary">+ Indicar substituto</button>
                </div>

                @foreach ($myDelegations as $d)
                    <div class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-md bg-gray-50 px-3 py-2 text-sm">
                        <span>
                            <b>{{ $d->delegate->name }}</b> de {{ $d->starts_on->format('d/m/Y') }} a {{ $d->ends_on->format('d/m/Y') }}
                            @if ($d->isActive())<span class="badge ms-1 bg-green-100 text-green-800">valendo agora</span>@endif
                            @if ($d->note)<span class="text-gray-500"> · {{ $d->note }}</span>@endif
                        </span>
                        <form method="POST" action="{{ route('approvals.delegations.destroy', $d) }}" onsubmit="return confirm('Cancelar esta substituição?')">
                            @csrf @method('DELETE')
                            <button class="text-xs text-red-600 hover:text-red-800">Cancelar</button>
                        </form>
                    </div>
                @endforeach

                <form x-show="open" x-cloak method="POST" action="{{ route('approvals.delegations.store') }}" class="mt-4 grid gap-3 border-t border-gray-100 pt-4 sm:grid-cols-[1fr_9rem_9rem]">
                    @csrf
                    <div>
                        <label for="delegate_id" class="form-label">Quem aprova por mim</label>
                        <select id="delegate_id" name="delegate_id" required class="form-control">
                            <option value="">Escolha…</option>
                            @foreach ($people as $p)<option value="{{ $p->id }}" @selected((string) old('delegate_id') === (string) $p->id)>{{ $p->name }}</option>@endforeach
                        </select>
                        <x-input-error :messages="$errors->get('delegate_id')" class="mt-1" />
                    </div>
                    <div>
                        <label for="starts_on" class="form-label">De</label>
                        <input id="starts_on" name="starts_on" type="date" required value="{{ old('starts_on', today()->format('Y-m-d')) }}" class="form-control">
                        <x-input-error :messages="$errors->get('starts_on')" class="mt-1" />
                    </div>
                    <div>
                        <label for="ends_on" class="form-label">Até</label>
                        <input id="ends_on" name="ends_on" type="date" required value="{{ old('ends_on') }}" class="form-control">
                        <x-input-error :messages="$errors->get('ends_on')" class="mt-1" />
                    </div>
                    <input name="note" maxlength="255" value="{{ old('note') }}" placeholder="Recado para o substituto (opcional)" class="form-control sm:col-span-2" aria-label="Recado">
                    <button class="btn-primary">Salvar</button>
                </form>
            </section>

            @if ($decided->isNotEmpty())
                <section class="card overflow-hidden rounded-lg">
                    <h3 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Suas últimas decisões no catálogo</h3>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach ($decided as $ticket)
                            <li class="flex flex-wrap items-center justify-between gap-2 px-5 py-3">
                                <a href="{{ route('tickets.show', $ticket) }}" class="min-w-0 hover:text-indigo-700">
                                    <span class="text-gray-400">{{ $ticket->number }}</span> {{ $ticket->title }} <span class="text-gray-500">· {{ $ticket->requester->name }}</span>
                                </a>
                                <span class="text-xs text-gray-500">
                                    {{ $ticket->status === \App\Enums\TicketStatus::Recusado ? 'Recusada' : 'Aprovada' }} em {{ $ticket->approval_decided_at->format('d/m H:i') }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>
    </div>
</x-app-layout>
