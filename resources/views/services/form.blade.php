@php($editing = $service->exists)

<x-app-layout>
    <x-slot name="title">{{ $editing ? "Editar {$service->name}" : 'Novo serviço' }}</x-slot>
    <x-slot name="header">
        <div>
            <a href="{{ $editing ? route('services.show', $service) : route('services.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; {{ $editing ? $service->name : 'Mapa de serviços' }}</a>
            <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $editing ? "Editar: {$service->name}" : 'Novo serviço' }}</h2>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ $editing ? route('services.update', $service) : route('services.store') }}" class="space-y-6">
                @csrf
                @if ($editing) @method('PUT') @endif

                <section class="card space-y-4 rounded-lg p-6">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="name" class="form-label">Nome *</label>
                            <input id="name" name="name" value="{{ old('name', $service->name) }}" required maxlength="100" placeholder="E-mail" class="form-control">
                            <x-input-error :messages="$errors->get('name')" class="mt-1" />
                        </div>
                        <div>
                            <label for="criticality" class="form-label">Criticidade</label>
                            <select id="criticality" name="criticality" class="form-control">
                                @foreach (\App\Models\ItService::CRITICALITIES as $value => $label)
                                    <option value="{{ $value }}" @selected(old('criticality', $service->criticality) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-xs text-gray-500">Define a prioridade do incidente quando o monitor detectar queda.</p>
                        </div>
                    </div>
                    <div>
                        <label for="description" class="form-label">Descrição</label>
                        <textarea id="description" name="description" rows="2" maxlength="5000" class="form-control" placeholder="Para que serve e quem usa.">{{ old('description', $service->description) }}</textarea>
                    </div>
                    <div class="sm:w-1/2">
                        <label for="owner_id" class="form-label">Responsável na TI</label>
                        <select id="owner_id" name="owner_id" class="form-control">
                            <option value="">—</option>
                            @foreach ($staff as $person)
                                <option value="{{ $person->id }}" @selected((string) old('owner_id', $service->owner_id) === (string) $person->id)>{{ $person->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </section>

                <section class="card space-y-4 rounded-lg p-6">
                    <div>
                        <h3 class="font-semibold text-gray-800">Depende de</h3>
                        <p class="text-xs text-gray-500">Segure Ctrl para escolher mais de um.</p>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach (\App\Models\ItService::COMPONENT_TYPES as $type => [$class, $label])
                            @php($selected = array_map('intval', (array) old("components.{$type}", $editing ? $service->componentIds($type) : [])))
                            <div>
                                <label for="comp-{{ $type }}" class="form-label">{{ $label }}</label>
                                @if ($options[$type]->isEmpty())
                                    <p class="text-sm text-gray-400">Nenhum cadastrado.</p>
                                @else
                                    <select id="comp-{{ $type }}" name="components[{{ $type }}][]" multiple size="{{ min(6, max(3, $options[$type]->count())) }}" class="form-control">
                                        @foreach ($options[$type] as $id => $text)
                                            <option value="{{ $id }}" @selected(in_array($id, $selected, true))>{{ $text }}</option>
                                        @endforeach
                                    </select>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </section>

                <div class="flex items-center justify-between">
                    <div>
                        @if ($editing)
                            <button type="submit" form="delete-service" class="text-sm font-medium text-red-600 hover:text-red-800">Excluir serviço</button>
                        @endif
                    </div>
                    <div class="flex gap-2">
                        <a href="{{ $editing ? route('services.show', $service) : route('services.index') }}" class="btn-secondary">Cancelar</a>
                        <button type="submit" class="btn-primary">Salvar</button>
                    </div>
                </div>
            </form>

            @if ($editing)
                <form id="delete-service" method="POST" action="{{ route('services.destroy', $service) }}" onsubmit="return confirm('Excluir este serviço? Os monitores dele continuam, sem serviço.')">
                    @csrf @method('DELETE')
                </form>
            @endif
        </div>
    </div>
</x-app-layout>
