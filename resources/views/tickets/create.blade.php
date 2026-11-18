@php use App\Enums\TicketPriority; use App\Support\AttachmentRules; @endphp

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

                <div>
                    <label for="title" class="form-label">Assunto *</label>
                    <input id="title" name="title" type="text" value="{{ old('title') }}" maxlength="150" required autofocus
                           placeholder="Ex.: Impressora do financeiro não imprime" class="form-control">
                    <x-input-error :messages="$errors->get('title')" class="mt-1" />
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

                    <div>
                        <label for="priority" class="form-label">Prioridade *</label>
                        <select id="priority" name="priority" required class="form-control">
                            @foreach (TicketPriority::cases() as $p)
                                <option value="{{ $p->value }}" @selected(old('priority', TicketPriority::Media->value) === $p->value)>
                                    {{ $p->label() }} — atendimento em até {{ $p->slaHours() }}h
                                </option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('priority')" class="mt-1" />
                    </div>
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
