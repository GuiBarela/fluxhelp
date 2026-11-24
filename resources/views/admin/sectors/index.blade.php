@php
    use App\Enums\Permission;

    // Linhas da tela: setores existentes (+ o que foi digitado, se a validação voltou com erro)
    // e setores novos que ainda não foram salvos.
    $old = old('sectors', []);
    $rows = $sectors->map(fn ($s) => [
        'key' => (string) $s->id,
        'isNew' => false,
        'name' => $old[$s->id]['name'] ?? $s->name,
        'description' => $old[$s->id]['description'] ?? $s->description,
        'manager_id' => (string) ($old[$s->id]['manager_id'] ?? $s->manager_id ?? ''),
        'purchase_approver_id' => (string) ($old[$s->id]['purchase_approver_id'] ?? $s->purchase_approver_id ?? ''),
        'permissions' => isset($old[$s->id]) ? array_values($old[$s->id]['permissions'] ?? []) : $s->permissions->pluck('permission')->values()->all(),
        'deleted' => filter_var($old[$s->id]['_delete'] ?? false, FILTER_VALIDATE_BOOLEAN),
        'users' => $s->users_count,
        'employees' => $s->employees_count,
    ])->values();

    foreach ($old as $key => $row) {
        if (str_starts_with((string) $key, 'new_')) {
            $rows->push(['key' => (string) $key, 'isNew' => true, 'name' => $row['name'] ?? '', 'description' => $row['description'] ?? '', 'manager_id' => (string) ($row['manager_id'] ?? ''),
                'purchase_approver_id' => (string) ($row['purchase_approver_id'] ?? ''),
                'permissions' => array_values($row['permissions'] ?? []), 'deleted' => false, 'users' => 0, 'employees' => 0]);
        }
    }

    $isSuper = Auth::user()->isSuperAdmin();
    $catalog = collect(Permission::grouped())->map(fn ($items) => array_map(fn (Permission $p) => [
        'value' => $p->value, 'label' => $p->label(), 'description' => $p->description(),
        'locked' => $p->isSuperAdminOnly() && ! $isSuper, // só o superadministrador libera ou tira
    ], $items));

    $defaults = array_map(fn (Permission $p) => $p->value, Permission::defaults());

    $fieldErrors = collect($errors->getMessages())
        ->filter(fn ($m, $k) => str_starts_with($k, 'sectors.'))
        ->map(fn ($m) => $m[0]);
@endphp

<x-app-layout>
    <x-slot name="title">Setores e permissões</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Setores e permissões</h2>
                <p class="mt-1 text-sm text-gray-500">Crie setores e escolha o que cada um pode acessar. Cada pessoa pertence a um setor (em Usuários).</p>
            </div>
            <a href="{{ route('admin.users.index') }}" class="btn-secondary">Ver usuários</a>
        </div>
    </x-slot>

    <div class="py-8"
         x-data="{
            rows: @js($rows),
            catalog: @js($catalog),
            defaults: @js($defaults),
            errors: @js($fieldErrors),
            dirty: {{ $old ? 'true' : 'false' }},
            seq: 1,
            add() {
                this.rows.push({ key: 'new_' + Date.now() + '_' + (this.seq++), isNew: true, name: '', description: '', manager_id: '', purchase_approver_id: '', permissions: [...this.defaults], deleted: false, users: 0, employees: 0 });
                this.dirty = true;
                this.$nextTick(() => this.$refs.lista.querySelector('[data-row]:last-child input[data-name]')?.focus());
            },
            toggleDelete(row) {
                if (row.isNew) { this.rows = this.rows.filter(r => r !== row); }
                else { row.deleted = ! row.deleted; }
                this.dirty = true;
            },
            allIn(row, items) { return items.every(i => row.permissions.includes(i.value)); },
            toggleGroup(row, items) {
                const values = items.map(i => i.value);
                row.permissions = this.allIn(row, items)
                    ? row.permissions.filter(p => ! values.includes(p))
                    : [...new Set([...row.permissions, ...values])];
                this.dirty = true;
            },
            get toDelete() { return this.rows.filter(r => r.deleted); },
            err(row, field) { return this.errors['sectors.' + row.key + '.' + field]; },
            submit(e) {
                const del = this.toDelete;
                if (del.length && ! confirm('Excluir ' + del.length + ' setor(es)?\n\n' + del.map(r => '• ' + r.name).join('\n'))) {
                    e.preventDefault();
                    return;
                }
                this.dirty = false;
            },
         }"
         x-init="window.addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = ''; } })">

        <form method="POST" action="{{ route('admin.sectors.save') }}" @submit="submit($event)" @input="dirty = true" @change="dirty = true"
              class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4 pb-24">
            @csrf
            @method('PUT')

            @error('tecnicos')
                <div class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>
            @enderror

            @if ($fieldErrors->isNotEmpty())
                <div class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                    Nada foi salvo. Corrija os campos destacados em vermelho e clique em Salvar alterações de novo.
                </div>
            @endif

            <div class="rounded-md border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-800">
<b>Superadministradores</b> acessam tudo. <b>Administradores</b> acessam tudo menos Celulares, Auditoria e as configurações de atendimento da TI, independentemente do setor. Quem está <b>sem setor</b> pode:
                {{ collect(Permission::defaults())->map->label()->join(', ', ' e ') }}.
            </div>

            <div x-ref="lista" class="space-y-4">
                <template x-for="row in rows" :key="row.key">
                    <div data-row class="card rounded-lg p-5 transition"
                         :class="row.deleted ? 'opacity-60 ring-2 ring-red-300' : (row.isNew ? 'ring-2 ring-indigo-300' : '')">

                        <input type="hidden" :name="`sectors[${row.key}][_delete]`" :value="row.deleted ? 1 : 0">

                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <fieldset class="grid min-w-0 flex-1 gap-3 sm:grid-cols-2 xl:grid-cols-8" :disabled="row.deleted">
                                <div class="xl:col-span-2">
                                    <label class="form-label" :for="`nome-${row.key}`">Setor *</label>
                                    <input :id="`nome-${row.key}`" data-name :name="`sectors[${row.key}][name]`" x-model="row.name" required maxlength="100"
                                           placeholder="Ex.: Financeiro" class="form-control" :class="err(row, 'name') && 'border-red-500'">
                                    <p class="mt-1 text-xs text-red-600" x-show="err(row, 'name')" x-text="err(row, 'name')"></p>
                                </div>
                                <div class="xl:col-span-2">
                                    <label class="form-label" :for="`desc-${row.key}`">Descrição</label>
                                    <input :id="`desc-${row.key}`" :name="`sectors[${row.key}][description]`" x-model="row.description" maxlength="255"
                                           placeholder="Opcional" class="form-control">
                                </div>
                                <div class="xl:col-span-2">
                                    <label class="form-label" :for="`gestor-${row.key}`" title="Aprova as solicitações do catálogo feitas por pessoas deste setor">Gestor (aprovações)</label>
                                    <select :id="`gestor-${row.key}`" :name="`sectors[${row.key}][manager_id]`" x-model="row.manager_id" class="form-control" :class="err(row, 'manager_id') && 'border-red-500'">
                                        <option value="">— Sem gestor —</option>
                                        @foreach ($people as $person)
                                            <option value="{{ $person->id }}">{{ $person->name }}</option>
                                        @endforeach
                                    </select>
                                    <p class="mt-1 text-xs text-red-600" x-show="err(row, 'manager_id')" x-text="err(row, 'manager_id')"></p>
                                </div>
                                <div class="xl:col-span-2">
                                    <label class="form-label" :for="`diretor-${row.key}`" title="Aprova as solicitações de compra feitas para este setor. Sem diretor, quem tem “Aprovar qualquer compra” decide.">Diretor (compras)</label>
                                    <select :id="`diretor-${row.key}`" :name="`sectors[${row.key}][purchase_approver_id]`" x-model="row.purchase_approver_id" class="form-control" :class="err(row, 'purchase_approver_id') && 'border-red-500'">
                                        <option value="">— Diretoria geral —</option>
                                        @foreach ($people as $person)
                                            <option value="{{ $person->id }}">{{ $person->name }}</option>
                                        @endforeach
                                    </select>
                                    <p class="mt-1 text-xs text-red-600" x-show="err(row, 'purchase_approver_id')" x-text="err(row, 'purchase_approver_id')"></p>
                                </div>
                            </fieldset>

                            <div class="flex items-center gap-3 pt-6 text-xs">
                                <span x-show="row.isNew" class="badge bg-indigo-100 text-indigo-800">Novo — será criado ao salvar</span>
                                <span x-show="row.deleted" class="badge bg-red-100 text-red-800">Será excluído ao salvar</span>
                                <a x-show="! row.isNew && ! row.deleted" :href="`{{ route('admin.users.index') }}?setor=${row.key}`" class="text-gray-500 hover:text-indigo-600"
                                   x-text="`${row.users} usuário(s) · ${row.employees} funcionário(s)`"></a>

                                <button type="button" @click="toggleDelete(row)"
                                        :disabled="! row.isNew && ! row.deleted && (row.users + row.employees) > 0"
                                        :title="(! row.isNew && ! row.deleted && (row.users + row.employees) > 0) ? 'Mude as pessoas deste setor antes de excluir.' : (row.deleted ? 'Desfazer exclusão' : 'Excluir setor')"
                                        class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-sm font-medium disabled:cursor-not-allowed disabled:opacity-40"
                                        :class="row.deleted ? 'text-gray-700 hover:bg-gray-100' : 'text-red-600 hover:bg-red-50'"
                                        x-text="row.deleted ? '↶ Desfazer' : 'Excluir'"></button>
                            </div>
                        </div>

                        {{-- Rotinas liberadas para o setor --}}
                        <fieldset class="mt-4 grid gap-4 border-t border-gray-100 pt-4 md:grid-cols-3" :disabled="row.deleted">
                            <legend class="sr-only">O que este setor pode acessar</legend>
                            <template x-for="(items, group) in catalog" :key="group">
                                <div>
                                    <div class="mb-2 flex items-center justify-between">
                                        <h4 class="text-xs font-semibold uppercase tracking-wide text-gray-500" x-text="group"></h4>
                                        <button type="button" @click="toggleGroup(row, items)" class="text-xs text-indigo-600 hover:underline"
                                                x-text="allIn(row, items) ? 'desmarcar todos' : 'marcar todos'"></button>
                                    </div>
                                    <div class="space-y-2">
                                        <template x-for="item in items" :key="item.value">
                                            <label class="flex cursor-pointer items-start gap-2 rounded-md p-1.5 hover:bg-gray-50" :class="item.locked && 'cursor-not-allowed opacity-60'">
                                                <input type="checkbox" :name="`sectors[${row.key}][permissions][]`" :value="item.value" x-model="row.permissions" :disabled="item.locked"
                                                       class="mt-0.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                                <span>
                                                    <span class="block text-sm font-medium text-gray-800"><span x-text="item.label"></span> <span x-show="item.locked" class="text-xs font-normal text-gray-400">🔒 só superadministrador</span></span>
                                                    <span class="block text-xs text-gray-500" x-text="item.description"></span>
                                                </span>
                                            </label>
                                        </template>
                                    </div>
                                </div>
                            </template>
                        </fieldset>

                        <p class="mt-2 text-xs text-red-600" x-show="err(row, '_delete')" x-text="err(row, '_delete')"></p>
                    </div>
                </template>

                <p x-show="rows.length === 0" class="rounded-lg border border-dashed border-gray-300 p-8 text-center text-sm text-gray-500">
                    Nenhum setor cadastrado. Clique em “Adicionar setor”.
                </p>
            </div>

            <button type="button" @click="add()" class="btn-secondary w-full border-dashed py-3">+ Adicionar setor</button>

            {{-- Barra fixa com o botão único de salvar --}}
            <div class="fixed inset-x-0 bottom-0 z-40 border-t border-gray-200 bg-white shadow-lg">
                <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6 lg:px-8">
                    <p class="text-sm" :class="dirty ? 'font-medium text-amber-700' : 'text-gray-500'">
                        <span x-show="dirty">● Alterações não salvas<span x-show="toDelete.length" x-text="` · ${toDelete.length} setor(es) para excluir`"></span></span>
                        <span x-show="! dirty">Tudo salvo. As mudanças valem na hora para todos do setor.</span>
                    </p>
                    <div class="flex gap-2">
                        <a href="{{ route('admin.sectors.index') }}" x-show="dirty" class="btn-secondary"
                           @click="if (! confirm('Descartar as alterações não salvas?')) $event.preventDefault(); else dirty = false">Descartar</a>
                        <button type="submit" class="btn-primary" :disabled="! dirty">Salvar alterações</button>
                    </div>
                </div>
            </div>
        </form>
    </div>
</x-app-layout>
