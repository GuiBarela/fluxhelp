@php($editing = $notice->exists)

<x-app-layout>
    <x-slot name="title">{{ $editing ? 'Editar aviso' : 'Novo aviso' }}</x-slot>
    <x-slot name="header">
        <div>
            <a href="{{ route('notices.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Avisos de status</a>
            <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $editing ? 'Editar aviso' : 'Novo aviso' }}</h2>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ $editing ? route('notices.update', $notice) : route('notices.store') }}" class="card space-y-4 rounded-lg p-6">
                @csrf
                @if ($editing) @method('PUT') @endif

                <div>
                    <label for="title" class="form-label">Título *</label>
                    <input id="title" name="title" value="{{ old('title', $notice->title) }}" required maxlength="150" placeholder="E-mail fora do ar — já estamos resolvendo" class="form-control">
                    <x-input-error :messages="$errors->get('title')" class="mt-1" />
                </div>
                <div>
                    <label for="message" class="form-label">Detalhes</label>
                    <textarea id="message" name="message" rows="3" maxlength="2000" class="form-control" placeholder="Não precisa abrir chamado. Avisaremos aqui quando voltar.">{{ old('message', $notice->message) }}</textarea>
                </div>
                <div>
                    <label for="level" class="form-label">Tipo</label>
                    <select id="level" name="level" class="form-control">
                        @foreach (\App\Models\StatusNotice::LEVELS as $value => $label)
                            <option value="{{ $value }}" @selected(old('level', $notice->level ?? 'incidente') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="starts_at" class="form-label">Mostrar a partir de</label>
                        <input id="starts_at" name="starts_at" type="datetime-local" value="{{ old('starts_at', $notice->starts_at?->format('Y-m-d\TH:i')) }}" class="form-control">
                        <p class="mt-1 text-xs text-gray-500">Vazio = agora.</p>
                    </div>
                    <div>
                        <label for="ends_at" class="form-label">Esconder em</label>
                        <input id="ends_at" name="ends_at" type="datetime-local" value="{{ old('ends_at', $notice->ends_at?->format('Y-m-d\TH:i')) }}" class="form-control">
                        <p class="mt-1 text-xs text-gray-500">Vazio = até alguém clicar em “Resolvido”.</p>
                        <x-input-error :messages="$errors->get('ends_at')" class="mt-1" />
                    </div>
                </div>

                <div class="flex items-center justify-between pt-2">
                    <div>
                        @if ($editing)
                            <button type="submit" form="delete-notice" class="text-sm font-medium text-red-600 hover:text-red-800">Excluir</button>
                        @endif
                    </div>
                    <div class="flex gap-2">
                        <a href="{{ route('notices.index') }}" class="btn-secondary">Cancelar</a>
                        <button type="submit" class="btn-primary">{{ $editing ? 'Salvar' : 'Publicar' }}</button>
                    </div>
                </div>
            </form>

            @if ($editing)
                <form id="delete-notice" method="POST" action="{{ route('notices.destroy', $notice) }}" onsubmit="return confirm('Excluir este aviso?')">
                    @csrf @method('DELETE')
                </form>
            @endif
        </div>
    </div>
</x-app-layout>
