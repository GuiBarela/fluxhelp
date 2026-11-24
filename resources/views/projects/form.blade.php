@php
    use App\Models\Project;
    $editing = $project->exists;
    $milestones = collect(old('milestones', $editing ? $project->milestones->map(fn ($m) => [
        'id' => $m->id, 'title' => $m->title, 'responsible_id' => (string) $m->responsible_id, 'due_on' => $m->due_on?->format('Y-m-d'),
    ])->all() : []))->values();
@endphp

<x-app-layout>
    <x-slot name="title">{{ $editing ? $project->name : 'Novo projeto' }}</x-slot>
    <x-slot name="header">
        <a href="{{ $editing ? route('projects.show', $project) : route('projects.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; {{ $editing ? $project->name : 'Projetos' }}</a>
        <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $editing ? 'Editar projeto' : 'Novo projeto' }}</h2>
    </x-slot>

    <div class="py-8">
        <form method="POST" action="{{ $editing ? route('projects.update', $project) : route('projects.store') }}" class="max-w-4xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8"
              x-data="{ ms: @js($milestones), add() { this.ms.push({ id: null, title: '', responsible_id: '', due_on: '' }) } }">
            @csrf
            @if ($editing) @method('PUT') @endif

            <section class="card space-y-5 rounded-lg p-6">
                <div class="grid gap-5 sm:grid-cols-3">
                    <div class="sm:col-span-3">
                        <label for="name" class="form-label">Nome *</label>
                        <input id="name" name="name" required maxlength="255" value="{{ old('name', $project->name) }}" placeholder="Ex.: Abertura da filial de Campinas" class="form-control">
                        <x-input-error :messages="$errors->get('name')" class="mt-1" />
                    </div>
                    <div class="sm:col-span-3">
                        <label for="description" class="form-label">Objetivo</label>
                        <textarea id="description" name="description" rows="3" maxlength="10000" class="form-control">{{ old('description', $project->description) }}</textarea>
                    </div>
                    <div>
                        <label for="owner_id" class="form-label">Responsável</label>
                        <select id="owner_id" name="owner_id" class="form-control">
                            <option value="">Ninguém</option>
                            @foreach ($people as $p)<option value="{{ $p->id }}" @selected((string) old('owner_id', $project->owner_id) === (string) $p->id)>{{ $p->name }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label for="sector_id" class="form-label">Setor</label>
                        <select id="sector_id" name="sector_id" class="form-control">
                            <option value="">Empresa toda</option>
                            @foreach ($sectors as $s)<option value="{{ $s->id }}" @selected((string) old('sector_id', $project->sector_id) === (string) $s->id)>{{ $s->name }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label for="budget" class="form-label">Orçamento (R$)</label>
                        <input id="budget" name="budget" type="number" step="0.01" min="0" value="{{ old('budget', $project->budget) }}" class="form-control">
                    </div>
                    <div>
                        <label for="starts_on" class="form-label">Início</label>
                        <input id="starts_on" name="starts_on" type="date" value="{{ old('starts_on', $project->starts_on?->format('Y-m-d')) }}" class="form-control">
                    </div>
                    <div>
                        <label for="due_on" class="form-label">Prazo final</label>
                        <input id="due_on" name="due_on" type="date" value="{{ old('due_on', $project->due_on?->format('Y-m-d')) }}" class="form-control">
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label for="status" class="form-label">Situação</label>
                            <select id="status" name="status" class="form-control">
                                @foreach (Project::STATUSES as $key => [$label])<option value="{{ $key }}" @selected(old('status', $project->status) === $key)>{{ $label }}</option>@endforeach
                            </select>
                        </div>
                        <div>
                            <label for="health" class="form-label">Saúde</label>
                            <select id="health" name="health" class="form-control">
                                @foreach (Project::HEALTH as $key => [$label])<option value="{{ $key }}" @selected(old('health', $project->health) === $key)>{{ $label }}</option>@endforeach
                            </select>
                        </div>
                    </div>
                </div>
            </section>

            <section class="card space-y-3 rounded-lg p-6">
                <h3 class="font-semibold text-gray-800">Marcos</h3>
                @foreach ($errors->getMessages() as $key => $messages)
                    @if (str_starts_with($key, 'milestones.'))<p class="text-sm text-red-600">{{ $messages[0] }}</p>@endif
                @endforeach
                <template x-for="(m, i) in ms" :key="i">
                    <div class="grid gap-2 sm:grid-cols-[1fr_12rem_10rem_auto]">
                        <input type="hidden" :name="`milestones[${i}][id]`" :value="m.id ?? ''">
                        <input :name="`milestones[${i}][title]`" x-model="m.title" maxlength="255" placeholder="Ex.: Contrato de aluguel assinado" class="form-control py-1.5" aria-label="Marco">
                        <select :name="`milestones[${i}][responsible_id]`" x-model="m.responsible_id" class="form-control py-1.5" aria-label="Responsável">
                            <option value="">Responsável…</option>
                            @foreach ($people as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
                        </select>
                        <input type="date" :name="`milestones[${i}][due_on]`" x-model="m.due_on" class="form-control py-1.5" aria-label="Prazo">
                        <button type="button" @click="ms.splice(i, 1)" class="px-2 text-gray-400 hover:text-red-600">✕</button>
                    </div>
                </template>
                <button type="button" @click="add()" class="btn-secondary w-full border-dashed">+ Adicionar marco</button>
            </section>

            <div class="flex justify-end gap-2">
                <a href="{{ $editing ? route('projects.show', $project) : route('projects.index') }}" class="btn-secondary">Cancelar</a>
                <button class="btn-primary">Salvar</button>
            </div>
        </form>
    </div>
</x-app-layout>
