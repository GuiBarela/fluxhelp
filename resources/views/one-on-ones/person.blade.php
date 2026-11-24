<x-app-layout>
    <x-slot name="title">Conversas com {{ $employee->name }}</x-slot>
    <x-slot name="header">
        <a href="{{ route('one-on-ones.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Conversas individuais</a>
        <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $employee->name }}</h2>
        <p class="mt-1 text-sm text-gray-500">{{ collect([$employee->job_title, $employee->sector?->name])->filter()->join(' · ') }}</p>
    </x-slot>

    <div class="py-8">
        <div class="max-w-4xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8">
            @if ($canRecord)
                <form method="POST" action="{{ route('one-on-ones.store', $employee) }}" class="card space-y-4 rounded-lg p-6"
                      x-data="{ items: [], add() { this.items.push({ title: '', owner: 'colaborador', due_date: '' }) } }">
                    @csrf
                    <h3 class="font-semibold text-gray-800">Registrar conversa</h3>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="held_on" class="form-label">Data *</label>
                            <input id="held_on" name="held_on" type="date" required value="{{ old('held_on', today()->format('Y-m-d')) }}" class="form-control">
                        </div>
                        <div>
                            <label for="next_on" class="form-label">Próxima conversa</label>
                            <input id="next_on" name="next_on" type="date" value="{{ old('next_on', today()->addMonth()->format('Y-m-d')) }}" class="form-control">
                            <x-input-error :messages="$errors->get('next_on')" class="mt-1" />
                        </div>
                    </div>
                    <div>
                        <label for="notes" class="form-label">Anotações</label>
                        <textarea id="notes" name="notes" rows="5" maxlength="20000" class="form-control" placeholder="Como a pessoa está, o que foi bem, o que pode melhorar, pedidos dela…">{{ old('notes') }}</textarea>
                    </div>
                    <div>
                        <span class="form-label">Combinados</span>
                        <template x-for="(item, i) in items" :key="i">
                            <div class="mb-2 grid gap-2 sm:grid-cols-[1fr_9rem_9rem_auto]">
                                <input :name="`items[${i}][title]`" x-model="item.title" maxlength="255" placeholder="O que ficou combinado" class="form-control py-1.5" aria-label="Combinado">
                                <select :name="`items[${i}][owner]`" x-model="item.owner" class="form-control py-1.5" aria-label="Quem faz">
                                    <option value="colaborador">{{ Str::before($employee->name, ' ') }} faz</option>
                                    <option value="gestor">Eu faço</option>
                                </select>
                                <input type="date" :name="`items[${i}][due_date]`" x-model="item.due_date" class="form-control py-1.5" aria-label="Prazo">
                                <button type="button" @click="items.splice(i, 1)" class="px-2 text-gray-400 hover:text-red-600">✕</button>
                            </div>
                        </template>
                        <button type="button" @click="add()" class="btn-secondary w-full border-dashed">+ Combinado</button>
                    </div>
                    <div class="flex justify-end"><button class="btn-primary">Salvar conversa</button></div>
                </form>
            @endif

            @forelse ($conversations as $c)
                <article class="card rounded-lg p-5">
                    <div class="mb-2 flex flex-wrap justify-between gap-2 text-sm">
                        <b class="text-gray-800">{{ ucfirst($c->held_on->translatedFormat('l, d/m/Y')) }}</b>
                        <span class="text-gray-500">com {{ $c->manager?->name }}{{ $c->next_on ? ' · próxima '.$c->next_on->format('d/m') : '' }}</span>
                    </div>
                    @if ($c->notes)<div class="whitespace-pre-line text-sm text-gray-800">{{ $c->notes }}</div>@endif
                    @if ($c->items->isNotEmpty())
                        <ul class="mt-3 space-y-1 border-t border-gray-100 pt-3 text-sm">
                            @foreach ($c->items as $item)
                                <li class="flex items-center gap-2">
                                    @if ($canRecord && $c->manager_id === Auth::id())
                                        <form method="POST" action="{{ route('one-on-ones.items.toggle', $item) }}">@csrf @method('PATCH')
                                            <button class="flex h-4 w-4 items-center justify-center rounded border {{ $item->done_at ? 'border-green-600 bg-green-600 text-white' : 'border-gray-300' }} text-[10px]" title="Marcar como feito">{{ $item->done_at ? '✓' : '' }}</button>
                                        </form>
                                    @else
                                        <span>{{ $item->done_at ? '✓' : '○' }}</span>
                                    @endif
                                    <span @class(['line-through text-gray-400' => $item->done_at, 'text-gray-800' => ! $item->done_at])>{{ $item->title }}</span>
                                    <span class="text-xs text-gray-500">· {{ $item->owner === 'gestor' ? 'gestor' : Str::before($employee->name, ' ') }}</span>
                                    @if ($item->due_date)<span @class(['text-xs', 'font-medium text-red-600' => $item->isOverdue(), 'text-gray-500' => ! $item->isOverdue()])>· até {{ $item->due_date->format('d/m') }}</span>@endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </article>
            @empty
                <div class="card rounded-lg p-10 text-center text-sm text-gray-500">Nenhuma conversa registrada ainda.</div>
            @endforelse
        </div>
    </div>
</x-app-layout>
