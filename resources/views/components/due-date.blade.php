@props(['ticket'])

@if ($ticket->status === \App\Enums\TicketStatus::AguardandoAprovacao)
    <span class="text-sm text-yellow-700" title="O prazo começa a contar depois da aprovação">Após aprovação</span>
@elseif ($ticket->due_at && $ticket->status->isActive() && $ticket->isSlaPaused())
    <span class="whitespace-nowrap text-sm text-purple-700" title="Prazo pausado enquanto aguarda o usuário (vencimento original {{ $ticket->due_at->format('d/m/Y H:i') }})">⏸ Pausado</span>
@elseif ($ticket->due_at && $ticket->status->isActive())
    <span @class([
        'whitespace-nowrap text-sm',
        'font-semibold text-red-600' => $ticket->isOverdue(),
        'text-amber-600' => ! $ticket->isOverdue() && $ticket->due_at->diffInHours(now(), true) < 4,
        'text-gray-600' => ! $ticket->isOverdue() && $ticket->due_at->diffInHours(now(), true) >= 4,
    ]) title="Vence em {{ $ticket->due_at->format('d/m/Y H:i') }} (contando só o horário de expediente)">
        @if ($ticket->isOverdue())
            Atrasado {{ $ticket->due_at->diffForHumans(short: true) }}
        @else
            {{ $ticket->due_at->diffForHumans(short: true) }}
        @endif
    </span>
@else
    <span class="text-sm text-gray-400">—</span>
@endif
