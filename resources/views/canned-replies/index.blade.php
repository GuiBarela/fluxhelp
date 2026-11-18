<x-app-layout>
    <x-slot name="title">Respostas prontas</x-slot>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Respostas prontas</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            <p class="text-sm text-gray-600">
                Textos que a equipe insere com um clique ao responder um chamado. Use
                @foreach (App\Models\CannedReply::PLACEHOLDERS as $tag => $meaning)
                    <code class="rounded bg-gray-100 px-1">{{ $tag }}</code> ({{ $meaning }}){{ $loop->last ? '' : ' e' }}
                @endforeach
                para personalizar.
            </p>

            <form method="POST" action="{{ route('canned.store') }}" class="card space-y-3 rounded-lg p-5">
                @csrf
                <h3 class="font-semibold text-gray-800">Nova resposta</h3>
                <div>
                    <label for="title" class="form-label">Título</label>
                    <input id="title" name="title" type="text" value="{{ old('title') }}" required maxlength="100"
                           placeholder="Ex.: Reiniciar e testar" class="form-control">
                    <x-input-error :messages="$errors->get('title')" class="mt-1" />
                </div>
                <div>
                    <label for="body" class="form-label">Texto</label>
                    <textarea id="body" name="body" rows="4" required maxlength="10000" class="form-control"
                              placeholder="Olá, {nome}! Pode reiniciar o computador e testar de novo?">{{ old('body') }}</textarea>
                    <x-input-error :messages="$errors->get('body')" class="mt-1" />
                </div>
                <button class="btn-primary">Adicionar</button>
            </form>

            @forelse ($replies as $reply)
                @php($bag = $errors->getBag("reply{$reply->id}"))
                <div class="card rounded-lg p-5" x-data="{ editing: {{ $bag->any() ? 'true' : 'false' }} }">
                    <div x-show="! editing" class="space-y-2">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <h3 class="font-semibold text-gray-900">{{ $reply->title }}</h3>
                            <div class="flex gap-2">
                                <button type="button" class="btn-secondary py-1" @click="editing = true">Editar</button>
                                <form method="POST" action="{{ route('canned.destroy', $reply) }}"
                                      onsubmit="return confirm('Excluir a resposta pronta “{{ e($reply->title) }}”?')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn py-1 text-red-600 hover:bg-red-50">Excluir</button>
                                </form>
                            </div>
                        </div>
                        <div class="text-sm leading-relaxed text-gray-700">{!! nl2br(e($reply->body)) !!}</div>
                        @if ($reply->editor)
                            <p class="text-xs text-gray-400">Atualizada por {{ $reply->editor->name }} {{ $reply->updated_at->diffForHumans() }}</p>
                        @endif
                    </div>

                    <form x-show="editing" x-cloak method="POST" action="{{ route('canned.update', $reply) }}" class="space-y-3">
                        @csrf
                        @method('PUT')
                        <input name="title" type="text" value="{{ $bag->any() ? old('title') : $reply->title }}" required maxlength="100"
                               aria-label="Título" class="form-control">
                        <x-input-error :messages="$bag->get('title')" class="mt-1" />
                        <textarea name="body" rows="4" required maxlength="10000" aria-label="Texto" class="form-control">{{ $bag->any() ? old('body') : $reply->body }}</textarea>
                        <x-input-error :messages="$bag->get('body')" class="mt-1" />
                        <div class="flex gap-2">
                            <button class="btn-primary">Salvar</button>
                            <button type="button" class="btn-secondary" @click="editing = false">Cancelar</button>
                        </div>
                    </form>
                </div>
            @empty
                <p class="rounded-lg border border-dashed border-gray-300 p-6 text-center text-sm text-gray-500">
                    Nenhuma resposta pronta ainda.
                </p>
            @endforelse
        </div>
    </div>
</x-app-layout>
