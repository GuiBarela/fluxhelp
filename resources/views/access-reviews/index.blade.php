<x-app-layout>
    <x-slot name="title">Revisão de acessos</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Revisão de acessos</h2>
                <p class="mt-1 text-sm text-gray-500">A cada trimestre, o gestor de cada setor confirma quem ainda deve ter os acessos do painel. O histórico fica guardado como evidência.</p>
            </div>
            @if (Auth::user()->isAdmin())
                <form method="POST" action="{{ route('access-reviews.start') }}" onsubmit="return confirm('Abrir a revisão deste trimestre agora e avisar os gestores por e-mail?')">
                    @csrf
                    <button class="btn-secondary">Abrir revisão do trimestre agora</button>
                </form>
            @endif
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto space-y-8 px-4 sm:px-6 lg:px-8">
            <section class="card overflow-hidden rounded-lg">
                <h3 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Pendentes</h3>
                @forelse ($pending as $review)
                    <a href="{{ route('access-reviews.show', $review) }}" class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-50 px-5 py-3 text-sm last:border-0 hover:bg-gray-50">
                        <span><b>{{ $review->groupName() }}</b> <span class="text-gray-500">· {{ $review->period }} · {{ $review->items_count }} pessoa(s) · revisor: {{ $review->reviewer?->name ?? 'administradores' }}</span></span>
                        <span @class(['text-xs', 'font-semibold text-red-600' => $review->isOverdue(), 'text-gray-500' => ! $review->isOverdue()])>prazo {{ $review->due_at->format('d/m/Y') }}</span>
                    </a>
                @empty
                    <p class="px-5 py-8 text-center text-sm text-gray-500">Nenhuma revisão pendente. 🎉</p>
                @endforelse
            </section>

            <section class="card overflow-hidden rounded-lg">
                <h3 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Concluídas</h3>
                @forelse ($done as $review)
                    <a href="{{ route('access-reviews.show', $review) }}" class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-50 px-5 py-3 text-sm last:border-0 hover:bg-gray-50">
                        <span>{{ $review->groupName() }} <span class="text-gray-500">· {{ $review->period }} · por {{ $review->completedBy?->name }} em {{ $review->completed_at->format('d/m/Y') }}</span></span>
                        <span class="text-xs {{ $review->removed_count ? 'text-amber-700' : 'text-green-700' }}">
                            {{ $review->removed_count ? "{$review->removed_count} de {$review->items_count} para remover" : "{$review->items_count} mantido(s)" }}
                        </span>
                    </a>
                @empty
                    <p class="px-5 py-8 text-center text-sm text-gray-500">Nenhuma ainda.</p>
                @endforelse
            </section>
        </div>
    </div>
</x-app-layout>
