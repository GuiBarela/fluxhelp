@php
    $catalog = $sectors->map(fn ($s) => [
        'id' => $s->id, 'name' => $s->name,
        'types' => $s->requestTypes->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'description' => $t->description, 'sla' => $t->slaLabel()])->values(),
    ])->values();
    $oldType = (int) old('request_type_id');
    $oldSector = $oldType ? $sectors->first(fn ($s) => $s->requestTypes->contains('id', $oldType))?->id : $selected;
@endphp

<x-app-layout>
    <x-slot name="title">Novo pedido</x-slot>
    <x-slot name="header">
        <a href="{{ route('sector-requests.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Pedidos aos setores</a>
        <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">Novo pedido</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
            @if ($sectors->isEmpty())
                <div class="card rounded-lg p-10 text-center text-sm text-gray-600">
                    Nenhum setor está recebendo pedidos ainda. O gestor de cada setor (ou um administrador) cadastra os tipos de pedido em “Tipos de pedido”.
                    Para problemas de TI, use <a href="{{ route('tickets.create') }}" class="link">Abrir chamado</a>.
                </div>
            @else
                <form method="POST" action="{{ route('sector-requests.store') }}" enctype="multipart/form-data" class="card space-y-5 rounded-lg p-6"
                      x-data="{ catalog: @js($catalog), sector: @js($oldSector), type: @js($oldType ?: null),
                                get types() { return this.catalog.find(s => s.id == this.sector)?.types ?? []; },
                                get chosen() { return this.types.find(t => t.id == this.type); } }">
                    @csrf

                    <div>
                        <span class="form-label">Para qual setor *</span>
                        <div class="grid gap-2 sm:grid-cols-3">
                            <template x-for="s in catalog" :key="s.id">
                                <button type="button" @click="sector = s.id; type = (s.types.length === 1 ? s.types[0].id : null)"
                                        class="rounded-md border px-3 py-2 text-left text-sm transition"
                                        :class="sector == s.id ? 'border-indigo-600 bg-indigo-50 font-semibold text-indigo-800' : 'border-gray-200 hover:bg-gray-50'"
                                        x-text="s.name"></button>
                            </template>
                        </div>
                    </div>

                    <div x-show="sector" x-cloak>
                        <label for="request_type_id" class="form-label">O que você precisa *</label>
                        <select id="request_type_id" name="request_type_id" x-model="type" required class="form-control">
                            <option value="">Escolha…</option>
                            <template x-for="t in types" :key="t.id">
                                <option :value="t.id" x-text="t.name" :selected="t.id == type"></option>
                            </template>
                        </select>
                        <p class="mt-1 text-xs text-gray-500" x-show="chosen">
                            <span x-text="chosen?.description"></span>
                            <span x-show="chosen?.sla"> · prazo: <b x-text="chosen?.sla"></b></span>
                        </p>
                        <x-input-error :messages="$errors->get('request_type_id')" class="mt-1" />
                    </div>

                    <div>
                        <label for="title" class="form-label">Assunto *</label>
                        <input id="title" name="title" required maxlength="255" value="{{ old('title') }}" class="form-control" placeholder="Resumo em poucas palavras">
                        <x-input-error :messages="$errors->get('title')" class="mt-1" />
                    </div>
                    <div>
                        <label for="description" class="form-label">Detalhes *</label>
                        <textarea id="description" name="description" rows="5" required maxlength="10000" class="form-control">{{ old('description') }}</textarea>
                        <x-input-error :messages="$errors->get('description')" class="mt-1" />
                    </div>
                    <div>
                        <label for="files" class="form-label">Anexos (opcional — até 5 arquivos de 10 MB)</label>
                        <input id="files" name="files[]" type="file" multiple class="block w-full text-sm">
                        @foreach ($errors->get('files.*') as $messages)<x-input-error :messages="$messages" class="mt-1" />@endforeach
                    </div>

                    <div class="flex justify-end gap-2 border-t border-gray-100 pt-5">
                        <a href="{{ route('sector-requests.index') }}" class="btn-secondary">Cancelar</a>
                        <button class="btn-primary">Enviar pedido</button>
                    </div>
                </form>
            @endif
        </div>
    </div>
</x-app-layout>
