<x-app-layout>
    <x-slot name="title">Aprovações</x-slot>
    <x-slot name="header">
        <div>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Aprovações</h2>
            <p class="mt-1 text-sm text-gray-500">Solicitações do catálogo que esperam a sua decisão antes de ir para a TI.</p>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <x-input-error :messages="$errors->get('decision')" />

            @forelse ($pending as $ticket)
                <article class="card rounded-lg p-5" x-data="{ recusar: {{ old('decision') === 'recusar' ? 'true' : 'false' }} }">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <a href="{{ route('tickets.show', $ticket) }}" class="font-semibold text-gray-900 hover:text-indigo-700">
                                <span class="text-gray-400">{{ $ticket->number }}</span> {{ $ticket->title }}
                            </a>
                            <p class="text-sm text-gray-500">
                                {{ $ticket->requester->name }}{{ $ticket->requester->sector ? ' · '.$ticket->requester->sector->name : '' }}
                                · pedido {{ $ticket->created_at->diffForHumans() }}
                            </p>
                        </div>
                        <x-status-badge :status="$ticket->status" />
                    </div>

                    <div class="mt-3 whitespace-pre-line rounded-md bg-gray-50 p-3 text-sm text-gray-800">{{ $ticket->description }}</div>

                    <form method="POST" action="{{ route('approvals.decide', $ticket) }}" class="mt-4 space-y-3">
                        @csrf
                        <textarea name="comment" rows="2" maxlength="2000" class="form-control"
                                  :placeholder="recusar ? 'Motivo da recusa (obrigatório)' : 'Comentário para quem pediu (opcional)'">{{ old('comment') }}</textarea>
                        <x-input-error :messages="$errors->get('comment')" />
                        <div class="flex flex-wrap justify-end gap-2">
                            <button name="decision" value="recusar" @click="recusar = true" class="btn border border-red-300 bg-white text-red-700 hover:bg-red-50">✕ Recusar</button>
                            <button name="decision" value="aprovar" class="btn bg-green-600 text-white hover:bg-green-700">✓ Aprovar e enviar para a TI</button>
                        </div>
                    </form>
                </article>
            @empty
                <div class="card rounded-lg p-10 text-center text-sm text-gray-500">Nada esperando a sua aprovação. 🎉</div>
            @endforelse

            @if ($decided->isNotEmpty())
                <section class="card overflow-hidden rounded-lg">
                    <h3 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Suas últimas decisões</h3>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach ($decided as $ticket)
                            <li class="flex flex-wrap items-center justify-between gap-2 px-5 py-3">
                                <a href="{{ route('tickets.show', $ticket) }}" class="min-w-0 hover:text-indigo-700">
                                    <span class="text-gray-400">{{ $ticket->number }}</span> {{ $ticket->title }} <span class="text-gray-500">· {{ $ticket->requester->name }}</span>
                                </a>
                                <span class="text-xs text-gray-500">
                                    {{ $ticket->status === \App\Enums\TicketStatus::Recusado ? 'Recusada' : 'Aprovada' }} em {{ $ticket->approval_decided_at->format('d/m H:i') }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>
    </div>
</x-app-layout>
