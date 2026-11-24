@php
    use App\Models\PurchaseRequest;

    $me = Auth::user();
    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');

    // Linha do tempo: em que passo está.
    $steps = ['Solicitada', 'Aprovação da diretoria', 'Compras (cotação)', 'Comprada', 'Entrega', 'Entregue'];
    $current = match ($purchase->status) {
        'aguardando_aprovacao', 'ajuste' => 1,
        'aprovada', 'em_cotacao' => 2,
        'comprada' => 3,
        'aguardando_entrega' => 4,
        'entregue' => 6,
        default => null,
    };

    $canDecide = $purchase->canDecide($me);
    $canHandle = $purchase->canBeHandledBy($me);
    $options = $canHandle ? $purchase->purchasingOptions() : [];
@endphp

<x-app-layout>
    <x-slot name="title">{{ $purchase->number }} {{ $purchase->title }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <a href="{{ route('purchases.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Solicitações de compra</a>
                <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight"><span class="text-gray-400">{{ $purchase->number }}</span> {{ $purchase->title }}</h2>
                <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
                    <span class="badge {{ $purchase->badgeClasses() }}">{{ $purchase->statusLabel() }}</span>
                    @if ($purchase->urgency !== 'normal')<span class="badge {{ $purchase->urgencyClasses() }}">{{ $purchase->urgencyLabel() }}</span>@endif
                    @unless ($purchase->isFinished())
                        <span class="text-gray-600">Está com: <b>{{ $purchase->holderLabel() }}</b></span>
                        <span @class(['font-semibold text-red-600' => $purchase->isStalled(), 'text-gray-500' => ! $purchase->isStalled()])>
                            · {{ $purchase->daysInStatus() === 0 ? 'desde hoje' : 'há '.$purchase->daysInStatus().' dia(s)' }}
                        </span>
                    @endunless
                </div>
            </div>
            <div class="flex gap-2">
                @if ($purchase->canEdit($me))
                    <a href="{{ route('purchases.edit', $purchase) }}" class="{{ $purchase->status === 'ajuste' ? 'btn-primary' : 'btn-secondary' }}">{{ $purchase->status === 'ajuste' ? 'Ajustar e reenviar' : 'Editar' }}</a>
                @endif
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8">
            {{-- Caminho da solicitação --}}
            <div class="card rounded-lg p-4">
                @if ($current === null)
                    <p @class(['text-sm font-medium', 'text-red-700' => $purchase->status === 'reprovada', 'text-gray-700' => $purchase->status !== 'reprovada'])>
                        {{ $purchase->status === 'reprovada' ? '✕ Reprovada' : 'Cancelada' }}
                        {{ $purchase->status_since ? 'em '.$purchase->status_since->format('d/m/Y H:i') : '' }}. Veja o motivo no histórico.
                    </p>
                @else
                    <ol class="flex flex-wrap items-center gap-y-2 text-xs sm:text-sm">
                        @foreach ($steps as $i => $label)
                            @php($done = $i < $current)
                            @php($here = $i === $current)
                            <li class="flex items-center">
                                <span @class([
                                    'inline-flex items-center gap-1.5 rounded-full px-3 py-1',
                                    'bg-green-100 text-green-800' => $done,
                                    'bg-indigo-600 text-white font-semibold' => $here,
                                    'bg-gray-100 text-gray-500' => ! $done && ! $here,
                                ])>{{ $done ? '✓' : $i + 1 }} {{ $label }}</span>
                                @unless ($loop->last)<span class="mx-1 h-px w-4 bg-gray-300 sm:w-6"></span>@endunless
                            </li>
                        @endforeach
                    </ol>
                    @if ($purchase->status === 'ajuste')
                        <p class="mt-2 text-sm text-orange-700">↩ Devolvida para {{ $purchase->requester?->name }} ajustar. Depois de ajustada, volta para a aprovação.</p>
                    @endif
                @endif
            </div>

            <div class="grid gap-6 lg:grid-cols-3">
                <div class="space-y-6 lg:col-span-2">
                    {{-- Decisão do diretor --}}
                    @if ($canDecide)
                        <form method="POST" action="{{ route('purchases.decide', $purchase) }}" class="card space-y-3 rounded-lg border-2 border-yellow-300 p-6" x-data="{ decision: '{{ old('decision', '') }}' }">
                            @csrf
                            <h3 class="font-semibold text-gray-800">✋ Sua decisão</h3>
                            <p class="text-sm text-gray-600">Aprovada, segue direto para o setor de Compras. Para devolver ou reprovar, escreva o motivo: {{ $purchase->requester?->name ?? 'quem pediu' }} recebe por e-mail.</p>
                            @if ($budget)
                                @include('purchases._budget')
                            @endif
                            <textarea name="note" rows="2" maxlength="5000" class="form-control" placeholder="Observação (obrigatória para devolver ou reprovar)">{{ old('note') }}</textarea>
                            <x-input-error :messages="$errors->get('note')" />
                            <div class="flex flex-wrap justify-end gap-2">
                                <button name="decision" value="reprovada" class="btn border border-red-300 bg-white text-red-700 hover:bg-red-50">✕ Reprovar</button>
                                <button name="decision" value="ajuste" class="btn border border-orange-300 bg-white text-orange-700 hover:bg-orange-50">↩ Devolver para ajuste</button>
                                <button name="decision" value="aprovada" class="btn bg-green-600 text-white hover:bg-green-700">✓ Aprovar e enviar para Compras</button>
                            </div>
                        </form>
                    @elseif ($purchase->status === 'aguardando_aprovacao')
                        <div class="rounded-lg border border-yellow-200 bg-yellow-50 p-4 text-sm text-yellow-900">
                            ✋ Aguardando a aprovação de <b>{{ $purchase->approver?->name ?? 'quem aprova compras (diretoria geral)' }}</b>.
                        </div>
                    @endif

                    {{-- Compras informa a situação --}}
                    @if ($canHandle)
                        <form method="POST" action="{{ route('purchases.progress', $purchase) }}" enctype="multipart/form-data" class="card space-y-4 rounded-lg border-2 border-indigo-300 p-6"
                              x-data="{ status: @js(old('status', collect($options)->first(fn ($o) => $o !== $purchase->status) ?? $purchase->status)), supplierId: @js((string) old('supplier_id', $purchase->supplier_id ?? '')) }">
                            @csrf
                            <div>
                                <h3 class="font-semibold text-gray-800">🛒 Informar a situação (Compras)</h3>
                                <p class="text-sm text-gray-600">Quem pediu recebe um aviso a cada atualização.</p>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($options as $option)
                                    <label class="cursor-pointer">
                                        <input type="radio" name="status" value="{{ $option }}" x-model="status" class="peer sr-only">
                                        <span class="inline-block rounded-full border px-3 py-1.5 text-sm peer-checked:border-indigo-600 peer-checked:bg-indigo-600 peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-indigo-400">
                                            {{ $option === $purchase->status ? 'Continua “'.$purchase->statusLabel().'”' : PurchaseRequest::statusLabelFor($option) }}
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                            <x-input-error :messages="$errors->get('status')" />

                            <div>
                                <label for="progress-note" class="form-label">Situação *</label>
                                <textarea id="progress-note" name="note" rows="2" required maxlength="5000" class="form-control"
                                          placeholder="Ex.: 3 orçamentos pedidos, retorno até quinta. / Pedido feito, aguardando boleto. / Saiu para entrega.">{{ old('note') }}</textarea>
                                <x-input-error :messages="$errors->get('note')" class="mt-1" />
                            </div>

                            <div class="grid gap-3 sm:grid-cols-2" x-show="['comprada', 'aguardando_entrega', 'entregue'].includes(status) || {{ $purchase->supplier ? 'true' : 'false' }}">
                                <div>
                                    <label for="supplier_id" class="form-label">Fornecedor</label>
                                    @if ($suppliers->isNotEmpty())
                                        <select id="supplier_id" name="supplier_id" x-model="supplierId" class="form-control">
                                            <option value="">Outro (digitar)</option>
                                            @foreach ($suppliers as $s)
                                                <option value="{{ $s->id }}">{{ $s->name }} — {{ $s->scoreLabel() }}</option>
                                            @endforeach
                                        </select>
                                    @endif
                                    <input id="supplier" name="supplier" maxlength="255" value="{{ old('supplier', $purchase->supplier) }}" x-show="! supplierId" placeholder="Nome do fornecedor" class="form-control mt-1">
                                </div>
                                <div>
                                    <label for="final_total" class="form-label">Valor final (R$)</label>
                                    <input id="final_total" name="final_total" type="number" min="0" step="0.01" value="{{ old('final_total', $purchase->final_total) }}" class="form-control">
                                    <x-input-error :messages="$errors->get('final_total')" class="mt-1" />
                                </div>
                                <div>
                                    <label for="order_number" class="form-label">Nº do pedido / NF</label>
                                    <input id="order_number" name="order_number" maxlength="100" value="{{ old('order_number', $purchase->order_number) }}" class="form-control">
                                </div>
                                <div>
                                    <label for="expected_delivery" class="form-label">Previsão de entrega <span x-show="status === 'aguardando_entrega'">*</span></label>
                                    <input id="expected_delivery" name="expected_delivery" type="date" value="{{ old('expected_delivery', $purchase->expected_delivery?->format('Y-m-d')) }}" class="form-control">
                                    <x-input-error :messages="$errors->get('expected_delivery')" class="mt-1" />
                                </div>
                            </div>

                            <div x-show="status === 'entregue' && supplierId" x-cloak class="rounded-md border border-amber-200 bg-amber-50 p-3">
                                <span class="form-label">Como foi este fornecedor? (fica no cadastro dele)</span>
                                <div class="grid gap-3 sm:grid-cols-3">
                                    @foreach (['rating_delivery' => 'Prazo', 'rating_quality' => 'Qualidade'] as $field => $label)
                                        <label class="text-sm">{{ $label }}
                                            <select name="{{ $field }}" class="form-control mt-1 py-1.5">
                                                <option value="">—</option>
                                                @foreach ([5 => '★★★★★ ótimo', 4 => '★★★★ bom', 3 => '★★★ regular', 2 => '★★ ruim', 1 => '★ péssimo'] as $n => $t)<option value="{{ $n }}">{{ $t }}</option>@endforeach
                                            </select>
                                        </label>
                                    @endforeach
                                    <label class="text-sm">Comentário<input name="rating_comment" maxlength="1000" class="form-control mt-1 py-1.5" placeholder="opcional"></label>
                                </div>
                                <x-input-error :messages="$errors->get('rating_quality')" class="mt-1" />
                            </div>

                            <div>
                                <label for="progress-files" class="form-label">Anexar (pedido, NF, comprovante — opcional)</label>
                                <input id="progress-files" name="files[]" type="file" multiple class="block w-full text-sm">
                                @foreach ($errors->get('files.*') as $messages)<x-input-error :messages="$messages" class="mt-1" />@endforeach
                            </div>

                            <div class="flex justify-end">
                                <button class="btn-primary">Salvar situação</button>
                            </div>
                        </form>
                    @endif

                    <section class="card rounded-lg p-6">
                        <h3 class="mb-2 text-sm font-semibold uppercase tracking-wide text-gray-500">Justificativa</h3>
                        <div class="whitespace-pre-line text-sm leading-relaxed text-gray-800">{{ $purchase->justification }}</div>
                    </section>

                    <section class="card overflow-hidden rounded-lg">
                        <div class="flex items-center justify-between border-b border-gray-100 px-6 py-3">
                            <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-500">Itens</h3>
                            <span class="text-sm text-gray-600">Estimado: <b class="tabular-nums">{{ $brl($purchase->estimated_total) }}</b>
                                @if ($purchase->final_total !== null) · final: <b class="tabular-nums">{{ $brl($purchase->final_total) }}</b>@endif
                            </span>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="min-w-full text-sm">
                                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                                    <tr><th class="px-6 py-2">Descrição</th><th class="px-4 py-2 text-right">Qtd.</th><th class="px-4 py-2 text-right">Unit.</th><th class="px-6 py-2 text-right">Subtotal</th></tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    @foreach ($purchase->items as $item)
                                        <tr>
                                            <td class="px-6 py-2 text-gray-800">
                                                {{ $item->description }}
                                                @if ($item->link)<a href="{{ $item->link }}" target="_blank" rel="noopener noreferrer" class="link ms-1 text-xs">ver produto ↗</a>@endif
                                            </td>
                                            <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums">{{ $item->quantityLabel() }}</td>
                                            <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums">{{ $item->unit_price !== null ? $brl($item->unit_price) : '—' }}</td>
                                            <td class="whitespace-nowrap px-6 py-2 text-right tabular-nums">{{ $item->total() !== null ? $brl($item->total()) : '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </section>

                    {{-- Histórico --}}
                    <section class="card rounded-lg p-6">
                        <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-gray-500">Histórico</h3>
                        <ol class="space-y-4">
                            @foreach ($purchase->events as $event)
                                <li class="flex gap-3">
                                    <span @class(['mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full', 'bg-indigo-500' => $event->to_status, 'bg-gray-300' => ! $event->to_status])></span>
                                    <div class="min-w-0 text-sm">
                                        <div class="text-gray-500">
                                            <b class="text-gray-800">{{ $event->user?->name ?? 'Sistema' }}</b>
                                            @if ($event->to_status)
                                                @if ($event->from_status) mudou para @else @endif
                                                <span class="badge {{ PurchaseRequest::STATUSES[$event->to_status][2] ?? 'bg-gray-100 text-gray-700' }}">{{ PurchaseRequest::statusLabelFor($event->to_status) }}</span>
                                            @endif
                                            · {{ $event->created_at->format('d/m/Y H:i') }}
                                        </div>
                                        @if ($event->note)
                                            <div class="mt-1 whitespace-pre-line text-gray-800">{{ $event->note }}</div>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ol>

                        <form method="POST" action="{{ route('purchases.comment', $purchase) }}" enctype="multipart/form-data" class="mt-6 space-y-2 border-t border-gray-100 pt-4">
                            @csrf
                            <label for="comment" class="form-label">Adicionar observação ou arquivo</label>
                            <textarea id="comment" name="note" rows="2" maxlength="5000" class="form-control" placeholder="Não muda a situação; fica registrado aqui para todos que acompanham."></textarea>
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <input name="files[]" type="file" multiple class="text-sm" aria-label="Arquivos">
                                <button class="btn-secondary">Registrar</button>
                            </div>
                        </form>
                    </section>
                </div>

                <aside class="space-y-6">
                    <section class="card rounded-lg p-5">
                        <h3 class="mb-3 font-semibold text-gray-800">Detalhes</h3>
                        <dl class="space-y-2 text-sm">
                            @foreach (array_filter([
                                'Pedida por' => $purchase->requester?->name,
                                'Setor' => $purchase->sector?->name,
                                'Pedida em' => $purchase->created_at->format('d/m/Y H:i'),
                                'Precisa até' => $purchase->needed_by?->format('d/m/Y'),
                                'Quem aprova' => $purchase->approver?->name ?? 'Diretoria geral',
                                'Decidida por' => $purchase->decider ? $purchase->decider->name.' em '.$purchase->decided_at->format('d/m/Y') : null,
                                'Compras' => $purchase->purchaser?->name,
                                'Fornecedor' => $purchase->supplier,
                                'Pedido / NF' => $purchase->order_number,
                                'Previsão de entrega' => $purchase->expected_delivery?->format('d/m/Y'),
                                'Entregue em' => $purchase->delivered_at?->format('d/m/Y'),
                            ]) as $label => $value)
                                <div class="flex justify-between gap-4"><dt class="text-gray-500">{{ $label }}</dt><dd class="text-right text-gray-900">{{ $value }}</dd></div>
                            @endforeach
                        </dl>
                    </section>

                    @if ($budget && ! $canDecide)
                        @include('purchases._budget')
                    @endif

                    <section class="card rounded-lg p-5">
                        <h3 class="mb-3 font-semibold text-gray-800">Arquivos</h3>
                        @forelse ($purchase->attachments as $file)
                            <a href="{{ route('purchases.download', [$purchase, $file]) }}" class="flex items-start justify-between gap-2 rounded-md p-1.5 text-sm hover:bg-gray-50">
                                <span class="link min-w-0 break-words">📎 {{ $file->name }}</span>
                                <span class="shrink-0 text-xs text-gray-400">{{ $file->sizeLabel() }}</span>
                            </a>
                        @empty
                            <p class="text-sm text-gray-500">Nenhum arquivo.</p>
                        @endforelse
                    </section>

                    @if ($purchase->canCancel($me))
                        <details class="card rounded-lg p-5" @if ($errors->has('note') && ! $canDecide && ! $canHandle) open @endif>
                            <summary class="cursor-pointer text-sm font-medium text-red-700">Cancelar solicitação</summary>
                            <form method="POST" action="{{ route('purchases.cancel', $purchase) }}" class="mt-3 space-y-2" onsubmit="return confirm('Cancelar {{ $purchase->number }}?')">
                                @csrf
                                <textarea name="note" rows="2" required maxlength="5000" class="form-control" placeholder="Motivo (ex.: não precisa mais)"></textarea>
                                <button class="btn w-full border border-red-300 bg-white text-red-700 hover:bg-red-50">Cancelar solicitação</button>
                            </form>
                        </details>
                    @endif
                </aside>
            </div>
        </div>
    </div>
</x-app-layout>
