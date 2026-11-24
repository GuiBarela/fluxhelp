<x-app-layout>
    <x-slot name="title">Notificações</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Notificações</h2>
                <p class="mt-1 text-sm text-gray-500">Os mesmos avisos que chegam por e-mail. Somem da contagem quando você abre o chamado.</p>
            </div>
            @if (Auth::user()->unreadNotifications()->exists())
                <form method="POST" action="{{ route('notifications.read-all') }}">
                    @csrf
                    <button class="btn-secondary">Marcar todas como lidas</button>
                </form>
            @endif
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-4xl mx-auto space-y-4 px-4 sm:px-6 lg:px-8">
            <div class="card overflow-hidden rounded-lg">
                @forelse ($notifications as $n)
                    <a href="{{ route('notifications.open', $n->id) }}" @class([
                        'flex items-start gap-3 border-b border-gray-100 px-5 py-3 last:border-0 hover:bg-gray-50',
                        'bg-indigo-50/50' => ! $n->read_at,
                    ])>
                        <span @class(['mt-1.5 h-2 w-2 shrink-0 rounded-full', 'bg-indigo-500' => ! $n->read_at, 'bg-transparent' => $n->read_at])></span>
                        <span class="min-w-0 flex-1">
                            <span @class(['block text-sm', 'font-semibold text-gray-900' => ! $n->read_at, 'text-gray-700' => $n->read_at])>{{ $n->data['title'] ?? 'Aviso' }}</span>
                            @if (! empty($n->data['text']))<span class="block truncate text-xs text-gray-500">{{ $n->data['text'] }}</span>@endif
                        </span>
                        <time class="shrink-0 text-xs text-gray-400" title="{{ $n->created_at->format('d/m/Y H:i') }}">{{ $n->created_at->diffForHumans(short: true) }}</time>
                    </a>
                @empty
                    <p class="px-5 py-12 text-center text-sm text-gray-500">Nenhuma notificação ainda. 🔔</p>
                @endforelse
            </div>

            {{ $notifications->links() }}
        </div>
    </div>
</x-app-layout>
