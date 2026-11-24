@php use App\Models\Category; @endphp

<x-app-layout>
    <x-slot name="title">Categorias</x-slot>
    <x-slot name="header">
        <div>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Categorias de chamado</h2>
            <p class="mt-1 text-sm text-gray-500">Nome, situação e para quem os chamados de cada categoria vão automaticamente.</p>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            <form method="POST" action="{{ route('admin.categories.store') }}" class="card flex flex-wrap items-end gap-3 rounded-lg p-5">
                @csrf
                <div class="grow">
                    <label for="name" class="form-label">Nova categoria</label>
                    <input id="name" name="name" type="text" value="{{ old('name') }}" required maxlength="100" placeholder="Ex.: Telefonia" class="form-control">
                    <x-input-error :messages="$errors->get('name')" class="mt-1" />
                </div>
                <button class="btn-primary">Adicionar</button>
            </form>

            <form method="POST" action="{{ route('admin.categories.save') }}" class="space-y-4" x-data="{ dirty: false }" @input="dirty = true" @change="dirty = true">
                @csrf
                @method('PUT')

                <div class="card divide-y divide-gray-100 rounded-lg">
                    @forelse ($categories as $category)
                        @php($row = old("categories.{$category->id}", [
                            'name' => $category->name,
                            'active' => $category->active,
                            'assignment_mode' => $category->assignment_mode,
                            'default_assignee_id' => $category->default_assignee_id,
                            'sla_hours' => $category->sla_hours,
                        ]))
                        <div class="grid items-start gap-3 px-5 py-4 md:grid-cols-12" x-data="{ mode: @js($row['assignment_mode'] ?? 'manual') }">
                            <div class="md:col-span-4">
                                <label class="form-label" for="cat-{{ $category->id }}">Nome</label>
                                <input id="cat-{{ $category->id }}" name="categories[{{ $category->id }}][name]" value="{{ $row['name'] }}" required maxlength="100" class="form-control">
                                <x-input-error :messages="$errors->get('categories.'.$category->id.'.name')" class="mt-1" />
                                <p class="mt-1 text-xs text-gray-500">{{ $category->tickets_count }} chamado(s)</p>
                            </div>
                            <div class="md:col-span-4">
                                <label class="form-label" for="mode-{{ $category->id }}">Atribuição automática</label>
                                <select id="mode-{{ $category->id }}" name="categories[{{ $category->id }}][assignment_mode]" x-model="mode" class="form-control">
                                    @foreach (Category::ASSIGNMENT_MODES as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="md:col-span-3">
                                <div x-show="mode === 'fixo'">
                                    <label class="form-label" for="who-{{ $category->id }}">Técnico</label>
                                    <select id="who-{{ $category->id }}" name="categories[{{ $category->id }}][default_assignee_id]" class="form-control">
                                        <option value="">Escolha…</option>
                                        @foreach ($staff as $person)
                                            <option value="{{ $person->id }}" @selected((string) ($row['default_assignee_id'] ?? '') === (string) $person->id)>{{ $person->name }}</option>
                                        @endforeach
                                    </select>
                                    <x-input-error :messages="$errors->get('categories.'.$category->id.'.default_assignee_id')" class="mt-1" />
                                </div>
                                <p x-show="mode === 'equilibrado'" class="pt-7 text-xs text-gray-500">Vai para quem da equipe tiver menos chamados em atendimento.</p>
                            </div>
                            <div class="md:col-span-1 md:pt-7">
                                <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                                    <input type="hidden" name="categories[{{ $category->id }}][active]" value="0">
                                    <input type="checkbox" name="categories[{{ $category->id }}][active]" value="1" @checked($row['active'] ?? false)
                                           class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                    Ativa
                                </label>
                            </div>
                            <div class="flex flex-wrap items-center gap-2 text-sm text-gray-600 md:col-span-12">
                                <label for="sla-{{ $category->id }}">Prazo próprio para resolver:</label>
                                <input id="sla-{{ $category->id }}" name="categories[{{ $category->id }}][sla_hours]" type="number" min="1" max="720"
                                       value="{{ $row['sla_hours'] ?? '' }}" placeholder="—" class="form-control w-20 py-1">
                                <span>horas úteis <span class="text-xs text-gray-400">(vazio = pelo prazo da prioridade)</span></span>
                                <x-input-error :messages="$errors->get('categories.'.$category->id.'.sla_hours')" />
                            </div>
                        </div>
                    @empty
                        <p class="px-5 py-8 text-center text-sm text-gray-500">Nenhuma categoria cadastrada.</p>
                    @endforelse
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="text-xs text-gray-500">
                        Categorias inativas não aparecem para quem abre chamados, mas continuam nos chamados antigos.
                    </p>
                    <div class="flex items-center gap-3">
                        <span x-show="dirty" class="text-sm font-medium text-amber-700">● Alterações não salvas</span>
                        <button type="submit" class="btn-primary">Salvar alterações</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
