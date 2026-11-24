@php($editing = $article->exists)

<x-app-layout>
    <x-slot name="title">{{ $editing ? 'Editar artigo' : 'Novo artigo' }}</x-slot>
    <x-slot name="header">
        <div>
            <a href="{{ $editing ? route('knowledge.show', $article) : route('knowledge.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Base de conhecimento</a>
            <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $editing ? "Editar: {$article->title}" : 'Novo artigo' }}</h2>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ $editing ? route('knowledge.update', $article) : route('knowledge.store') }}" class="card space-y-4 rounded-lg p-6">
                @csrf
                @if ($editing) @method('PUT') @endif
                <input type="hidden" name="source_ticket_id" value="{{ $article->source_ticket_id }}">
                <input type="hidden" name="problem_id" value="{{ $article->problem_id }}">

                @if (! $editing && $article->source_ticket_id)
                    <p class="rounded-md border border-sky-200 bg-sky-50 px-4 py-2 text-sm text-sky-900">Preenchido a partir do chamado. <b>Revise o texto</b>: tire nomes, senhas e dados pessoais antes de publicar.</p>
                @endif

                <div>
                    <label for="title" class="form-label">Título *</label>
                    <input id="title" name="title" value="{{ old('title', $article->title) }}" required maxlength="150" placeholder="Como conectar na VPN de casa" class="form-control">
                    <x-input-error :messages="$errors->get('title')" class="mt-1" />
                </div>

                <div>
                    <label for="body" class="form-label">Texto *</label>
                    <textarea id="body" name="body" rows="16" required maxlength="50000" class="form-control font-mono text-sm">{{ old('body', $article->body) }}</textarea>
                    <p class="mt-1 text-xs text-gray-500">Dá para formatar: <code>## Título</code>, <code>- item</code>, <code>1. passo</code>, <code>**negrito**</code> e links <code>[texto](https://…)</code>.</p>
                    <x-input-error :messages="$errors->get('body')" class="mt-1" />
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="audience" class="form-label">Quem pode ver</label>
                        <select id="audience" name="audience" class="form-control">
                            @foreach (\App\Models\KnowledgeArticle::AUDIENCES as $value => $label)
                                <option value="{{ $value }}" @selected(old('audience', $article->audience) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="category_id" class="form-label">Assunto (categoria)</label>
                        <select id="category_id" name="category_id" class="form-control">
                            <option value="">—</option>
                            @foreach ($categories as $c)
                                <option value="{{ $c->id }}" @selected((string) old('category_id', $article->category_id) === (string) $c->id)>{{ $c->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="published" value="1" @checked(old('published', $article->published ?? true)) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    Publicado (desmarque para salvar como rascunho)
                </label>

                <div class="flex items-center justify-between border-t border-gray-100 pt-4">
                    <div>
                        @if ($editing)
                            <button type="submit" form="delete-article" class="text-sm font-medium text-red-600 hover:text-red-800">Excluir</button>
                        @endif
                    </div>
                    <div class="flex gap-2">
                        <a href="{{ $editing ? route('knowledge.show', $article) : route('knowledge.index') }}" class="btn-secondary">Cancelar</a>
                        <button type="submit" class="btn-primary">Salvar</button>
                    </div>
                </div>
            </form>

            @if ($editing)
                <form id="delete-article" method="POST" action="{{ route('knowledge.destroy', $article) }}" onsubmit="return confirm('Excluir este artigo?')">
                    @csrf @method('DELETE')
                </form>
            @endif
        </div>
    </div>
</x-app-layout>
