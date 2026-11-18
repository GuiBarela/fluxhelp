@php
    use App\Enums\TicketPriority;
    use App\Models\ServiceItem;
    $editing = $item->exists;

    // Campos para o montador (texto das opções: uma por linha)
    $fields = collect(old('fields', $item->fields ?? []))->map(fn ($f) => [
        'label' => $f['label'] ?? '',
        'type' => $f['type'] ?? 'text',
        'required' => filter_var($f['required'] ?? false, FILTER_VALIDATE_BOOLEAN),
        'options' => is_array($f['options'] ?? null) ? implode("\n", $f['options']) : (string) ($f['options'] ?? ''),
    ])->all();
@endphp

<x-app-layout>
    <x-slot name="title">{{ $editing ? 'Editar serviço' : 'Novo serviço' }}</x-slot>
    <x-slot name="header">
        <div>
            <a href="{{ route('admin.service-items.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Catálogo de serviços</a>
            <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $editing ? "Editar: {$item->name}" : 'Novo serviço' }}</h2>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ $editing ? route('admin.service-items.update', $item) : route('admin.service-items.store') }}" class="space-y-6"
                  x-data="{
                      fields: @js(array_values($fields)),
                      types: @js(ServiceItem::FIELD_TYPES),
                      approval: @js((bool) old('requires_approval', $item->requires_approval)),
                      mode: @js(old('approver_mode', $item->approver_mode ?? 'gestor')),
                      add() { this.fields.push({ label: '', type: 'text', required: false, options: '' }); this.$nextTick(() => this.$refs.campos.querySelector('[data-field]:last-child input')?.focus()); },
                      move(i, d) { const j = i + d; if (j < 0 || j >= this.fields.length) return; [this.fields[i], this.fields[j]] = [this.fields[j], this.fields[i]]; },
                  }">
                @csrf
                @if ($editing) @method('PUT') @endif

                <section class="card space-y-4 rounded-lg p-6">
                    <div class="grid gap-4 sm:grid-cols-6">
                        <div class="sm:col-span-1">
                            <label for="icon" class="form-label">Ícone</label>
                            <input id="icon" name="icon" value="{{ old('icon', $item->icon) }}" maxlength="16" placeholder="💻" class="form-control text-center text-lg">
                        </div>
                        <div class="sm:col-span-5">
                            <label for="name" class="form-label">Nome do serviço *</label>
                            <input id="name" name="name" value="{{ old('name', $item->name) }}" required maxlength="100" placeholder="Novo colaborador" class="form-control">
                            <x-input-error :messages="$errors->get('name')" class="mt-1" />
                        </div>
                        <div class="sm:col-span-6">
                            <label for="description" class="form-label">Descrição curta</label>
                            <input id="description" name="description" value="{{ old('description', $item->description) }}" maxlength="255" placeholder="Criação de usuário, e-mail e entrega de equipamento" class="form-control">
                        </div>
                        <div class="sm:col-span-2">
                            <label for="category_id" class="form-label">Categoria do chamado</label>
                            <select id="category_id" name="category_id" class="form-control">
                                <option value="">—</option>
                                @foreach ($categories as $category)
                                    <option value="{{ $category->id }}" @selected((string) old('category_id', $item->category_id) === (string) $category->id)>{{ $category->name }}</option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-xs text-gray-500">Usa a regra de atribuição da categoria.</p>
                        </div>
                        <div class="sm:col-span-2">
                            <label for="priority" class="form-label">Prioridade</label>
                            <select id="priority" name="priority" class="form-control">
                                @foreach (TicketPriority::cases() as $p)
                                    <option value="{{ $p->value }}" @selected(old('priority', $item->priority?->value ?? 'media') === $p->value)>{{ $p->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-1">
                            <label for="sort_order" class="form-label">Ordem</label>
                            <input id="sort_order" name="sort_order" type="number" min="0" max="999" value="{{ old('sort_order', $item->sort_order ?? 0) }}" class="form-control">
                        </div>
                        <div class="flex items-end pb-2 sm:col-span-1">
                            <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                                <input type="hidden" name="active" value="0">
                                <input type="checkbox" name="active" value="1" @checked(old('active', $item->active ?? true)) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                Ativo
                            </label>
                        </div>
                    </div>
                </section>

                {{-- Aprovação --}}
                <section class="card space-y-3 rounded-lg p-6">
                    <label class="inline-flex items-center gap-2 text-sm text-gray-800">
                        <input type="hidden" name="requires_approval" value="0">
                        <input type="checkbox" name="requires_approval" value="1" x-model="approval" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        <b>Precisa de aprovação antes de ir para a TI</b>
                    </label>
                    <div class="grid gap-4 sm:grid-cols-2" x-show="approval">
                        <div>
                            <label for="approver_mode" class="form-label">Quem aprova</label>
                            <select id="approver_mode" name="approver_mode" x-model="mode" class="form-control">
                                @foreach (ServiceItem::APPROVER_MODES as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div x-show="mode === 'usuario'">
                            <label for="approver_id" class="form-label">Pessoa</label>
                            <select id="approver_id" name="approver_id" class="form-control">
                                <option value="">Escolha…</option>
                                @foreach ($people as $person)
                                    <option value="{{ $person->id }}" @selected((string) old('approver_id', $item->approver_id) === (string) $person->id)>{{ $person->name }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('approver_id')" class="mt-1" />
                        </div>
                        <p class="text-xs text-gray-500 sm:col-span-2">Se o setor não tiver gestor (ou a pessoa sair), qualquer administrador pode aprovar.</p>
                    </div>
                </section>

                {{-- Montador de campos --}}
                <section class="card space-y-3 rounded-lg p-6">
                    <div class="flex items-center justify-between">
                        <h3 class="font-semibold text-gray-800">Campos do formulário</h3>
                        <span class="text-xs text-gray-500">Um campo “Observações” e os anexos sempre aparecem no fim.</span>
                    </div>

                    <div x-ref="campos" class="space-y-3">
                        <template x-for="(field, i) in fields" :key="i">
                            <div data-field class="rounded-md border border-gray-200 p-3">
                                <div class="grid items-start gap-3 sm:grid-cols-12">
                                    <div class="sm:col-span-5">
                                        <input :name="`fields[${i}][label]`" x-model="field.label" required maxlength="100" placeholder="Nome do campo (ex.: Nome do colaborador)" class="form-control" aria-label="Nome do campo">
                                    </div>
                                    <div class="sm:col-span-3">
                                        <select :name="`fields[${i}][type]`" x-model="field.type" class="form-control" aria-label="Tipo">
                                            <template x-for="(label, value) in types" :key="value">
                                                <option :value="value" x-text="label" :selected="value === field.type"></option>
                                            </template>
                                        </select>
                                    </div>
                                    <label class="inline-flex items-center gap-2 pt-2 text-sm text-gray-700 sm:col-span-2">
                                        <input type="hidden" :name="`fields[${i}][required]`" value="0">
                                        <input type="checkbox" :name="`fields[${i}][required]`" value="1" x-model="field.required" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                        Obrigatório
                                    </label>
                                    <div class="flex justify-end gap-1 pt-1 text-gray-500 sm:col-span-2">
                                        <button type="button" @click="move(i, -1)" class="rounded px-2 hover:bg-gray-100" title="Subir">↑</button>
                                        <button type="button" @click="move(i, 1)" class="rounded px-2 hover:bg-gray-100" title="Descer">↓</button>
                                        <button type="button" @click="fields.splice(i, 1)" class="rounded px-2 text-red-600 hover:bg-red-50" title="Remover">✕</button>
                                    </div>
                                </div>
                                <div x-show="field.type === 'select'" class="mt-2">
                                    <textarea :name="`fields[${i}][options]`" x-model="field.options" rows="3" class="form-control text-sm" placeholder="Uma opção por linha&#10;Notebook&#10;Desktop"></textarea>
                                </div>
                            </div>
                        </template>
                    </div>
                    @foreach ($errors->getMessages() as $key => $messages)
                        @if (str_starts_with($key, 'fields.'))<p class="text-sm text-red-600">{{ $messages[0] }}</p>@endif
                    @endforeach

                    <button type="button" @click="add()" class="btn-secondary w-full border-dashed">+ Adicionar campo</button>
                </section>

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        @if ($editing)
                            <button type="submit" form="delete-service" class="text-sm font-medium text-red-600 hover:text-red-800">Excluir serviço</button>
                        @endif
                    </div>
                    <div class="flex gap-2">
                        <a href="{{ route('admin.service-items.index') }}" class="btn-secondary">Cancelar</a>
                        <button type="submit" class="btn-primary">Salvar</button>
                    </div>
                </div>
            </form>

            @if ($editing)
                <form id="delete-service" method="POST" action="{{ route('admin.service-items.destroy', $item) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from('Excluir o serviço '.$item->name.'?') }})">
                    @csrf @method('DELETE')
                </form>
            @endif
        </div>
    </div>
</x-app-layout>
