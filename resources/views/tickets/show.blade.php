@php
    use App\Enums\TicketPriority;
    use App\Enums\TicketStatus;
    $me = Auth::user();
    $isStaff = $me->isStaff();
@endphp

<x-app-layout>
    <x-slot name="title">{{ $ticket->number }} {{ $ticket->title }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <a href="{{ route('tickets.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Voltar para chamados</a>
                <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">
                    <span class="text-gray-400">{{ $ticket->number }}</span> {{ $ticket->title }}
                </h2>
                <div class="mt-2 flex flex-wrap items-center gap-2">
                    <x-status-badge :status="$ticket->status" />
                    <x-priority-badge :priority="$ticket->priority" />
                    @if ($ticket->isOverdue())
                        <span class="badge bg-red-600 text-white">Atrasado</span>
                    @endif
                </div>
            </div>

            <div class="flex flex-wrap gap-2">
                @if ($isStaff && $ticket->assignee_id !== $me->id && $ticket->status->isActive())
                    <form method="POST" action="{{ route('tickets.assign', $ticket) }}">
                        @csrf
                        <input type="hidden" name="expected_assignee" value="{{ $ticket->assignee_id }}">
                        <button class="btn-primary">Assumir chamado</button>
                    </form>
                @endif

                @if ($isStaff && in_array($ticket->status, [TicketStatus::Resolvido, TicketStatus::Fechado], true) && ! $ticket->merged_into_id)
                    <a href="{{ route('knowledge.create', ['chamado' => $ticket->id]) }}" class="btn-secondary" title="Transformar a solução em artigo da base de conhecimento">📘 Virar artigo</a>
                @endif

                @if ($ticket->requester_id === $me->id && $ticket->status === TicketStatus::Resolvido)
                    <a href="#confirmar" class="btn bg-green-600 text-white hover:bg-green-700">✓ Confirmar solução e fechar</a>
                @endif
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto grid gap-6 px-4 sm:px-6 lg:grid-cols-3 lg:px-8">

            {{-- Coluna principal --}}
            <div class="space-y-6 lg:col-span-2">
                {{-- Mesclado em outro chamado (duplicado) --}}
                @if ($ticket->mergedInto)
                    <div class="rounded-lg border border-sky-200 bg-sky-50 p-4 text-sm text-sky-900">
                        🔗 Este chamado foi unido ao
                        <a href="{{ route('tickets.show', $ticket->mergedInto) }}" class="font-semibold underline">{{ $ticket->mergedInto->number }} {{ $ticket->mergedInto->title }}</a>,
                        que trata do mesmo assunto. As atualizações continuam por lá.
                    </div>
                @endif

                @if ($ticket->mergedTickets->isNotEmpty() && $isStaff)
                    <div class="rounded-lg border border-gray-200 bg-white p-4 text-sm text-gray-700">
                        🔗 Duplicados unidos a este chamado:
                        @foreach ($ticket->mergedTickets as $dup)
                            <a href="{{ route('tickets.show', $dup) }}" class="link">{{ $dup->number }}</a>@if (! $loop->last), @endif
                        @endforeach
                        <span class="text-gray-500">— quem abriu cada um agora acompanha este chamado.</span>
                    </div>
                @endif

                {{-- Aprovação (solicitações do catálogo) --}}
                @if ($ticket->isAwaitingApproval())
                    <div class="rounded-lg border border-yellow-200 bg-yellow-50 p-4 text-sm text-yellow-900">
                        ✋ Aguardando aprovação de <b>{{ $ticket->approver?->name ?? 'um administrador' }}</b>. O prazo de atendimento começa depois da aprovação.
                        @can('approve', $ticket)
                            <form method="POST" action="{{ route('approvals.decide', $ticket) }}" class="mt-3 space-y-2" x-data="{ recusar: false }">
                                @csrf
                                <textarea name="comment" rows="2" maxlength="2000" class="form-control" :placeholder="recusar ? 'Motivo da recusa (obrigatório)' : 'Comentário (opcional)'"></textarea>
                                <div class="flex justify-end gap-2">
                                    <button name="decision" value="recusar" @click="recusar = true" class="btn border border-red-300 bg-white text-red-700 hover:bg-red-50">✕ Recusar</button>
                                    <button name="decision" value="aprovar" class="btn bg-green-600 text-white hover:bg-green-700">✓ Aprovar</button>
                                </div>
                            </form>
                        @endcan
                    </div>
                @elseif ($ticket->approval_decided_at)
                    <div @class([
                        'rounded-lg border p-4 text-sm',
                        'border-red-200 bg-red-50 text-red-900' => $ticket->status === TicketStatus::Recusado,
                        'border-green-200 bg-green-50 text-green-900' => $ticket->status !== TicketStatus::Recusado,
                    ])>
                        {{ $ticket->status === TicketStatus::Recusado ? '✕ Recusada' : '✓ Aprovada' }}
                        por <b>{{ $ticket->approvalDecidedBy?->name ?? '—' }}</b> em {{ $ticket->approval_decided_at->format('d/m/Y H:i') }}.
                        @if ($ticket->approval_comment)<span class="mt-1 block italic">“{{ $ticket->approval_comment }}”</span>@endif
                    </div>
                @endif

                {{-- Descrição original --}}
                <article class="card rounded-lg p-6">
                    <header class="mb-3 flex flex-wrap items-baseline justify-between gap-2 text-sm">
                        <span class="font-semibold text-gray-900">{{ $ticket->requester->name }}</span>
                        <time class="text-gray-500" datetime="{{ $ticket->created_at->toIso8601String() }}">
                            abriu em {{ $ticket->created_at->format('d/m/Y \à\s H:i') }}
                        </time>
                    </header>
                    <div class="text-sm leading-relaxed text-gray-800">{!! nl2br(e($ticket->description)) !!}</div>
                    <x-attachment-list :ticket="$ticket" :attachments="$ticket->attachments" />
                </article>

                {{-- Linha do tempo --}}
                <div class="space-y-4">
                    @foreach ($timeline as $entry)
                        @if ($entry['type'] === 'event')
                            <div class="flex items-center gap-2 px-2 text-xs text-gray-500">
                                <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-gray-400"></span>
                                <span>
                                    {{ $entry['item']->description }}
                                    @if ($entry['item']->user) · {{ $entry['item']->user->name }} @endif
                                    · <span title="{{ $entry['at']->format('d/m/Y H:i') }}">{{ $entry['at']->diffForHumans() }}</span>
                                </span>
                            </div>
                        @else
                            @php($reply = $entry['item'])
                            <article id="resposta-{{ $reply->id }}" @class([
                                'rounded-lg p-5 shadow-sm',
                                'border border-amber-200 bg-amber-50' => $reply->is_internal,
                                'bg-indigo-50/60 border border-indigo-100' => ! $reply->is_internal && $reply->user->isStaff(),
                                'bg-white' => ! $reply->is_internal && ! $reply->user->isStaff(),
                            ])>
                                <header class="mb-2 flex flex-wrap items-center justify-between gap-2 text-sm">
                                    <div class="flex items-center gap-2">
                                        <span class="font-semibold text-gray-900">{{ $reply->user->name }}</span>
                                        @if ($reply->user->isStaff())
                                            <span class="badge bg-indigo-100 text-indigo-700">{{ $reply->user->role->label() }}</span>
                                        @endif
                                        @if ($reply->is_internal)
                                            <span class="badge bg-amber-200 text-amber-900">🔒 Nota interna</span>
                                        @endif
                                        @if ($reply->via === 'email')
                                            <span class="badge bg-sky-100 text-sky-800" title="Recebida por resposta de e-mail">✉️ via e-mail</span>
                                        @endif
                                    </div>
                                    <time class="text-gray-500" title="{{ $reply->created_at->format('d/m/Y H:i') }}">{{ $reply->created_at->diffForHumans() }}</time>
                                </header>
                                <div class="text-sm leading-relaxed text-gray-800">{!! nl2br(e($reply->body)) !!}</div>
                                <x-attachment-list :ticket="$ticket" :attachments="$reply->attachments" />
                            </article>
                        @endif
                    @endforeach
                </div>

                {{-- Confirmar solução + avaliação (só o solicitante, com o chamado resolvido) --}}
                @if ($ticket->requester_id === $me->id && $ticket->status === TicketStatus::Resolvido)
                    <form id="confirmar" method="POST" action="{{ route('tickets.close', $ticket) }}"
                          class="card scroll-mt-24 space-y-4 rounded-lg border-2 border-green-200 p-6"
                          x-data="{ rating: {{ (int) old('rating', 0) }}, hover: 0 }">
                        @csrf
                        <div>
                            <h3 class="font-semibold text-gray-800">O problema foi resolvido?</h3>
                            <p class="text-sm text-gray-600">Se sim, confirme para fechar o chamado. A avaliação é opcional e ajuda a TI a melhorar.</p>
                        </div>

                        <fieldset>
                            <legend class="form-label">Como foi o atendimento?</legend>
                            <div class="flex items-center gap-1" @mouseleave="hover = 0">
                                @for ($i = 1; $i <= 5; $i++)
                                    <label class="cursor-pointer text-3xl leading-none transition"
                                           :class="(hover || rating) >= {{ $i }} ? 'text-amber-400' : 'text-gray-300'"
                                           @mouseenter="hover = {{ $i }}">
                                        <input type="radio" name="rating" value="{{ $i }}" class="sr-only" x-model.number="rating"
                                               aria-label="{{ $i }} de 5">
                                        ★
                                    </label>
                                @endfor
                                <span class="ms-2 text-sm text-gray-500"
                                      x-text="['', 'Ruim', 'Regular', 'Bom', 'Muito bom', 'Excelente'][hover || rating]"></span>
                            </div>
                            <x-input-error :messages="$errors->get('rating')" class="mt-1" />
                        </fieldset>

                        <div x-show="rating" x-cloak>
                            <label for="rating_comment" class="form-label">Comentário (opcional)</label>
                            <textarea id="rating_comment" name="rating_comment" rows="2" maxlength="1000" class="form-control"
                                      placeholder="O que foi bom ou o que poderia melhorar?">{{ old('rating_comment') }}</textarea>
                        </div>

                        <button class="btn bg-green-600 text-white hover:bg-green-700">✓ Confirmar solução e fechar</button>
                    </form>
                @endif

                {{-- Responder --}}
                @can('reply', $ticket)
                    <form method="POST" action="{{ route('tickets.replies.store', $ticket) }}" enctype="multipart/form-data"
                          class="card space-y-4 rounded-lg p-6" x-data="{ internal: {{ old('is_internal') ? 'true' : 'false' }} }"
                          :class="internal && 'ring-2 ring-amber-300'">
                        @csrf
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <h3 class="font-semibold text-gray-800">Responder</h3>

                            @if ($isStaff && $cannedReplies->isNotEmpty())
                                {{-- Resposta pronta: troca {nome}/{chamado} e insere onde está o cursor --}}
                                <select aria-label="Inserir resposta pronta" class="form-control w-auto py-1 text-sm"
                                        x-data="{ replies: @js($cannedReplies->pluck('body', 'id')), vars: @js(['{nome}' => Str::before($ticket->requester->name, ' '), '{chamado}' => $ticket->number]) }"
                                        @change="
                                            if (! $el.value) return;
                                            let text = replies[$el.value];
                                            for (const [tag, value] of Object.entries(vars)) text = text.replaceAll(tag, value);
                                            const box = document.getElementById('body');
                                            const start = box.selectionStart ?? box.value.length, end = box.selectionEnd ?? start;
                                            box.setRangeText(text, start, end, 'end');
                                            box.focus();
                                            $el.value = '';
                                        ">
                                    <option value="">Inserir resposta pronta…</option>
                                    @foreach ($cannedReplies as $canned)
                                        <option value="{{ $canned->id }}">{{ $canned->title }}</option>
                                    @endforeach
                                </select>
                            @elseif ($isStaff)
                                <a href="{{ route('canned.index') }}" class="text-xs text-gray-500 hover:text-gray-700">+ Criar respostas prontas</a>
                            @endif
                        </div>

                        <div>
                            <label for="body" class="sr-only">Mensagem</label>
                            <textarea id="body" name="body" rows="5" required maxlength="10000" class="form-control"
                                      :placeholder="internal ? 'Nota interna — o solicitante NÃO verá esta mensagem.' : 'Escreva sua resposta…'">{{ old('body') }}</textarea>
                            <x-input-error :messages="$errors->get('body')" class="mt-1" />
                        </div>

                        <div>
                            <input name="attachments[]" type="file" multiple aria-label="Anexos"
                                   class="block w-full text-sm text-gray-600 file:me-3 file:rounded-md file:border-0 file:bg-indigo-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-indigo-700 hover:file:bg-indigo-100">
                            <x-input-error :messages="$errors->get('attachments')" class="mt-1" />
                            <x-input-error :messages="collect($errors->get('attachments.*'))->flatten()->all()" class="mt-1" />
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 pt-4">
                            @if ($isStaff)
                                <div class="flex flex-wrap items-center gap-4">
                                    <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                                        <input type="checkbox" name="is_internal" value="1" x-model="internal"
                                               class="rounded border-gray-300 text-amber-600 focus:ring-amber-500">
                                        Nota interna
                                    </label>
                                    <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                                        e mudar para
                                        <select name="status" class="form-control w-auto py-1">
                                            <option value="">(manter status)</option>
                                            @foreach (TicketStatus::manageable() as $s)
                                                @continue($s === $ticket->status)
                                                <option value="{{ $s->value }}" @selected(old('status') === $s->value)>{{ $s->label() }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label class="inline-flex items-center gap-2 text-sm text-gray-700" title="Opcional: registra o tempo gasto junto com a resposta">
                                        ⏱
                                        <input name="time_spent" value="{{ old('time_spent') }}" placeholder="tempo (ex.: 30min)" class="form-control w-32 py-1">
                                    </label>
                                </div>
                            @else
                                <span></span>
                            @endif

                            <button type="submit" class="btn-primary" :class="internal && '!bg-amber-600 hover:!bg-amber-500'"
                                    x-text="internal ? 'Salvar nota interna' : 'Enviar resposta'">Enviar resposta</button>
                        </div>
                    </form>
                @else
                    <div class="rounded-lg border border-dashed border-gray-300 p-6 text-center text-sm text-gray-500">
                        Este chamado está fechado. Se o problema voltar, abra um novo chamado
                        e cite o número {{ $ticket->number }}.
                    </div>
                @endcan
            </div>

            {{-- Barra lateral --}}
            <aside class="space-y-6">
                <section class="card rounded-lg p-5">
                    <h3 class="mb-3 font-semibold text-gray-800">Detalhes</h3>
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between gap-4"><dt class="text-gray-500">Solicitante</dt><dd class="text-right text-gray-900">{{ $ticket->requester->name }}@if($ticket->requester->department)<br><span class="text-xs text-gray-500">{{ $ticket->requester->department }}</span>@endif</dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-gray-500">Categoria</dt><dd class="text-gray-900">{{ $ticket->category?->name ?? '—' }}</dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-gray-500">Responsável</dt><dd class="text-gray-900">{{ $ticket->assignee?->name ?? 'Ninguém ainda' }}</dd></div>
                        @if ($ticket->asset)
                            <div class="flex justify-between gap-4">
                                <dt class="text-gray-500">Equipamento</dt>
                                <dd class="text-right text-gray-900">
                                    @can('inventario')
                                        <a href="{{ route('assets.show', $ticket->asset) }}" class="link">{{ $ticket->asset->label() }}</a>
                                    @else
                                        {{ $ticket->asset->label() }}
                                    @endcan
                                </dd>
                            </div>
                        @endif
                        @if ($ticket->problem && $isStaff)
                            <div class="flex justify-between gap-4">
                                <dt class="text-gray-500">Problema</dt>
                                <dd class="text-right"><a href="{{ route('problems.show', $ticket->problem) }}" class="link">{{ $ticket->problem->number }}</a>
                                    <span class="badge {{ $ticket->problem->badgeClasses() }}">{{ $ticket->problem->statusLabel() }}</span></dd>
                            </div>
                        @endif
                        <div class="flex justify-between gap-4"><dt class="text-gray-500">Aberto em</dt><dd class="text-gray-900">{{ $ticket->created_at->format('d/m/Y H:i') }}</dd></div>
                        @if ($ticket->first_response_due_at)
                            <div class="flex justify-between gap-4">
                                <dt class="text-gray-500">1ª resposta</dt>
                                <dd class="text-right text-sm">
                                    @if ($ticket->first_response_at)
                                        <span @class(['text-green-700' => $ticket->metFirstResponse(), 'text-red-600' => ! $ticket->metFirstResponse()])>
                                            {{ $ticket->metFirstResponse() ? '✓' : '✕' }} {{ $ticket->first_response_at->format('d/m H:i') }}
                                        </span>
                                    @elseif ($ticket->isFirstResponseOverdue())
                                        <span class="font-semibold text-red-600">Vencida ({{ $ticket->first_response_due_at->format('d/m H:i') }})</span>
                                    @elseif ($ticket->status->isActive())
                                        <span class="text-gray-600">até {{ $ticket->first_response_due_at->format('d/m H:i') }}</span>
                                    @else
                                        —
                                    @endif
                                </dd>
                            </div>
                        @endif
                        <div class="flex justify-between gap-4"><dt class="text-gray-500">Prazo (SLA)</dt><dd class="text-right"><x-due-date :ticket="$ticket" /></dd></div>
                        @if ($ticket->impact && $isStaff)
                            <div class="flex justify-between gap-4">
                                <dt class="text-gray-500">Impacto / urgência</dt>
                                <dd class="text-right text-gray-900">{{ \App\Support\PriorityMatrix::IMPACTS[$ticket->impact] ?? $ticket->impact }}<br><span class="text-xs text-gray-500">{{ \App\Support\PriorityMatrix::URGENCIES[$ticket->urgency] ?? $ticket->urgency }}</span></dd>
                            </div>
                        @endif
                        @if ($ticket->resolved_at)
                            <div class="flex justify-between gap-4"><dt class="text-gray-500">Resolvido em</dt><dd class="text-gray-900">{{ $ticket->resolved_at->format('d/m/Y H:i') }}</dd></div>
                        @endif
                        @if ($ticket->closed_at)
                            <div class="flex justify-between gap-4"><dt class="text-gray-500">Fechado em</dt><dd class="text-gray-900">{{ $ticket->closed_at->format('d/m/Y H:i') }}</dd></div>
                        @endif
                        @if ($ticket->rating)
                            <div class="flex justify-between gap-4">
                                <dt class="text-gray-500">Avaliação</dt>
                                <dd class="text-right">
                                    <span class="text-amber-400" aria-label="{{ $ticket->rating }} de 5">{{ str_repeat('★', $ticket->rating) }}</span><span class="text-gray-300">{{ str_repeat('★', 5 - $ticket->rating) }}</span>
                                    @if ($ticket->rating_comment)
                                        <br><span class="text-xs italic text-gray-600">“{{ $ticket->rating_comment }}”</span>
                                    @endif
                                </dd>
                            </div>
                        @endif
                    </dl>
                </section>

                @can('manage', $ticket)
                    <form method="POST" action="{{ route('tickets.update', $ticket) }}" class="card space-y-4 rounded-lg p-5">
                        @csrf
                        @method('PATCH')
                        <h3 class="font-semibold text-gray-800">Gerenciar</h3>

                        <div>
                            <label for="m_status" class="form-label">Status</label>
                            <select id="m_status" name="status" class="form-control">
                                @foreach (TicketStatus::manageable() as $s)
                                    <option value="{{ $s->value }}" @selected($ticket->status === $s)>{{ $s->label() }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="m_priority" class="form-label">Prioridade</label>
                            <select id="m_priority" name="priority" class="form-control">
                                @foreach (TicketPriority::cases() as $p)
                                    <option value="{{ $p->value }}" @selected($ticket->priority === $p)>{{ $p->label() }} ({{ $p->slaHours() }}h)</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="m_category" class="form-label">Categoria</label>
                            <select id="m_category" name="category_id" class="form-control">
                                <option value="">—</option>
                                @foreach ($categories as $c)
                                    <option value="{{ $c->id }}" @selected($ticket->category_id === $c->id)>{{ $c->name }}{{ $c->active ? '' : ' (inativa)' }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="m_assignee" class="form-label">Responsável</label>
                            <select id="m_assignee" name="assignee_id" class="form-control">
                                <option value="">Ninguém</option>
                                @foreach ($staff as $s)
                                    <option value="{{ $s->id }}" @selected($ticket->assignee_id === $s->id)>{{ $s->name }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('assignee_id')" class="mt-1" />
                        </div>

                        <div>
                            <label for="m_asset" class="form-label">Equipamento</label>
                            <select id="m_asset" name="asset_id" class="form-control">
                                <option value="">—</option>
                                {{-- Equipamentos de quem abriu o chamado primeiro --}}
                                @foreach ($assets->groupBy(fn ($a) => $requesterEmployeeId && $a->employee_id === $requesterEmployeeId ? 'Com '.Str::before($ticket->requester->name, ' ') : 'Outros equipamentos')->sortKeysUsing(fn ($a, $b) => ($a === 'Outros equipamentos') <=> ($b === 'Outros equipamentos')) as $group => $items)
                                    @continue($items->isEmpty())
                                    <optgroup label="{{ $group }}">
                                        @foreach ($items as $a)
                                            <option value="{{ $a->id }}" @selected($ticket->asset_id === $a->id)>{{ $a->label() }}{{ $group === 'Outros equipamentos' && $a->employee ? ' · '.$a->employee->name : '' }}</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                            <p class="mt-1 text-xs text-gray-500">Liga o chamado ao ativo do inventário (histórico de defeitos).</p>
                            <x-input-error :messages="$errors->get('asset_id')" class="mt-1" />
                        </div>

                        <div>
                            <label for="m_problem" class="form-label">Problema (causa raiz)</label>
                            <select id="m_problem" name="problem_id" class="form-control">
                                <option value="">—</option>
                                @foreach ($problems as $p)
                                    <option value="{{ $p->id }}" @selected($ticket->problem_id === $p->id)>{{ $p->number }} {{ Str::limit($p->title, 40) }}</option>
                                @endforeach
                            </select>
                            <a href="{{ route('problems.create', ['chamado' => $ticket->id]) }}" class="mt-1 inline-block text-xs text-gray-500 hover:text-gray-700">+ Registrar novo problema a partir deste chamado</a>
                        </div>

                        <button type="submit" class="btn-primary w-full">Salvar alterações</button>
                    </form>

                    {{-- Mesclar duplicado --}}
                    @unless ($ticket->status->isFinal())
                        <form method="POST" action="{{ route('tickets.merge', $ticket) }}" class="card space-y-3 rounded-lg p-5"
                              onsubmit="return confirm('Unir este chamado ao informado? Este será fechado e quem abriu passa a acompanhar o outro.')">
                            @csrf
                            <h3 class="font-semibold text-gray-800">Mesclar duplicado</h3>
                            <p class="text-xs text-gray-500">Mesmo assunto de outro chamado? Este é fechado, o texto vai como nota interna para o outro e quem abriu passa a acompanhá-lo.</p>
                            <div class="flex gap-2">
                                <input name="target" value="{{ old('target') }}" required placeholder="Nº do chamado (ex.: 42)" aria-label="Número do chamado de destino" class="form-control min-w-0 flex-1">
                                <button class="btn-secondary px-3">Mesclar</button>
                            </div>
                            <x-input-error :messages="$errors->get('target')" />
                        </form>
                    @endunless
                @endcan

                {{-- Acompanhantes (CC) --}}
                <section class="card rounded-lg p-5">
                    <h3 class="font-semibold text-gray-800">Acompanhantes</h3>
                    <p class="mt-1 text-xs text-gray-500">Recebem as atualizações por e-mail e podem responder.</p>

                    <ul class="mt-3 space-y-1.5 text-sm">
                        @forelse ($ticket->watchers as $watcher)
                            <li class="flex items-center justify-between gap-2">
                                <span class="text-gray-800">{{ $watcher->name }}</span>
                                @if ($watcher->is(Auth::user()) || Auth::user()->can('manageWatchers', $ticket))
                                    <form method="POST" action="{{ route('tickets.watchers.destroy', [$ticket, $watcher]) }}">
                                        @csrf @method('DELETE')
                                        <button class="text-xs text-gray-400 hover:text-red-600" title="Remover">{{ $watcher->is(Auth::user()) ? 'Sair' : '✕' }}</button>
                                    </form>
                                @endif
                            </li>
                        @empty
                            <li class="text-gray-500">Ninguém além do solicitante.</li>
                        @endforelse
                    </ul>

                    @can('manageWatchers', $ticket)
                        <form method="POST" action="{{ route('tickets.watchers.store', $ticket) }}" class="mt-3 flex gap-2">
                            @csrf
                            <select name="user_id" required class="form-control min-w-0 flex-1" aria-label="Incluir acompanhante">
                                <option value="">Incluir pessoa…</option>
                                @foreach ($people as $person)
                                    @continue($person->id === $ticket->requester_id || $ticket->watchers->contains($person))
                                    <option value="{{ $person->id }}">{{ $person->name }}</option>
                                @endforeach
                            </select>
                            <button class="btn-secondary px-3">Incluir</button>
                        </form>
                        <x-input-error :messages="$errors->get('user_id')" class="mt-1" />
                    @endcan
                </section>

                {{-- Apontamento de horas (só a equipe) --}}
                @can('logTime', $ticket)
                    <section class="card rounded-lg p-5">
                        <div class="flex items-baseline justify-between">
                            <h3 class="font-semibold text-gray-800">Tempo gasto</h3>
                            <span class="text-lg font-semibold text-indigo-600">{{ \App\Models\TicketTimeEntry::format($ticket->timeEntries->sum('minutes')) }}</span>
                        </div>

                        <ul class="mt-3 space-y-2 text-sm">
                            @forelse ($ticket->timeEntries as $entry)
                                <li class="flex items-start justify-between gap-2">
                                    <span class="min-w-0">
                                        <span class="font-medium text-gray-800">{{ \App\Models\TicketTimeEntry::format($entry->minutes) }}</span>
                                        <span class="text-gray-500">· {{ $entry->user->name }} · {{ $entry->worked_on->format('d/m') }}</span>
                                        @if ($entry->description)<span class="block truncate text-xs text-gray-500">{{ $entry->description }}</span>@endif
                                    </span>
                                    @if ($entry->user_id === Auth::id() || Auth::user()->isAdmin())
                                        <form method="POST" action="{{ route('tickets.time.destroy', [$ticket, $entry]) }}">
                                            @csrf @method('DELETE')
                                            <button class="text-xs text-gray-400 hover:text-red-600" title="Remover apontamento">✕</button>
                                        </form>
                                    @endif
                                </li>
                            @empty
                                <li class="text-gray-500">Nenhum apontamento ainda.</li>
                            @endforelse
                        </ul>

                        <form method="POST" action="{{ route('tickets.time.store', $ticket) }}" class="mt-4 space-y-2 border-t border-gray-100 pt-4">
                            @csrf
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label for="duration" class="form-label">Tempo</label>
                                    <input id="duration" name="duration" value="{{ old('duration') }}" required placeholder="1h30" class="form-control">
                                </div>
                                <div>
                                    <label for="worked_on" class="form-label">Data</label>
                                    <input id="worked_on" name="worked_on" type="date" max="9999-12-31" value="{{ old('worked_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required class="form-control">
                                </div>
                            </div>
                            <input name="description" value="{{ old('description') }}" maxlength="255" placeholder="O que foi feito (opcional)" aria-label="Descrição" class="form-control">
                            <x-input-error :messages="$errors->get('duration')" />
                            <x-input-error :messages="$errors->get('worked_on')" />
                            <button class="btn-secondary w-full">Apontar tempo</button>
                        </form>
                    </section>
                @endcan
            </aside>
        </div>
    </div>
</x-app-layout>
