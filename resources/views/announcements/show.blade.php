<x-app-layout>
    <x-slot name="title">{{ $announcement->title }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <a href="{{ route('announcements.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Comunicados</a>
                <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $announcement->title }}</h2>
                <p class="mt-1 text-sm text-gray-500">{{ $announcement->creator?->name ?? 'Diretoria' }} · {{ $announcement->published_at?->format('d/m/Y H:i') }} · para {{ $announcement->audienceLabel() }}</p>
            </div>
            @if ($manages)
                <div class="flex gap-2">
                    <a href="{{ route('announcements.edit', $announcement) }}" class="btn-secondary">Editar</a>
                    <form method="POST" action="{{ route('announcements.destroy', $announcement) }}" onsubmit="return confirm('Excluir este comunicado?')">
                        @csrf @method('DELETE')
                        <button class="btn border border-red-300 bg-white text-red-700 hover:bg-red-50">Excluir</button>
                    </form>
                </div>
            @endif
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-4xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8">
            <article class="card rounded-lg p-6">
                <div class="whitespace-pre-line text-base leading-relaxed text-gray-800">{{ $announcement->body }}</div>

                <div class="mt-6 border-t border-gray-100 pt-4">
                    @if ($readByMe)
                        <p class="text-sm text-green-700">✓ Você confirmou a leitura.</p>
                    @elseif ($announcement->requires_ack)
                        <form method="POST" action="{{ route('announcements.ack', $announcement) }}">
                            @csrf
                            <button class="btn-primary">Li e estou ciente</button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('announcements.ack', $announcement) }}">
                            @csrf
                            <button class="btn-secondary">Marcar como lido</button>
                        </form>
                    @endif
                </div>
            </article>

            @if ($stats)
                @php($pct = $stats['total'] ? round($stats['read']->count() / $stats['total'] * 100) : 0)
                <section class="card rounded-lg p-6">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h3 class="font-semibold text-gray-800">Quem já leu</h3>
                            <p class="text-sm text-gray-600">{{ $stats['read']->count() }} de {{ $stats['total'] }} ({{ $pct }}%)</p>
                        </div>
                        @if ($stats['unread']->isNotEmpty())
                            <form method="POST" action="{{ route('announcements.remind', $announcement) }}" onsubmit="return confirm('Enviar o comunicado de novo para as {{ $stats['unread']->count() }} pessoa(s) que ainda não leram?')">
                                @csrf
                                <button class="btn-secondary">Lembrar quem não leu ({{ $stats['unread']->count() }})</button>
                            </form>
                        @endif
                    </div>
                    <div class="mt-3 h-2 overflow-hidden rounded-full bg-gray-200"><div class="h-2 bg-green-500" style="width: {{ $pct }}%"></div></div>

                    <div class="mt-5 grid gap-6 sm:grid-cols-2">
                        <div>
                            <h4 class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Ainda não leram</h4>
                            @forelse ($stats['unread'] as $u)
                                <div class="flex justify-between py-0.5 text-sm"><span class="text-gray-800">{{ $u->name }}</span><span class="text-xs text-gray-400">{{ $u->sector?->name }}</span></div>
                            @empty
                                <p class="text-sm text-green-700">Todos leram. ✓</p>
                            @endforelse
                        </div>
                        <div>
                            <h4 class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Leram</h4>
                            @forelse ($stats['read'] as [$u, $at])
                                <div class="flex justify-between py-0.5 text-sm"><span class="text-gray-800">{{ $u->name }}</span><span class="text-xs text-gray-400">{{ \Illuminate\Support\Carbon::parse($at)->format('d/m H:i') }}</span></div>
                            @empty
                                <p class="text-sm text-gray-500">Ninguém ainda.</p>
                            @endforelse
                        </div>
                    </div>
                </section>
            @endif
        </div>
    </div>
</x-app-layout>
