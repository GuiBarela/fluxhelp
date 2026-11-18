{{-- Escolha de acompanhantes (CC) ao abrir um chamado. Envia watchers[] com os ids escolhidos. --}}
@props(['people', 'selected' => []])

<div x-data="{
        people: @js($people->map(fn ($p) => ['id' => $p->id, 'name' => $p->name])->values()),
        chosen: @js(array_map('intval', (array) $selected)),
        pick: '',
        add() { const id = parseInt(this.pick); if (id && ! this.chosen.includes(id)) this.chosen.push(id); this.pick = ''; },
        name(id) { return this.people.find(p => p.id === id)?.name ?? ''; },
     }">
    <label for="watcher-pick" class="form-label">Acompanhantes <span class="font-normal text-gray-500">(opcional)</span></label>
    <div class="flex gap-2">
        <select id="watcher-pick" x-model="pick" @change="add()" class="form-control">
            <option value="">Incluir alguém para receber as atualizações…</option>
            <template x-for="p in people.filter(p => ! chosen.includes(p.id))" :key="p.id">
                <option :value="p.id" x-text="p.name"></option>
            </template>
        </select>
    </div>
    <div class="mt-2 flex flex-wrap gap-1.5" x-show="chosen.length">
        <template x-for="id in chosen" :key="id">
            <span class="badge gap-1 bg-indigo-100 text-indigo-800">
                <span x-text="name(id)"></span>
                <input type="hidden" name="watchers[]" :value="id">
                <button type="button" @click="chosen = chosen.filter(c => c !== id)" class="ms-0.5 hover:text-red-700" aria-label="Remover">✕</button>
            </span>
        </template>
    </div>
    <p class="mt-1 text-xs text-gray-500">Ex.: seu gestor ou um colega que também precisa saber do andamento.</p>
    <x-input-error :messages="$errors->get('watchers')" class="mt-1" />
    <x-input-error :messages="collect($errors->get('watchers.*'))->flatten()->all()" class="mt-1" />
</div>
