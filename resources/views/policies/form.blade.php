@php
    use App\Models\Policy;
    $editing = $policy->exists;
    $current = $policy->currentVersion;
@endphp

<x-app-layout>
    <x-slot name="title">{{ $editing ? $policy->title : 'Novo documento' }}</x-slot>
    <x-slot name="header">
        <a href="{{ $editing ? route('policies.show', $policy) : route('policies.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; {{ $editing ? $policy->title : 'Políticas e documentos' }}</a>
        <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ ! $editing ? 'Novo documento' : ($newVersion ? 'Publicar nova versão' : 'Editar documento') }}</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ $editing ? route('policies.update', $policy) : route('policies.store') }}" enctype="multipart/form-data" class="card space-y-5 rounded-lg p-6">
                @csrf
                @if ($editing) @method('PUT') <input type="hidden" name="new_version" value="{{ $newVersion ? 1 : 0 }}"> @endif

                <div class="grid gap-5 sm:grid-cols-3">
                    <div class="sm:col-span-2">
                        <label for="title" class="form-label">Título *</label>
                        <input id="title" name="title" required maxlength="255" value="{{ old('title', $policy->title) }}" placeholder="Ex.: Código de conduta" class="form-control">
                        <x-input-error :messages="$errors->get('title')" class="mt-1" />
                    </div>
                    <div>
                        <label for="category" class="form-label">Tipo *</label>
                        <select id="category" name="category" class="form-control">
                            @foreach (Policy::CATEGORIES as $key => $label)
                                <option value="{{ $key }}" @selected(old('category', $policy->category) === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-3">
                        <label for="summary" class="form-label">Resumo (aparece na lista e no e-mail)</label>
                        <input id="summary" name="summary" maxlength="500" value="{{ old('summary', $policy->summary) }}" class="form-control">
                    </div>
                </div>

                @if (! $editing || $newVersion)
                    @if ($editing)
                        <div>
                            <label for="changes" class="form-label">O que mudou nesta versão *</label>
                            <input id="changes" name="changes" required maxlength="1000" value="{{ old('changes') }}" placeholder="Ex.: incluído o uso de celular em reuniões" class="form-control">
                            <x-input-error :messages="$errors->get('changes')" class="mt-1" />
                        </div>
                    @endif
                    <div>
                        <label for="body" class="form-label">Texto</label>
                        <textarea id="body" name="body" rows="14" maxlength="100000" class="form-control">{{ old('body', $current?->body) }}</textarea>
                        <x-input-error :messages="$errors->get('body')" class="mt-1" />
                    </div>
                    <div>
                        <label for="file" class="form-label">Arquivo (PDF, Word… até 20 MB) — opcional se escreveu o texto</label>
                        <input id="file" name="file" type="file" class="block w-full text-sm">
                        <x-input-error :messages="$errors->get('file')" class="mt-1" />
                    </div>
                @else
                    <p class="rounded-md bg-gray-50 px-3 py-2 text-sm text-gray-600">Aqui você muda só título, tipo e resumo. Para mudar o conteúdo, use “Publicar nova versão”.</p>
                @endif

                <div class="space-y-2">
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="requires_acceptance" value="1" @checked(old('requires_acceptance', $editing ? $policy->requires_acceptance : true)) class="rounded border-gray-300 text-indigo-600">
                        Pedir “Li e concordo” de todos (aparece no Painel de cada pessoa até aceitar)
                    </label>
                    @if ($editing)
                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="active" value="1" @checked(old('active', $policy->active)) class="rounded border-gray-300 text-indigo-600">
                            Em vigor (desmarque para arquivar)
                        </label>
                    @endif
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-100 pt-5">
                    <a href="{{ $editing ? route('policies.show', $policy) : route('policies.index') }}" class="btn-secondary">Cancelar</a>
                    <button class="btn-primary">{{ ! $editing ? 'Publicar e avisar todos' : ($newVersion ? 'Publicar versão e avisar todos' : 'Salvar') }}</button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
