@php
    use App\Models\Goal;
    $editing = $goal->exists;
@endphp

<x-app-layout>
    <x-slot name="title">{{ $editing ? $goal->name : 'Nova meta' }}</x-slot>
    <x-slot name="header">
        <a href="{{ route('goals.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Metas por setor</a>
        <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $editing ? 'Editar meta' : 'Nova meta' }}</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-2xl mx-auto space-y-4 px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ $editing ? route('goals.update', $goal) : route('goals.store') }}" class="card space-y-5 rounded-lg p-6">
                @csrf
                @if ($editing) @method('PUT') @endif

                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="name" class="form-label">Indicador *</label>
                        <input id="name" name="name" required maxlength="255" value="{{ old('name', $goal->name) }}" placeholder="Ex.: Vendas novas no mês" class="form-control">
                        <x-input-error :messages="$errors->get('name')" class="mt-1" />
                    </div>
                    <div>
                        <label for="sector_id" class="form-label">Setor</label>
                        <select id="sector_id" name="sector_id" class="form-control">
                            <option value="">Empresa toda</option>
                            @foreach ($sectors as $s)
                                <option value="{{ $s->id }}" @selected((string) old('sector_id', $goal->sector_id) === (string) $s->id)>{{ $s->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="responsible_id" class="form-label">Responsável (lança o realizado)</label>
                        <select id="responsible_id" name="responsible_id" class="form-control">
                            <option value="">Ninguém (só a diretoria)</option>
                            @foreach ($people as $p)
                                <option value="{{ $p->id }}" @selected((string) old('responsible_id', $goal->responsible_id) === (string) $p->id)>{{ $p->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="unit" class="form-label">Unidade *</label>
                        <select id="unit" name="unit" class="form-control">
                            @foreach (Goal::UNITS as $key => $label)
                                <option value="{{ $key }}" @selected(old('unit', $goal->unit) === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="direction" class="form-label">Sentido *</label>
                        <select id="direction" name="direction" class="form-control">
                            @foreach (Goal::DIRECTIONS as $key => $label)
                                <option value="{{ $key }}" @selected(old('direction', $goal->direction) === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="target" class="form-label">Meta mensal</label>
                        <input id="target" name="target" type="number" step="0.01" value="{{ old('target', $goal->target) }}" class="form-control">
                        <p class="mt-1 text-xs text-gray-500">Vale para todo mês; dá para ajustar um mês específico na tela de metas.</p>
                        <x-input-error :messages="$errors->get('target')" class="mt-1" />
                    </div>
                    @if ($editing)
                        <label class="inline-flex items-center gap-2 self-center text-sm text-gray-700">
                            <input type="checkbox" name="active" value="1" @checked(old('active', $goal->active)) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            Ativa (desmarque para parar de acompanhar sem perder o histórico)
                        </label>
                    @endif
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-100 pt-5">
                    <a href="{{ route('goals.index') }}" class="btn-secondary">Cancelar</a>
                    <button class="btn-primary">Salvar</button>
                </div>
            </form>

            @if ($editing)
                <form method="POST" action="{{ route('goals.destroy', $goal) }}" onsubmit="return confirm('Excluir esta meta e todo o histórico dela?')" class="text-right">
                    @csrf @method('DELETE')
                    <button class="text-xs text-red-600 hover:text-red-800">Excluir meta e histórico</button>
                </form>
            @endif
        </div>
    </div>
</x-app-layout>
