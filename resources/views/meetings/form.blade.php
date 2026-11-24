@php
    $editing = $meeting->exists;
    $tasks = collect(old('tasks', $editing ? $meeting->tasks->map(fn ($t) => [
        'id' => $t->id, 'title' => $t->title, 'responsible_id' => (string) $t->responsible_id, 'due_date' => $t->due_date?->format('Y-m-d'), 'details' => $t->details,
    ])->all() : []))->values();
    $selected = collect(old('participants', $editing ? $meeting->participants->pluck('id')->all() : [Auth::id()]))->map(fn ($id) => (string) $id)->all();
@endphp

<x-app-layout>
    <x-slot name="title">{{ $editing ? 'Editar reunião' : 'Registrar reunião' }}</x-slot>
    <x-slot name="header">
        <a href="{{ $editing ? route('meetings.show', $meeting) : route('meetings.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; {{ $editing ? $meeting->title : 'Reuniões e tarefas' }}</a>
        <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $editing ? 'Editar reunião' : 'Registrar reunião' }}</h2>
    </x-slot>

    <div class="py-8">
        <form method="POST" action="{{ $editing ? route('meetings.update', $meeting) : route('meetings.store') }}"
              class="max-w-4xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8"
              x-data="{
                  tasks: @js($tasks),
                  add() { this.tasks.push({ id: null, title: '', responsible_id: '', due_date: '', details: '' }); this.$nextTick(() => this.$refs.tarefas.querySelector('[data-task]:last-child input')?.focus()); },
              }">
            @csrf
            @if ($editing) @method('PUT') @endif

            <section class="card space-y-5 rounded-lg p-6">
                <div class="grid gap-5 sm:grid-cols-3">
                    <div class="sm:col-span-3">
                        <label for="title" class="form-label">Assunto *</label>
                        <input id="title" name="title" required maxlength="255" value="{{ old('title', $meeting->title) }}" placeholder="Ex.: Reunião de diretoria — novembro" class="form-control">
                        <x-input-error :messages="$errors->get('title')" class="mt-1" />
                    </div>
                    <div>
                        <label for="held_at" class="form-label">Data e hora *</label>
                        <input id="held_at" name="held_at" type="datetime-local" required value="{{ old('held_at', $meeting->held_at?->format('Y-m-d\TH:i')) }}" class="form-control">
                        <x-input-error :messages="$errors->get('held_at')" class="mt-1" />
                    </div>
                    <div class="sm:col-span-2">
                        <label for="location" class="form-label">Local</label>
                        <input id="location" name="location" maxlength="255" value="{{ old('location', $meeting->location) }}" placeholder="Sala de reunião, Teams…" class="form-control">
                    </div>
                </div>

                <div x-data="{ q: '' }">
                    <label class="form-label">Participantes</label>
                    <input type="search" x-model="q" placeholder="Filtrar nomes…" class="form-control mb-2 max-w-xs py-1 text-sm">
                    <div class="grid max-h-48 gap-1 overflow-y-auto rounded-md border border-gray-200 p-2 sm:grid-cols-3">
                        @foreach ($people as $person)
                            <label class="flex items-center gap-2 rounded px-1.5 py-1 text-sm hover:bg-gray-50" x-show="! q || @js(Str::lower(Str::ascii($person->name))).includes(q.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''))">
                                <input type="checkbox" name="participants[]" value="{{ $person->id }}" @checked(in_array((string) $person->id, $selected, true)) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                {{ $person->name }}
                            </label>
                        @endforeach
                    </div>
                </div>
            </section>

            <section class="card space-y-5 rounded-lg p-6">
                <div>
                    <label for="decisions" class="form-label">Decisões (uma por linha)</label>
                    <textarea id="decisions" name="decisions" rows="4" maxlength="20000" class="form-control" placeholder="Aprovada a troca dos notebooks do comercial&#10;Reajuste do contrato de limpeza fica para janeiro">{{ old('decisions', $meeting->decisions) }}</textarea>
                </div>

                <div>
                    <div class="mb-2 flex items-end justify-between">
                        <div>
                            <h3 class="font-semibold text-gray-800">Tarefas</h3>
                            <p class="text-xs text-gray-500">O responsável recebe um aviso e é lembrado no dia anterior, no dia e, se atrasar, toda segunda.</p>
                        </div>
                    </div>
                    @foreach ($errors->getMessages() as $key => $messages)
                        @if (str_starts_with($key, 'tasks.'))<p class="mb-1 text-sm text-red-600">Tarefa {{ (int) explode('.', $key)[1] + 1 }}: {{ $messages[0] }}</p>@endif
                    @endforeach
                    <div x-ref="tarefas" class="space-y-3">
                        <template x-for="(task, i) in tasks" :key="i">
                            <div data-task class="rounded-md border border-gray-200 p-3">
                                <input type="hidden" :name="`tasks[${i}][id]`" :value="task.id ?? ''">
                                <div class="grid gap-2 sm:grid-cols-[1fr_12rem_10rem_auto]">
                                    <input :name="`tasks[${i}][title]`" x-model="task.title" maxlength="255" placeholder="O que precisa ser feito" class="form-control py-1.5" aria-label="Tarefa">
                                    <select :name="`tasks[${i}][responsible_id]`" x-model="task.responsible_id" class="form-control py-1.5" aria-label="Responsável">
                                        <option value="">Responsável…</option>
                                        @foreach ($people as $person)
                                            <option value="{{ $person->id }}">{{ $person->name }}</option>
                                        @endforeach
                                    </select>
                                    <input type="date" :name="`tasks[${i}][due_date]`" x-model="task.due_date" class="form-control py-1.5" aria-label="Prazo">
                                    <button type="button" @click="tasks.splice(i, 1)" class="px-2 text-gray-400 hover:text-red-600" title="Tirar tarefa">✕</button>
                                </div>
                                <textarea :name="`tasks[${i}][details]`" x-model="task.details" rows="1" maxlength="5000" placeholder="Detalhes (opcional)" class="form-control mt-2 py-1 text-sm"></textarea>
                            </div>
                        </template>
                    </div>
                    <button type="button" @click="add()" class="btn-secondary mt-2 w-full border-dashed">+ Adicionar tarefa</button>
                </div>
            </section>

            <section class="card space-y-5 rounded-lg p-6">
                <div>
                    <label for="agenda" class="form-label">Pauta</label>
                    <textarea id="agenda" name="agenda" rows="3" maxlength="20000" class="form-control">{{ old('agenda', $meeting->agenda) }}</textarea>
                </div>
                <div>
                    <label for="minutes" class="form-label">Ata (o que foi discutido)</label>
                    <textarea id="minutes" name="minutes" rows="8" maxlength="50000" class="form-control">{{ old('minutes', $meeting->minutes) }}</textarea>
                </div>
            </section>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="send_minutes" value="1" @checked(old('send_minutes')) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    Enviar as decisões e tarefas por e-mail aos participantes
                </label>
                <div class="flex gap-2">
                    <a href="{{ $editing ? route('meetings.show', $meeting) : route('meetings.index') }}" class="btn-secondary">Cancelar</a>
                    <button class="btn-primary">Salvar</button>
                </div>
            </div>
        </form>
    </div>
</x-app-layout>
