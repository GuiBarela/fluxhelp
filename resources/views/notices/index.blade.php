<x-app-layout>
    <x-slot name="title">Avisos de status</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Avisos de status</h2>
                <p class="mt-1 text-sm text-gray-500">Faixa no topo de todas as páginas do painel. Ex.: “E-mail fora do ar, já estamos resolvendo”. Evita dezenas de chamados repetidos.</p>
            </div>
            <a href="{{ route('notices.create') }}" class="btn-primary">+ Novo aviso</a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto space-y-8 px-4 sm:px-6 lg:px-8">
            @foreach (['No ar agora' => $current, 'Programados' => $scheduled, 'Encerrados (últimos 20)' => $past] as $title => $notices)
                <section class="space-y-3">
                    <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-500">{{ $title }}</h3>
                    @forelse ($notices as $notice)
                        <div class="flex flex-wrap items-start justify-between gap-4 rounded-lg border p-4 {{ $notice->bannerClasses() }} {{ $title === 'Encerrados (últimos 20)' ? 'opacity-60' : '' }}">
                            <div class="min-w-0">
                                <div class="font-semibold">{{ $notice->icon() }} {{ $notice->title }}</div>
                                @if ($notice->message)<p class="mt-1 text-sm">{{ $notice->message }}</p>@endif
                                <p class="mt-1 text-xs opacity-75">
                                    {{ $notice->levelLabel() }} ·
                                    {{ $notice->starts_at ? 'de '.$notice->starts_at->format('d/m H:i') : 'desde '.$notice->created_at->format('d/m H:i') }}
                                    {{ $notice->ends_at ? 'até '.$notice->ends_at->format('d/m H:i') : '' }}
                                    @if ($notice->resolved_at) · encerrado {{ $notice->resolved_at->format('d/m H:i') }} @endif
                                    · {{ $notice->creator?->name }}
                                </p>
                            </div>
                            @unless ($notice->resolved_at)
                                <div class="flex shrink-0 gap-2">
                                    <a href="{{ route('notices.edit', $notice) }}" class="btn-secondary px-3 py-1">Editar</a>
                                    <form method="POST" action="{{ route('notices.resolve', $notice) }}">
                                        @csrf
                                        <button class="btn bg-green-600 px-3 py-1 text-white hover:bg-green-700">✓ Resolvido</button>
                                    </form>
                                </div>
                            @endunless
                        </div>
                    @empty
                        <p class="text-sm text-gray-500">Nenhum.</p>
                    @endforelse
                </section>
            @endforeach
        </div>
    </div>
</x-app-layout>
