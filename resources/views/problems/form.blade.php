@php($editing = $problem->exists)

<x-app-layout>
    <x-slot name="title">{{ $editing ? "Editar {$problem->number}" : 'Novo problema' }}</x-slot>
    <x-slot name="header">
        <div>
            <a href="{{ $editing ? route('problems.show', $problem) : route('problems.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; {{ $editing ? $problem->number : 'Problemas' }}</a>
            <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $editing ? "Editar: {$problem->title}" : 'Novo problema' }}</h2>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ $editing ? route('problems.update', $problem) : route('problems.store') }}" class="space-y-6"
                  x-data="{ status: @js(old('status', $problem->status ?? 'investigando')), wasResolved: @js($problem->isResolved()) }">
                @csrf
                @if ($editing) @method('PUT') @endif
                @if ($from)
                    <input type="hidden" name="from_ticket" value="{{ $from->id }}">
                    <p class="rounded-md border border-sky-200 bg-sky-50 px-4 py-2 text-sm text-sky-900">O chamado <b>{{ $from->number }}</b> será vinculado a este problema.</p>
                @endif

                <section class="card space-y-4 rounded-lg p-6">
                    <div>
                        <label for="title" class="form-label">Título *</label>
                        <input id="title" name="title" value="{{ old('title', $problem->title) }}" required maxlength="150" placeholder="Internet lenta em todas as filiais" class="form-control">
                        <x-input-error :messages="$errors->get('title')" class="mt-1" />
                    </div>
                    <div>
                        <label for="description" class="form-label">O que está acontecendo *</label>
                        <textarea id="description" name="description" rows="4" required maxlength="10000" class="form-control">{{ old('description', $problem->description) }}</textarea>
                        <x-input-error :messages="$errors->get('description')" class="mt-1" />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="status" class="form-label">Situação</label>
                            <select id="status" name="status" x-model="status" class="form-control">
                                @foreach (\App\Models\Problem::STATUSES as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="assignee_id" class="form-label">Responsável</label>
                            <select id="assignee_id" name="assignee_id" class="form-control">
                                <option value="">—</option>
                                @foreach ($staff as $person)
                                    <option value="{{ $person->id }}" @selected((string) old('assignee_id', $problem->assignee_id) === (string) $person->id)>{{ $person->name }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('assignee_id')" class="mt-1" />
                        </div>
                    </div>
                </section>

                <section class="card space-y-4 rounded-lg p-6">
                    <div>
                        <label for="root_cause" class="form-label">Causa raiz</label>
                        <textarea id="root_cause" name="root_cause" rows="3" maxlength="10000" class="form-control" placeholder="O que de fato provoca o problema (quando descobrir).">{{ old('root_cause', $problem->root_cause) }}</textarea>
                    </div>
                    <div>
                        <label for="workaround" class="form-label">Solução de contorno</label>
                        <textarea id="workaround" name="workaround" rows="3" maxlength="10000" class="form-control" placeholder="Como ajudar o usuário enquanto a solução definitiva não sai.">{{ old('workaround', $problem->workaround) }}</textarea>
                    </div>
                    <div>
                        <label for="solution" class="form-label">Solução definitiva <span x-show="status === 'resolvido'">*</span></label>
                        <textarea id="solution" name="solution" rows="3" maxlength="10000" class="form-control" placeholder="O que foi feito para resolver de vez.">{{ old('solution', $problem->solution) }}</textarea>
                        <x-input-error :messages="$errors->get('solution')" class="mt-1" />
                    </div>

                    @if ($editing)
                        <label x-show="status === 'resolvido' && ! wasResolved" x-cloak class="flex items-start gap-2 rounded-md border border-green-200 bg-green-50 p-3 text-sm text-green-900">
                            <input type="checkbox" name="resolve_tickets" value="1" checked class="mt-0.5 rounded border-gray-300 text-green-600 focus:ring-green-500">
                            <span>Responder e marcar como <b>resolvidos</b> os chamados vinculados que ainda estão abertos. Cada solicitante recebe a solução por e-mail.</span>
                        </label>
                    @endif
                </section>

                <div class="flex justify-end gap-2">
                    <a href="{{ $editing ? route('problems.show', $problem) : route('problems.index') }}" class="btn-secondary">Cancelar</a>
                    <button type="submit" class="btn-primary">Salvar</button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
