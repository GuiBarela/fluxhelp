@php use App\Enums\TicketPriority; use App\Support\AttachmentRules; use App\Support\PriorityMatrix; @endphp

<x-app-layout>
    <x-slot name="title">Abrir chamado</x-slot>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Abrir chamado</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            {{-- Catálogo de serviços: pedidos prontos, com formulário próprio --}}
            @if ($services->isNotEmpty())
                <section>
                    <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-gray-500">Solicitar um serviço</h3>
                    <div class="grid gap-3 sm:grid-cols-2">
                        @foreach ($services as $service)
                            <a href="{{ route('service-requests.create', $service) }}" class="card flex items-start gap-3 rounded-lg p-4 transition hover:shadow-md hover:ring-2 hover:ring-indigo-300">
                                <span class="text-2xl leading-none">{{ $service->icon ?: '📋' }}</span>
                                <span class="min-w-0">
                                    <span class="block font-semibold text-gray-900">{{ $service->name }}</span>
                                    @if ($service->description)<span class="block text-sm text-gray-500">{{ $service->description }}</span>@endif
                                    @if ($service->requires_approval)<span class="badge mt-1 bg-yellow-100 text-yellow-800">precisa de aprovação</span>@endif
                                </span>
                            </a>
                        @endforeach
                    </div>
                </section>
                <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-500">Ou descreva outro assunto</h3>
            @endif

            <form method="POST" action="{{ route('tickets.store') }}" enctype="multipart/form-data" class="card space-y-5 rounded-lg p-6">
                @csrf

                <div x-data="{
                        items: [], timer: null,
                        search(text) {
                            clearTimeout(this.timer);
                            this.timer = setTimeout(async () => {
                                if (text.trim().length < 4) { this.items = []; return; }
                                try {
                                    const r = await fetch(@js(route('knowledge.suggestions')) + '?q=' + encodeURIComponent(text), { headers: { Accept: 'application/json' } });
                                    this.items = r.ok ? await r.json() : [];
                                } catch (e) { this.items = []; }
                            }, 400);
                        }
                     }" x-init="search($refs.title.value)">
                    <label for="title" class="form-label">Assunto *</label>
                    <input id="title" x-ref="title" name="title" type="text" value="{{ old('title', request('assunto')) }}" maxlength="150" required autofocus
                           @input="search($event.target.value)"
                           placeholder="Ex.: Impressora do financeiro não imprime" class="form-control">
                    <x-input-error :messages="$errors->get('title')" class="mt-1" />

                    {{-- Base de conhecimento: talvez já exista a resposta --}}
                    <div x-show="items.length" x-cloak class="mt-2 rounded-md border border-sky-200 bg-sky-50 p-3 text-sm">
                        <p class="font-medium text-sky-900">💡 Talvez isto resolva (abre em outra aba):</p>
                        <ul class="mt-1 space-y-0.5">
                            <template x-for="item in items" :key="item.url">
                                <li><a :href="item.url" target="_blank" class="text-sky-800 underline hover:text-sky-950" x-text="item.title"></a></li>
                            </template>
                        </ul>
                    </div>
                </div>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="category_id" class="form-label">Categoria *</label>
                        <select id="category_id" name="category_id" required class="form-control">
                            <option value="">Selecione…</option>
                            @foreach ($categories as $c)
                                <option value="{{ $c->id }}" @selected(old('category_id') == $c->id)>{{ $c->name }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('category_id')" class="mt-1" />
                    </div>

                </div>

                {{-- Prioridade pela matriz impacto × urgência --}}
                <div class="grid gap-5 sm:grid-cols-2" x-data="{
                        impact: @js(old('impact', 'individual')), urgency: @js(old('urgency', 'media')),
                        matrix: @js(PriorityMatrix::table()),
                        labels: @js(collect(TicketPriority::cases())->mapWithKeys(fn ($p) => [$p->value => $p->label().' — resposta em até '.$p->firstResponseLabel().', solução em até '.$p->slaHours().'h úteis'])),
                     }">
                    <div>
                        <label for="impact" class="form-label">Quem está sendo afetado? *</label>
                        <select id="impact" name="impact" x-model="impact" class="form-control">
                            @foreach (PriorityMatrix::IMPACTS as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('impact')" class="mt-1" />
                    </div>
                    <div>
                        <label for="urgency" class="form-label">Quanto atrapalha? *</label>
                        <select id="urgency" name="urgency" x-model="urgency" class="form-control">
                            @foreach (PriorityMatrix::URGENCIES as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('urgency')" class="mt-1" />
                    </div>
                    <p class="text-sm text-gray-600 sm:col-span-2">Prioridade: <b x-text="labels[matrix[impact][urgency]]"></b></p>
                </div>

                <div>
                    <label for="description" class="form-label">Descrição *</label>
                    <textarea id="description" name="description" rows="8" required maxlength="10000" class="form-control"
                              placeholder="Descreva o problema: o que aconteceu, desde quando, mensagens de erro, onde você está…">{{ old('description') }}</textarea>
                    <x-input-error :messages="$errors->get('description')" class="mt-1" />
                </div>

                <div>
                    <label for="attachments" class="form-label">Anexos</label>
                    <input id="attachments" name="attachments[]" type="file" multiple
                           class="block w-full text-sm text-gray-600 file:me-3 file:rounded-md file:border-0 file:bg-indigo-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-indigo-700 hover:file:bg-indigo-100">
                    <p class="mt-1 text-xs text-gray-500">
                        Até {{ AttachmentRules::MAX_FILES }} arquivos de {{ AttachmentRules::MAX_KB / 1024 }} MB.
                        Formatos: {{ str_replace(',', ', ', AttachmentRules::MIMES) }}.
                    </p>
                    <x-input-error :messages="$errors->get('attachments')" class="mt-1" />
                    <x-input-error :messages="collect($errors->get('attachments.*'))->flatten()->all()" class="mt-1" />
                </div>

                <x-watcher-picker :people="$people" :selected="old('watchers', [])" />

                <div class="flex justify-end gap-2 border-t border-gray-100 pt-5">
                    <a href="{{ route('tickets.index') }}" class="btn-secondary">Cancelar</a>
                    <button type="submit" class="btn-primary">Abrir chamado</button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
