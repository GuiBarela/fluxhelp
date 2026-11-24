<x-guest-layout>
    <div class="space-y-4" x-data="{ rating: {{ $nota }}, hover: 0 }">
        <div>
            <p class="text-xs text-gray-500">Chamado {{ $ticket->number }}</p>
            <h1 class="text-lg font-semibold text-gray-900">{{ $ticket->title }}</h1>
        </div>

        @switch ($state)
            @case('obrigado')
                <div class="rounded-md border border-green-200 bg-green-50 p-4 text-sm text-green-900">
                    <p class="text-2xl text-amber-400">{{ str_repeat('★', $ticket->rating) }}<span class="text-gray-300">{{ str_repeat('★', 5 - $ticket->rating) }}</span></p>
                    <p class="mt-1 font-medium">Obrigado pela avaliação!</p>
                    @if ($ticket->status === \App\Enums\TicketStatus::Fechado)<p>O chamado está encerrado. Se o problema voltar, abra um novo citando {{ $ticket->number }}.</p>@endif
                </div>
                @break

            @case('avaliado')
                <p class="rounded-md border border-gray-200 bg-gray-50 p-4 text-sm text-gray-700">Este chamado já foi avaliado ({{ $ticket->rating }}/5). Obrigado!</p>
                @break

            @case('reaberto')
                <p class="rounded-md border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">Este chamado voltou para a equipe de TI e ainda está em atendimento. Você poderá avaliar quando ele for solucionado.</p>
                @break

            @case('pendente')
                <p class="rounded-md border border-gray-200 bg-gray-50 p-4 text-sm text-gray-700">Não é possível avaliar este chamado agora.</p>
                @break

            @default
                <form method="POST" action="{{ $action }}" class="space-y-4">
                    @csrf
                    <p class="text-sm text-gray-700">
                        @if ($ticket->status === \App\Enums\TicketStatus::Resolvido)
                            Ao enviar, você <b>confirma que o problema foi resolvido</b> e o chamado é encerrado.
                        @else
                            Como foi o atendimento?
                        @endif
                    </p>
                    <div class="flex items-center gap-1" @mouseleave="hover = 0">
                        @for ($i = 1; $i <= 5; $i++)
                            <label class="cursor-pointer text-4xl leading-none transition" :class="(hover || rating) >= {{ $i }} ? 'text-amber-400' : 'text-gray-300'" @mouseenter="hover = {{ $i }}">
                                <input type="radio" name="rating" value="{{ $i }}" class="sr-only" x-model.number="rating" @checked($i === $nota) aria-label="{{ $i }} de 5">★
                            </label>
                        @endfor
                        <span class="ms-2 text-sm text-gray-500" x-text="['', 'Ruim', 'Regular', 'Bom', 'Muito bom', 'Excelente'][hover || rating]"></span>
                    </div>
                    <div>
                        <label for="rating_comment" class="form-label">Comentário (opcional)</label>
                        <textarea id="rating_comment" name="rating_comment" rows="3" maxlength="1000" class="form-control" placeholder="O que foi bom ou o que poderia melhorar?"></textarea>
                    </div>
                    <button class="btn-primary w-full">Enviar avaliação</button>
                </form>
        @endswitch
    </div>
</x-guest-layout>
