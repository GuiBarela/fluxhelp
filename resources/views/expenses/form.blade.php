@php
    use App\Models\ExpenseClaim;
    $editing = $claim->exists;
    $items = collect(old('items', $editing ? $claim->items->map(fn ($i) => [
        'spent_on' => $i->spent_on->format('Y-m-d'), 'category' => $i->category, 'description' => $i->description, 'amount' => $i->amount,
    ])->all() : []))->values();
    if ($items->isEmpty()) {
        $items->push(['spent_on' => today()->format('Y-m-d'), 'category' => 'combustivel', 'description' => '', 'amount' => '']);
    }
@endphp

<x-app-layout>
    <x-slot name="title">{{ $editing ? "Editar {$claim->number}" : 'Pedir reembolso' }}</x-slot>
    <x-slot name="header">
        <a href="{{ $editing ? route('expenses.show', $claim) : route('expenses.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Reembolsos</a>
        <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $editing ? ($claim->status === 'devolvido' ? 'Ajustar e reenviar' : 'Editar reembolso') : 'Pedir reembolso' }}</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
            @if ($editing && $claim->status === 'devolvido' && $claim->decision_note)
                <div class="mb-4 rounded-lg border border-orange-200 bg-orange-50 p-4 text-sm text-orange-900"><b>{{ $claim->decider?->name ?? 'Quem aprova' }}</b> pediu ajuste: {{ $claim->decision_note }}</div>
            @endif

            <form method="POST" action="{{ $editing ? route('expenses.update', $claim) : route('expenses.store') }}" enctype="multipart/form-data" class="card space-y-6 rounded-lg p-6"
                  x-data="{ items: @js($items),
                            add() { this.items.push({ spent_on: new Date().toISOString().slice(0, 10), category: 'outros', description: '', amount: '' }); },
                            get total() { return this.items.reduce((s, i) => s + (parseFloat(i.amount) || 0), 0); } }">
                @csrf
                @if ($editing) @method('PUT') @endif

                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="title" class="form-label">Motivo *</label>
                        <input id="title" name="title" required maxlength="255" value="{{ old('title', $claim->title) }}" placeholder="Ex.: Visita ao cliente em Campinas" class="form-control">
                        <x-input-error :messages="$errors->get('title')" class="mt-1" />
                    </div>
                    <div>
                        <label for="sector_id" class="form-label">Setor</label>
                        <select id="sector_id" name="sector_id" class="form-control">
                            <option value="">Sem setor</option>
                            @foreach ($sectors as $s)
                                <option value="{{ $s->id }}" @selected((string) old('sector_id', $claim->sector_id) === (string) $s->id)>{{ $s->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-gray-500">Quem aprova: o gestor do setor.</p>
                    </div>
                    <div>
                        <label for="pix_key" class="form-label">Chave PIX para receber (opcional)</label>
                        <input id="pix_key" name="pix_key" maxlength="255" value="{{ old('pix_key', $claim->pix_key) }}" class="form-control">
                    </div>
                </div>

                <div>
                    <div class="mb-2 flex items-end justify-between">
                        <h3 class="font-semibold text-gray-800">Gastos *</h3>
                        <div class="text-sm">Total: <b class="tabular-nums" x-text="total.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })"></b></div>
                    </div>
                    @foreach ($errors->getMessages() as $key => $messages)
                        @if (str_starts_with($key, 'items'))<p class="mb-1 text-sm text-red-600">{{ $messages[0] }}</p>@endif
                    @endforeach
                    <div class="space-y-2">
                        <template x-for="(item, i) in items" :key="i">
                            <div class="grid gap-2 sm:grid-cols-[9rem_12rem_1fr_8rem_auto]">
                                <input type="date" :name="`items[${i}][spent_on]`" x-model="item.spent_on" class="form-control py-1.5" aria-label="Data">
                                <select :name="`items[${i}][category]`" x-model="item.category" class="form-control py-1.5" aria-label="Tipo">
                                    @foreach (ExpenseClaim::CATEGORIES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                                </select>
                                <input :name="`items[${i}][description]`" x-model="item.description" maxlength="255" placeholder="Descrição" class="form-control py-1.5" aria-label="Descrição">
                                <input type="number" step="0.01" min="0" :name="`items[${i}][amount]`" x-model="item.amount" placeholder="R$" class="form-control py-1.5 tabular-nums" aria-label="Valor">
                                <button type="button" @click="items.splice(i, 1); if (! items.length) add()" class="px-2 text-gray-400 hover:text-red-600" title="Tirar">✕</button>
                            </div>
                        </template>
                    </div>
                    <button type="button" @click="add()" class="btn-secondary mt-2 w-full border-dashed">+ Adicionar gasto</button>
                </div>

                <div>
                    <label for="files" class="form-label">Comprovantes {{ $editing ? '(novos se somam aos já enviados)' : '*' }} — foto ou PDF da nota/recibo</label>
                    @if ($editing && $claim->attachments->isNotEmpty())<p class="mb-1 text-xs text-gray-500">Já enviados: {{ $claim->attachments->pluck('name')->join(', ') }}</p>@endif
                    <input id="files" name="files[]" type="file" multiple accept=".pdf,.jpg,.jpeg,.png,.heic,.webp" class="block w-full text-sm" @unless ($editing) required @endunless>
                    <x-input-error :messages="$errors->get('files')" class="mt-1" />
                    @foreach ($errors->get('files.*') as $messages)<x-input-error :messages="$messages" class="mt-1" />@endforeach
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-100 pt-5">
                    <a href="{{ $editing ? route('expenses.show', $claim) : route('expenses.index') }}" class="btn-secondary">Cancelar</a>
                    <button class="btn-primary">{{ $editing && $claim->status === 'devolvido' ? 'Salvar e reenviar' : ($editing ? 'Salvar' : 'Enviar para aprovação') }}</button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
