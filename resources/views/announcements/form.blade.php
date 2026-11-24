@php
    $editing = $announcement->exists;
    $selected = collect(old('sectors', $editing ? $announcement->sectors->pluck('id')->all() : []))->map(fn ($id) => (string) $id)->all();
@endphp

<x-app-layout>
    <x-slot name="title">{{ $editing ? 'Editar comunicado' : 'Novo comunicado' }}</x-slot>
    <x-slot name="header">
        <a href="{{ route('announcements.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Comunicados</a>
        <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $editing ? 'Editar comunicado' : 'Novo comunicado' }}</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ $editing ? route('announcements.update', $announcement) : route('announcements.store') }}" class="card space-y-5 rounded-lg p-6"
                  x-data="{ audience: @js(old('audience', $announcement->audience)) }">
                @csrf
                @if ($editing) @method('PUT') @endif

                <div>
                    <label for="title" class="form-label">Título *</label>
                    <input id="title" name="title" required maxlength="255" value="{{ old('title', $announcement->title) }}" placeholder="Ex.: Novo horário de expediente a partir de dezembro" class="form-control">
                    <x-input-error :messages="$errors->get('title')" class="mt-1" />
                </div>
                <div>
                    <label for="body" class="form-label">Texto *</label>
                    <textarea id="body" name="body" rows="10" required maxlength="20000" class="form-control">{{ old('body', $announcement->body) }}</textarea>
                    <x-input-error :messages="$errors->get('body')" class="mt-1" />
                </div>

                <fieldset>
                    <legend class="form-label">Para quem</legend>
                    <div class="flex gap-4 text-sm">
                        <label class="inline-flex items-center gap-2"><input type="radio" name="audience" value="todos" x-model="audience" class="border-gray-300 text-indigo-600"> Todos</label>
                        <label class="inline-flex items-center gap-2"><input type="radio" name="audience" value="setores" x-model="audience" class="border-gray-300 text-indigo-600"> Setores escolhidos</label>
                    </div>
                    <div x-show="audience === 'setores'" x-cloak class="mt-2 grid gap-1 rounded-md border border-gray-200 p-2 sm:grid-cols-3">
                        @foreach ($sectors as $s)
                            <label class="flex items-center gap-2 px-1.5 py-1 text-sm">
                                <input type="checkbox" name="sectors[]" value="{{ $s->id }}" @checked(in_array((string) $s->id, $selected, true)) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                {{ $s->name }}
                            </label>
                        @endforeach
                    </div>
                    <x-input-error :messages="$errors->get('sectors')" class="mt-1" />
                </fieldset>

                <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="requires_ack" value="1" @checked(old('requires_ack', $editing ? $announcement->requires_ack : true)) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    Pedir confirmação de leitura (“Li e estou ciente”) — aparece em destaque no painel de cada pessoa até confirmar
                </label>

                <div class="flex justify-end gap-2 border-t border-gray-100 pt-5">
                    <a href="{{ route('announcements.index') }}" class="btn-secondary">Cancelar</a>
                    <button class="btn-primary">{{ $editing ? 'Salvar' : 'Publicar e avisar por e-mail' }}</button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
