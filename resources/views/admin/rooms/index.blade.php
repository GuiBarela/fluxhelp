@php
    use App\Models\Room;

    // Linhas da tela: salas existentes (+ o que foi digitado, se a validação voltou com erro)
    // e salas novas que ainda não foram salvas.
    $old = old('rooms', []);
    $rows = $rooms->map(fn ($r) => [
        'key' => (string) $r->id,
        'isNew' => false,
        'name' => $old[$r->id]['name'] ?? $r->name,
        'kind' => $old[$r->id]['kind'] ?? $r->kind,
        'capacity' => $old[$r->id]['capacity'] ?? $r->capacity,
        'location' => $old[$r->id]['location'] ?? $r->location,
        'resources' => $old[$r->id]['resources'] ?? $r->resources,
        'active' => isset($old[$r->id]) ? filter_var($old[$r->id]['active'] ?? false, FILTER_VALIDATE_BOOLEAN) : $r->active,
        'deleted' => filter_var($old[$r->id]['_delete'] ?? false, FILTER_VALIDATE_BOOLEAN),
        'future' => $r->future_bookings_count,
        'total' => $r->bookings_count,
    ])->values();

    foreach ($old as $key => $row) {
        if (str_starts_with((string) $key, 'new_')) {
            $rows->push(['key' => (string) $key, 'isNew' => true, 'name' => $row['name'] ?? '', 'kind' => $row['kind'] ?? 'reuniao',
                'capacity' => $row['capacity'] ?? '', 'location' => $row['location'] ?? '', 'resources' => $row['resources'] ?? '',
                'active' => filter_var($row['active'] ?? true, FILTER_VALIDATE_BOOLEAN), 'deleted' => false, 'future' => 0, 'total' => 0]);
        }
    }

    // Mensagens de erro por campo: "rooms.5.name" => "..."
    $fieldErrors = collect($errors->getMessages())
        ->filter(fn ($m, $k) => str_starts_with($k, 'rooms.'))
        ->map(fn ($m) => $m[0]);
@endphp

<x-app-layout>
    <x-slot name="title">Cadastro de salas</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Cadastro de salas</h2>
                <p class="mt-1 text-sm text-gray-500">Edite à vontade e clique em <b>Salvar alterações</b> para gravar tudo de uma vez.</p>
            </div>
            <a href="{{ route('rooms.index') }}" class="btn-secondary">Ver agenda das salas</a>
        </div>
    </x-slot>

    <div class="py-8"
         x-data="{
            rows: @js($rows),
            errors: @js($fieldErrors),
            kinds: @js(Room::KINDS),
            dirty: {{ $old ? 'true' : 'false' }},
            seq: 1,
            add() {
                this.rows.push({ key: 'new_' + Date.now() + '_' + (this.seq++), isNew: true, name: '', kind: 'reuniao', capacity: '', location: '', resources: '', active: true, deleted: false, future: 0, total: 0 });
                this.dirty = true;
                this.$nextTick(() => this.$refs.lista.querySelector('[data-row]:last-child input[data-name]')?.focus());
            },
            toggleDelete(row) {
                if (row.isNew) { this.rows = this.rows.filter(r => r !== row); }
                else { row.deleted = ! row.deleted; }
                this.dirty = true;
            },
            get toDelete() { return this.rows.filter(r => r.deleted); },
            err(row, field) { return this.errors['rooms.' + row.key + '.' + field]; },
            submit(e) {
                const del = this.toDelete;
                if (del.length) {
                    const nomes = del.map(r => '• ' + r.name).join('\n');
                    const hist = del.some(r => r.total > 0) ? '\n\nO histórico de reservas dessas salas também será apagado. Se quiser manter o histórico, apenas desative a sala.' : '';
                    if (! confirm('Excluir ' + del.length + ' sala(s)?\n\n' + nomes + hist)) { e.preventDefault(); return; }
                }
                this.dirty = false;
            },
         }"
         x-init="window.addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = ''; } })">

        <form method="POST" action="{{ route('admin.rooms.save') }}" @submit="submit($event)" @input="dirty = true" @change="dirty = true"
              class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4 pb-24">
            @csrf
            @method('PUT')

            @if ($fieldErrors->isNotEmpty())
                <div class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                    Nada foi salvo. Corrija os campos destacados em vermelho e clique em Salvar alterações de novo.
                </div>
            @endif

            <div x-ref="lista" class="space-y-3">
                <template x-for="row in rows" :key="row.key">
                    <div data-row
                         class="card relative rounded-lg p-4 transition"
                         :class="row.deleted ? 'opacity-60 ring-2 ring-red-300' : (row.isNew ? 'ring-2 ring-indigo-300' : '')">

                        {{-- Campos enviados no formulário --}}
                        <input type="hidden" :name="`rooms[${row.key}][_delete]`" :value="row.deleted ? 1 : 0">
                        <input type="hidden" :name="`rooms[${row.key}][active]`" :value="row.active ? 1 : 0">

                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2 text-xs">
                                <span x-show="row.isNew" class="badge bg-indigo-100 text-indigo-800">Nova — será criada ao salvar</span>
                                <span x-show="row.deleted" class="badge bg-red-100 text-red-800">Será excluída ao salvar</span>
                                <span x-show="! row.isNew && ! row.deleted" class="text-gray-500"
                                      x-text="row.future ? row.future + ' reserva(s) futura(s)' : 'Sem reservas futuras'"></span>
                            </div>

                            <div class="flex items-center gap-3">
                                <label class="inline-flex items-center gap-1.5 text-sm text-gray-700" x-show="! row.deleted">
                                    <input type="checkbox" x-model="row.active" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                    Ativa
                                </label>

                                <button type="button" @click="toggleDelete(row)"
                                        :disabled="! row.isNew && ! row.deleted && row.future > 0"
                                        :title="(! row.isNew && row.future > 0 && ! row.deleted) ? 'Não dá para excluir: há reservas futuras. Cancele-as ou desative a sala.' : (row.deleted ? 'Desfazer exclusão' : 'Excluir sala')"
                                        class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-sm font-medium disabled:cursor-not-allowed disabled:opacity-40"
                                        :class="row.deleted ? 'text-gray-700 hover:bg-gray-100' : 'text-red-600 hover:bg-red-50'">
                                    <template x-if="! row.deleted">
                                        <span class="inline-flex items-center gap-1">
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                            Excluir
                                        </span>
                                    </template>
                                    <template x-if="row.deleted"><span>↶ Desfazer</span></template>
                                </button>
                            </div>
                        </div>

                        <fieldset class="grid gap-3 sm:grid-cols-12" :disabled="row.deleted">
                            <div class="sm:col-span-4">
                                <label class="form-label" :for="`nome-${row.key}`">Nome *</label>
                                <input :id="`nome-${row.key}`" data-name :name="`rooms[${row.key}][name]`" x-model="row.name" required maxlength="100"
                                       placeholder="Sala Azul" class="form-control" :class="err(row, 'name') && 'border-red-500'">
                                <p class="mt-1 text-xs text-red-600" x-show="err(row, 'name')" x-text="err(row, 'name')"></p>
                            </div>
                            <div class="sm:col-span-3">
                                <label class="form-label" :for="`tipo-${row.key}`">Tipo</label>
                                <select :id="`tipo-${row.key}`" :name="`rooms[${row.key}][kind]`" x-model="row.kind" class="form-control">
                                    <template x-for="(label, value) in kinds" :key="value">
                                        <option :value="value" x-text="label" :selected="value === row.kind"></option>
                                    </template>
                                </select>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="form-label" :for="`cap-${row.key}`">Lugares</label>
                                <input :id="`cap-${row.key}`" type="number" min="1" max="1000" :name="`rooms[${row.key}][capacity]`" x-model="row.capacity"
                                       class="form-control" :class="err(row, 'capacity') && 'border-red-500'">
                                <p class="mt-1 text-xs text-red-600" x-show="err(row, 'capacity')" x-text="err(row, 'capacity')"></p>
                            </div>
                            <div class="sm:col-span-3">
                                <label class="form-label" :for="`local-${row.key}`">Localização</label>
                                <input :id="`local-${row.key}`" :name="`rooms[${row.key}][location]`" x-model="row.location" placeholder="2º andar" class="form-control">
                            </div>
                            <div class="sm:col-span-12">
                                <label class="form-label" :for="`rec-${row.key}`">Recursos</label>
                                <input :id="`rec-${row.key}`" :name="`rooms[${row.key}][resources]`" x-model="row.resources" placeholder="TV, videoconferência, quadro branco" class="form-control">
                            </div>
                        </fieldset>

                        <p class="mt-2 text-xs text-red-600" x-show="err(row, '_delete')" x-text="err(row, '_delete')"></p>
                    </div>
                </template>

                <p x-show="rows.length === 0" class="rounded-lg border border-dashed border-gray-300 p-8 text-center text-sm text-gray-500">
                    Nenhuma sala cadastrada. Clique em “Adicionar sala”.
                </p>
            </div>

            <button type="button" @click="add()" class="btn-secondary w-full border-dashed py-3">+ Adicionar sala</button>

            <p class="text-xs text-gray-500">
                Salas <b>inativas</b> somem da agenda, mas mantêm o histórico. A <b>exclusão</b> apaga a sala e o histórico de reservas dela,
                e só é permitida quando não há reservas futuras.
            </p>

            {{-- Barra fixa com o botão único de salvar --}}
            <div class="fixed inset-x-0 bottom-0 z-40 border-t border-gray-200 bg-white shadow-lg">
                <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6 lg:px-8">
                    <p class="text-sm" :class="dirty ? 'font-medium text-amber-700' : 'text-gray-500'">
                        <span x-show="dirty">● Alterações não salvas<span x-show="toDelete.length" x-text="` · ${toDelete.length} sala(s) para excluir`"></span></span>
                        <span x-show="! dirty">Tudo salvo.</span>
                    </p>
                    <div class="flex gap-2">
                        <a href="{{ route('admin.rooms.index') }}" x-show="dirty" class="btn-secondary"
                           @click="if (! confirm('Descartar as alterações não salvas?')) $event.preventDefault(); else dirty = false">Descartar</a>
                        <button type="submit" class="btn-primary" :disabled="! dirty">Salvar alterações</button>
                    </div>
                </div>
            </div>
        </form>
    </div>
</x-app-layout>
