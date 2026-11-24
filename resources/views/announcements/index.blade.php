<x-app-layout>
    <x-slot name="title">Comunicados</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Comunicados</h2>
                <p class="mt-1 text-sm text-gray-500">Avisos da diretoria. Confirme a leitura dos que pedem “Li e estou ciente”.</p>
            </div>
            @if ($manages)
                <a href="{{ route('announcements.create') }}" class="btn-primary">+ Novo comunicado</a>
            @endif
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-4xl mx-auto space-y-4 px-4 sm:px-6 lg:px-8">
            @forelse ($items as $a)
                <a href="{{ route('announcements.show', $a) }}"
                   @class(['card block rounded-lg p-5 transition hover:shadow-md', 'border-l-4 border-indigo-500' => $a->requires_ack && ! $a->read_by_me])>
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <h3 class="font-semibold text-gray-900">{{ $a->title }}</h3>
                        <div class="flex gap-2 text-xs">
                            @if ($a->requires_ack && ! $a->read_by_me)
                                <span class="badge bg-indigo-100 text-indigo-800">Confirmar leitura</span>
                            @elseif ($a->read_by_me)
                                <span class="badge bg-green-100 text-green-800">✓ Lido</span>
                            @endif
                            @if ($manages)
                                <span class="badge bg-gray-100 text-gray-700">{{ $a->readers_count }} leitura(s)</span>
                            @endif
                        </div>
                    </div>
                    <p class="mt-1 line-clamp-2 text-sm text-gray-600">{{ Str::limit(preg_replace('/\s+/', ' ', $a->body), 220) }}</p>
                    <p class="mt-2 text-xs text-gray-400">{{ $a->creator?->name ?? 'Diretoria' }} · {{ $a->published_at?->format('d/m/Y H:i') }} · para {{ $a->audienceLabel() }}</p>
                </a>
            @empty
                <div class="card rounded-lg p-12 text-center text-sm text-gray-500">Nenhum comunicado por enquanto.</div>
            @endforelse
            {{ $items->links() }}
        </div>
    </div>
</x-app-layout>
