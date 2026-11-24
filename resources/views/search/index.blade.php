<x-app-layout>
    <x-slot name="title">Busca</x-slot>
    <x-slot name="header">
        <form method="GET" action="{{ route('search') }}" class="flex max-w-2xl gap-2">
            <label for="busca-geral" class="sr-only">Buscar</label>
            <input id="busca-geral" name="q" type="search" value="{{ $term }}" autofocus placeholder="Chamado (#42), pessoa, ramal, equipamento, artigo, página…" class="form-control">
            <button class="btn-primary">Buscar</button>
        </form>
    </x-slot>

    <div class="py-8">
        <div class="max-w-4xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8">
            @if (mb_strlen(trim($term)) < 2 && ! ctype_digit(trim($term)))
                <p class="text-sm text-gray-500">Digite pelo menos 2 letras. Dica: em qualquer tela, aperte <kbd class="rounded border border-gray-300 bg-gray-50 px-1.5 text-xs">Ctrl</kbd> + <kbd class="rounded border border-gray-300 bg-gray-50 px-1.5 text-xs">K</kbd> para buscar sem sair da página.</p>
            @elseif ($groups === [])
                <p class="card rounded-lg px-5 py-12 text-center text-sm text-gray-500">Nada encontrado para “{{ $term }}”.</p>
            @endif

            @foreach ($groups as $group)
                <section class="card overflow-hidden rounded-lg">
                    <h3 class="border-b border-gray-100 bg-gray-50 px-5 py-2 text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $group['group'] }}</h3>
                    @foreach ($group['items'] as $item)
                        <a href="{{ $item['url'] }}" class="flex items-center justify-between gap-3 border-b border-gray-50 px-5 py-2.5 text-sm last:border-0 hover:bg-gray-50">
                            <span class="min-w-0">
                                <span class="block truncate font-medium text-gray-900">{{ $item['title'] }}</span>
                                @if ($item['subtitle'])<span class="block truncate text-xs text-gray-500">{{ $item['subtitle'] }}</span>@endif
                            </span>
                            @if ($item['badge'])<span class="badge shrink-0 bg-gray-100 text-gray-700">{{ $item['badge'] }}</span>@endif
                        </a>
                    @endforeach
                </section>
            @endforeach
        </div>
    </div>
</x-app-layout>
