@php
    use App\Models\Absence;
    $editing = $absence->exists;
@endphp

<x-app-layout>
    <x-slot name="title">{{ $editing ? 'Editar ausência' : 'Lançar ausência' }}</x-slot>
    <x-slot name="header">
        <a href="{{ route('absences.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Férias e ausências</a>
        <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $editing ? 'Editar ausência' : 'Lançar ausência' }}</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-2xl mx-auto space-y-4 px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ $editing ? route('absences.update', $absence) : route('absences.store') }}" class="card space-y-5 rounded-lg p-6"
                  x-data="{ start: @js(old('starts_on', $absence->starts_on?->format('Y-m-d'))), end: @js(old('ends_on', $absence->ends_on?->format('Y-m-d'))),
                            get days() { if (! this.start || ! this.end) return null; const d = (new Date(this.end) - new Date(this.start)) / 86400000 + 1; return d > 0 ? d : null; } }">
                @csrf
                @if ($editing) @method('PUT') @endif

                <div>
                    <label for="employee_id" class="form-label">Funcionário *</label>
                    <select id="employee_id" name="employee_id" required class="form-control">
                        <option value="">Escolha…</option>
                        @foreach ($employees as $e)
                            <option value="{{ $e->id }}" @selected((string) old('employee_id', $absence->employee_id) === (string) $e->id)>{{ $e->name }}{{ $e->sector ? " — {$e->sector->name}" : '' }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('employee_id')" class="mt-1" />
                </div>

                <div>
                    <label for="type" class="form-label">Tipo *</label>
                    <select id="type" name="type" class="form-control">
                        @foreach (Absence::TYPES as $key => [$label])
                            <option value="{{ $key }}" @selected(old('type', $absence->type) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-gray-500">Para os colegas aparece só “Férias” ou “Ausente”: o motivo fica visível para quem lança e para a diretoria.</p>
                </div>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="starts_on" class="form-label">Primeiro dia fora *</label>
                        <input id="starts_on" name="starts_on" type="date" required x-model="start" class="form-control">
                        <x-input-error :messages="$errors->get('starts_on')" class="mt-1" />
                    </div>
                    <div>
                        <label for="ends_on" class="form-label">Último dia fora *</label>
                        <input id="ends_on" name="ends_on" type="date" required x-model="end" class="form-control">
                        <x-input-error :messages="$errors->get('ends_on')" class="mt-1" />
                    </div>
                </div>
                <p class="text-sm text-gray-600" x-show="days" x-text="`${days} dia(s) corrido(s)`"></p>

                <div>
                    <label for="notes" class="form-label">Observação</label>
                    <input id="notes" name="notes" maxlength="500" value="{{ old('notes', $absence->notes) }}" placeholder="Ex.: quem cobre: Maria" class="form-control">
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-100 pt-5">
                    <a href="{{ route('absences.index') }}" class="btn-secondary">Cancelar</a>
                    <button class="btn-primary">Salvar</button>
                </div>
            </form>

            @if ($editing)
                <form method="POST" action="{{ route('absences.destroy', $absence) }}" onsubmit="return confirm('Excluir esta ausência?')" class="text-right">
                    @csrf @method('DELETE')
                    <button class="text-xs text-red-600 hover:text-red-800">Excluir</button>
                </form>
            @endif
        </div>
    </div>
</x-app-layout>
