@php
    use App\Models\PurchaseRequest;

    $editing = $purchase->exists;
    $resubmit = $editing && $purchase->status === 'ajuste';

    // Itens: o que voltou da validação, os gravados ou uma linha em branco.
    $items = collect(old('items', $editing ? $purchase->items->map(fn ($i) => [
        'description' => $i->description,
        'quantity' => rtrim(rtrim((string) $i->quantity, '0'), '.'),
        'unit' => $i->unit,
        'unit_price' => $i->unit_price,
        'link' => $i->link,
    ])->all() : ($prefillItems ?? [])))->values();
    if ($items->isEmpty()) {
        $items->push(['description' => '', 'quantity' => '1', 'unit' => 'un', 'unit_price' => '', 'link' => '']);
    }

    // Quem vai aprovar, conforme o setor escolhido (o diretor do setor; sem ele, a diretoria geral).
    $approverBySector = $sectors->mapWithKeys(fn ($s) => [$s->id => $s->purchaseApprover?->active && $s->purchaseApprover->id !== Auth::id() ? $s->purchaseApprover->name : null]);
@endphp

<x-app-layout>
    <x-slot name="title">{{ $editing ? "Editar {$purchase->number}" : 'Solicitar compra' }}</x-slot>
    <x-slot name="header">
        <a href="{{ $editing ? route('purchases.show', $purchase) : route('purchases.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; {{ $editing ? $purchase->number : 'Solicitações de compra' }}</a>
        <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $resubmit ? 'Ajustar e reenviar' : ($editing ? 'Editar solicitação' : 'Solicitar compra') }}</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-4xl mx-auto space-y-4 px-4 sm:px-6 lg:px-8">
            @if ($resubmit && ($last = $purchase->events()->whereNotNull('note')->where('to_status', 'ajuste')->with('user:id,name')->first()))
                <div class="rounded-lg border border-orange-200 bg-orange-50 p-4 text-sm text-orange-900">
                    <b>{{ $last->user?->name ?? 'A diretoria' }}</b> pediu ajuste em {{ $last->created_at->format('d/m/Y H:i') }}:
                    <div class="mt-1 whitespace-pre-line">{{ $last->note }}</div>
                </div>
            @endif

            <form method="POST" action="{{ $editing ? route('purchases.update', $purchase) : route('purchases.store') }}" enctype="multipart/form-data"
                  class="card space-y-6 rounded-lg p-6"
                  x-data="{
                      items: @js($items),
                      sector: @js((string) old('sector_id', $purchase->sector_id ?? '')),
                      approvers: @js($approverBySector),
                      add() { this.items.push({ description: '', quantity: '1', unit: 'un', unit_price: '', link: '' }); this.$nextTick(() => this.$refs.itens.querySelector('tr:last-child input')?.focus()); },
                      remove(i) { this.items.splice(i, 1); if (! this.items.length) this.add(); },
                      lineTotal(i) { const v = parseFloat(i.quantity || 0) * parseFloat(i.unit_price || 0); return isNaN(v) ? 0 : v; },
                      get total() { return this.items.reduce((s, i) => s + this.lineTotal(i), 0); },
                      brl(v) { return v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }); },
                      get approver() { return this.approvers[this.sector] || null; },
                  }">
                @csrf
                @if ($editing) @method('PUT') @endif

                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="title" class="form-label">O que precisa comprar *</label>
                        <input id="title" name="title" required maxlength="255" value="{{ old('title', $purchase->title) }}" placeholder="Ex.: 2 monitores para a recepção" class="form-control">
                        <x-input-error :messages="$errors->get('title')" class="mt-1" />
                    </div>

                    <div class="sm:col-span-2">
                        <label for="justification" class="form-label">Por que precisa (justificativa) *</label>
                        <textarea id="justification" name="justification" rows="3" required maxlength="5000" class="form-control"
                                  placeholder="Para que vai ser usado, o que acontece se não comprar, se substitui algo que quebrou…">{{ old('justification', $purchase->justification) }}</textarea>
                        <x-input-error :messages="$errors->get('justification')" class="mt-1" />
                    </div>

                    <div>
                        <label for="sector_id" class="form-label">Para qual setor</label>
                        <select id="sector_id" name="sector_id" x-model="sector" class="form-control">
                            <option value="">Sem setor</option>
                            @foreach ($sectors as $sector)
                                <option value="{{ $sector->id }}">{{ $sector->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-gray-500">
                            Quem aprova: <b x-text="approver || 'a diretoria geral'"></b>
                        </p>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="urgency" class="form-label">Urgência *</label>
                            <select id="urgency" name="urgency" class="form-control">
                                @foreach (PurchaseRequest::URGENCIES as $key => [$label])
                                    <option value="{{ $key }}" @selected(old('urgency', $purchase->urgency) === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="needed_by" class="form-label">Precisa até</label>
                            <input id="needed_by" name="needed_by" type="date" value="{{ old('needed_by', $purchase->needed_by?->format('Y-m-d')) }}" class="form-control">
                            <x-input-error :messages="$errors->get('needed_by')" class="mt-1" />
                        </div>
                    </div>
                </div>

                {{-- Itens --}}
                <div>
                    <div class="mb-2 flex items-end justify-between gap-3">
                        <div>
                            <h3 class="font-semibold text-gray-800">Itens *</h3>
                            <p class="text-xs text-gray-500">O valor é uma estimativa (pode deixar em branco). Se tiver, cole o link do produto.</p>
                        </div>
                        <div class="text-right text-sm">
                            <span class="text-gray-500">Total estimado</span>
                            <div class="font-semibold tabular-nums text-gray-900" x-text="brl(total)"></div>
                        </div>
                    </div>
                    <x-input-error :messages="$errors->get('items')" class="mb-2" />
                    @foreach ($errors->getMessages() as $key => $messages)
                        @if (str_starts_with($key, 'items.'))
                            <p class="mb-1 text-sm text-red-600">Item {{ (int) explode('.', $key)[1] + 1 }}: {{ $messages[0] }}</p>
                        @endif
                    @endforeach

                    <div class="overflow-x-auto rounded-md border border-gray-200">
                        <table class="min-w-full text-sm">
                            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                                <tr>
                                    <th class="px-2 py-2">Descrição</th>
                                    <th class="w-20 px-2 py-2">Qtd.</th>
                                    <th class="w-20 px-2 py-2">Unid.</th>
                                    <th class="w-32 px-2 py-2">Valor unit. (R$)</th>
                                    <th class="w-28 px-2 py-2 text-right">Subtotal</th>
                                    <th class="w-8"></th>
                                </tr>
                            </thead>
                            <tbody x-ref="itens" class="divide-y divide-gray-100">
                                <template x-for="(item, i) in items" :key="i">
                                    <tr class="align-top">
                                        <td class="px-2 py-2">
                                            <input :name="`items[${i}][description]`" x-model="item.description" maxlength="255" placeholder="Ex.: Monitor 24'' Full HD" class="form-control py-1" aria-label="Descrição">
                                            <input :name="`items[${i}][link]`" x-model="item.link" type="url" maxlength="500" placeholder="Link (opcional)" class="form-control mt-1 py-1 text-xs" aria-label="Link">
                                        </td>
                                        <td class="px-2 py-2"><input :name="`items[${i}][quantity]`" x-model="item.quantity" type="number" min="0.01" step="0.01" class="form-control py-1" aria-label="Quantidade"></td>
                                        <td class="px-2 py-2"><input :name="`items[${i}][unit]`" x-model="item.unit" maxlength="20" placeholder="un" class="form-control py-1" aria-label="Unidade"></td>
                                        <td class="px-2 py-2"><input :name="`items[${i}][unit_price]`" x-model="item.unit_price" type="number" min="0" step="0.01" class="form-control py-1" aria-label="Valor unitário"></td>
                                        <td class="px-2 py-2 pt-3 text-right tabular-nums text-gray-700" x-text="item.unit_price ? brl(lineTotal(item)) : '—'"></td>
                                        <td class="px-1 py-2 pt-3"><button type="button" @click="remove(i)" class="text-gray-400 hover:text-red-600" title="Tirar item">✕</button></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                    <button type="button" @click="add()" class="btn-secondary mt-2 w-full border-dashed">+ Adicionar item</button>
                </div>

                <div>
                    <label for="files" class="form-label">Orçamentos ou fotos (opcional — até 5 arquivos de 10 MB)</label>
                    @if ($editing && $purchase->attachments->isNotEmpty())
                        <p class="mb-1 text-xs text-gray-500">Já anexados: {{ $purchase->attachments->pluck('name')->join(', ') }}. Os novos se somam a eles.</p>
                    @endif
                    <input id="files" name="files[]" type="file" multiple accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx,.csv,.txt,.zip" class="block w-full text-sm">
                    <x-input-error :messages="$errors->get('files')" class="mt-1" />
                    @foreach ($errors->get('files.*') as $messages)
                        <x-input-error :messages="$messages" class="mt-1" />
                    @endforeach
                </div>

                @if ($resubmit)
                    <div>
                        <label for="resubmit_note" class="form-label">O que você ajustou (vai para quem aprova)</label>
                        <textarea id="resubmit_note" name="resubmit_note" rows="2" maxlength="5000" class="form-control" placeholder="Ex.: troquei pelo modelo mais barato, segue o novo orçamento.">{{ old('resubmit_note') }}</textarea>
                    </div>
                @endif

                <div class="flex justify-end gap-2 border-t border-gray-100 pt-5">
                    <a href="{{ $editing ? route('purchases.show', $purchase) : route('purchases.index') }}" class="btn-secondary">Cancelar</a>
                    <button class="btn-primary">{{ $resubmit ? 'Salvar e reenviar para aprovação' : ($editing ? 'Salvar' : 'Enviar para aprovação') }}</button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
