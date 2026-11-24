@php
    use App\Models\Vehicle;
    $editing = $vehicle->exists;
    $date = fn ($f) => old($f, $vehicle->{$f}?->format('Y-m-d'));
@endphp

<x-app-layout>
    <x-slot name="title">{{ $editing ? $vehicle->plate : 'Novo veículo' }}</x-slot>
    <x-slot name="header">
        <a href="{{ $editing ? route('vehicles.show', $vehicle) : route('vehicles.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Frota</a>
        <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $editing ? 'Editar veículo' : 'Novo veículo' }}</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ $editing ? route('vehicles.update', $vehicle) : route('vehicles.store') }}" class="card space-y-5 rounded-lg p-6">
                @csrf
                @if ($editing) @method('PUT') @endif
                <div class="grid gap-5 sm:grid-cols-3">
                    <div>
                        <label for="plate" class="form-label">Placa *</label>
                        <input id="plate" name="plate" required maxlength="8" value="{{ old('plate', $vehicle->plate) }}" placeholder="ABC1D23" class="form-control uppercase">
                        <x-input-error :messages="$errors->get('plate')" class="mt-1" />
                    </div>
                    <div class="sm:col-span-2">
                        <label for="model" class="form-label">Modelo *</label>
                        <input id="model" name="model" required maxlength="255" value="{{ old('model', $vehicle->model) }}" placeholder="Ex.: Fiat Strada 1.3" class="form-control">
                    </div>
                    <div><label for="brand" class="form-label">Marca</label><input id="brand" name="brand" maxlength="60" value="{{ old('brand', $vehicle->brand) }}" class="form-control"></div>
                    <div><label for="year" class="form-label">Ano</label><input id="year" name="year" type="number" min="1980" max="{{ now()->year + 1 }}" value="{{ old('year', $vehicle->year) }}" class="form-control"></div>
                    <div><label for="color" class="form-label">Cor</label><input id="color" name="color" maxlength="30" value="{{ old('color', $vehicle->color) }}" class="form-control"></div>
                    <div>
                        <label for="status" class="form-label">Situação</label>
                        <select id="status" name="status" class="form-control">
                            @foreach (Vehicle::STATUSES as $key => [$label])<option value="{{ $key }}" @selected(old('status', $vehicle->status) === $key)>{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label for="driver_id" class="form-label">Motorista</label>
                        <select id="driver_id" name="driver_id" class="form-control">
                            <option value="">Ninguém</option>
                            @foreach ($employees as $e)<option value="{{ $e->id }}" @selected((string) old('driver_id', $vehicle->driver_id) === (string) $e->id)>{{ $e->name }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label for="sector_id" class="form-label">Setor</label>
                        <select id="sector_id" name="sector_id" class="form-control">
                            <option value="">Uso geral</option>
                            @foreach ($sectors as $s)<option value="{{ $s->id }}" @selected((string) old('sector_id', $vehicle->sector_id) === (string) $s->id)>{{ $s->name }}</option>@endforeach
                        </select>
                    </div>
                    <div><label for="km" class="form-label">Km atual *</label><input id="km" name="km" type="number" min="0" required value="{{ old('km', $vehicle->km) }}" class="form-control"></div>
                    <div><label for="insurance_until" class="form-label">Seguro até</label><input id="insurance_until" name="insurance_until" type="date" value="{{ $date('insurance_until') }}" class="form-control"></div>
                    <div><label for="licensing_due" class="form-label">Licenciamento / IPVA</label><input id="licensing_due" name="licensing_due" type="date" value="{{ $date('licensing_due') }}" class="form-control"></div>
                    <div><label for="next_service_on" class="form-label">Próxima revisão (data)</label><input id="next_service_on" name="next_service_on" type="date" value="{{ $date('next_service_on') }}" class="form-control"></div>
                    <div><label for="next_service_km" class="form-label">Próxima revisão (km)</label><input id="next_service_km" name="next_service_km" type="number" min="0" value="{{ old('next_service_km', $vehicle->next_service_km) }}" class="form-control"></div>
                    <div class="sm:col-span-3">
                        <label for="notes" class="form-label">Observações</label>
                        <textarea id="notes" name="notes" rows="2" maxlength="5000" class="form-control">{{ old('notes', $vehicle->notes) }}</textarea>
                    </div>
                </div>
                <div class="flex justify-end gap-2 border-t border-gray-100 pt-5">
                    <a href="{{ $editing ? route('vehicles.show', $vehicle) : route('vehicles.index') }}" class="btn-secondary">Cancelar</a>
                    <button class="btn-primary">Salvar</button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
