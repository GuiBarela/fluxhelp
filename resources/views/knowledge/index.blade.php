<x-app-layout>
    <x-slot name="title">Base de conhecimento</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Base de conhecimento</h2>
                <p class="mt-1 text-sm text-gray-500">Respostas para as dúvidas mais comuns. Talvez você resolva sem precisar abrir chamado.</p>
            </div>
            @can('chamados.atender')
                <a href="{{ route('knowledge.create') }}" class="btn-primary">+ Novo artigo</a>
            @endcan
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8">
            <form method="GET" class="card flex flex-wrap items-end gap-3 rounded-lg p-4">
                <div class="min-w-0 flex-1">
                    <label for="q" class="form-label">Buscar</label>
                    <input id="q" name="q" value="{{ request('q') }}" maxlength="100" autofocus placeholder="Ex.: impressora, VPN, senha do e-mail…" class="form-control">
                </div>
                @if ($categories->isNotEmpty())
                    <div>
                        <label for="categoria" class="form-label">Assunto</label>
                        <select id="categoria" name="categoria" class="form-control">
                            <option value="">Todos</option>
                            @foreach ($categories as $c)
                                <option value="{{ $c->id }}" @selected((int) request('categoria') === $c->id)>{{ $c->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <button class="btn-secondary">Buscar</button>
            </form>

            <div class="space-y-3">
                @forelse ($articles as $article)
                    <a href="{{ route('knowledge.show', $article) }}" class="card block rounded-lg p-5 transition hover:shadow-md">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="font-semibold text-gray-900">{{ $article->title }}</h3>
                            @if ($article->audience === 'interno')<span class="badge bg-amber-100 text-amber-800">🔒 interno</span>@endif
                            @unless ($article->published)<span class="badge bg-gray-200 text-gray-600">rascunho</span>@endunless
                            @if ($article->category)<span class="badge bg-gray-100 text-gray-600">{{ $article->category->name }}</span>@endif
                        </div>
                        <p class="mt-1 text-sm text-gray-600">{{ $article->excerpt() }}</p>
                        @if ($article->helpful)
                            <p class="mt-1 text-xs text-green-700">✓ resolveu para {{ $article->helpful }} pessoa(s)</p>
                        @endif
                    </a>
                @empty
                    <div class="card rounded-lg p-8 text-center text-sm text-gray-500">
                        Nenhum artigo encontrado.
                        @can('chamados.abrir')
                            <a href="{{ route('tickets.create') }}" class="link">Abrir um chamado</a>
                        @endcan
                    </div>
                @endforelse
            </div>

            {{ $articles->links() }}
        </div>
    </div>
</x-app-layout>
