<x-app-layout>
    <x-slot name="title">{{ $article->title }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <a href="{{ route('knowledge.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Base de conhecimento</a>
                <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $article->title }}</h2>
                <div class="mt-2 flex flex-wrap gap-2">
                    @if ($article->audience === 'interno')<span class="badge bg-amber-100 text-amber-800">🔒 Só a equipe de TI</span>@endif
                    @unless ($article->published)<span class="badge bg-gray-200 text-gray-600">Rascunho (não aparece para os usuários)</span>@endunless
                    @if ($article->category)<span class="badge bg-gray-100 text-gray-600">{{ $article->category->name }}</span>@endif
                </div>
            </div>
            @can('chamados.atender')
                <a href="{{ route('knowledge.edit', $article) }}" class="btn-secondary">Editar</a>
            @endcan
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-4xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8">
            <article class="card rounded-lg p-6 text-sm leading-relaxed text-gray-800
                            [&_a]:text-indigo-600 [&_a]:underline [&_h1]:mb-2 [&_h1]:mt-4 [&_h1]:text-lg [&_h1]:font-semibold [&_h2]:mb-2 [&_h2]:mt-4 [&_h2]:font-semibold
                            [&_h3]:mt-3 [&_h3]:font-semibold [&_li]:my-0.5 [&_ol]:list-decimal [&_ol]:ps-6 [&_p]:my-2 [&_ul]:list-disc [&_ul]:ps-6
                            [&_code]:rounded [&_code]:bg-gray-100 [&_code]:px-1 [&_pre]:my-2 [&_pre]:overflow-x-auto [&_pre]:rounded [&_pre]:bg-gray-100 [&_pre]:p-3">
                {!! Str::markdown($article->body, ['html_input' => 'escape', 'allow_unsafe_links' => false]) !!}
            </article>

            <div class="card flex flex-wrap items-center justify-between gap-4 rounded-lg p-5">
                <div class="text-sm text-gray-700">Isso resolveu seu problema?</div>
                <div class="flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('knowledge.helpful', $article) }}">
                        @csrf
                        <button class="btn bg-green-600 text-white hover:bg-green-700">👍 Sim, resolveu</button>
                    </form>
                    @can('chamados.abrir')
                        <a href="{{ route('tickets.create', ['assunto' => $article->title]) }}" class="btn-secondary">Não, quero abrir um chamado</a>
                    @endcan
                </div>
            </div>

            <p class="text-xs text-gray-500">
                {{ $article->views }} visualização(ões) · resolveu para {{ $article->helpful }} pessoa(s) ·
                atualizado em {{ $article->updated_at->format('d/m/Y') }}{{ $article->editor ? ' por '.$article->editor->name : '' }}
                @if (Auth::user()->isStaff())
                    @if ($article->sourceTicket) · origem: <a href="{{ route('tickets.show', $article->sourceTicket) }}" class="link">{{ $article->sourceTicket->number }}</a>@endif
                    @if ($article->problem) · problema: <a href="{{ route('problems.show', $article->problem) }}" class="link">{{ $article->problem->number }}</a>@endif
                @endif
            </p>
        </div>
    </div>
</x-app-layout>
