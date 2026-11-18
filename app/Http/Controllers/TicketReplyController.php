<?php

namespace App\Http\Controllers;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketTimeEntry;
use App\Services\TicketReplyService;
use App\Support\AttachmentRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class TicketReplyController extends Controller
{
    public function __construct(private TicketReplyService $replies) {}

    public function store(Request $request, Ticket $ticket): RedirectResponse
    {
        Gate::authorize('reply', $ticket);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:10000'],
            'is_internal' => ['sometimes', 'boolean'],
            'status' => ['nullable', Rule::enum(TicketStatus::class)->only(TicketStatus::manageable())],
            // Tempo gasto junto com a resposta (opcional, só a equipe)
            'time_spent' => ['nullable', 'string', 'max:20', function (string $attribute, mixed $value, \Closure $fail) {
                $minutes = TicketTimeEntry::parse((string) $value);
                if ($minutes === null || $minutes > 24 * 60) {
                    $fail('Informe o tempo como 45min, 1h30, 1:30 ou 2h (máximo 24h).');
                }
            }],
        ] + AttachmentRules::rules(), [], ['time_spent' => 'tempo gasto']);

        $user = $request->user();

        $reply = $this->replies->reply(
            ticket: $ticket,
            user: $user,
            body: $data['body'],
            internal: (bool) ($data['is_internal'] ?? false),
            newStatus: ! empty($data['status']) ? TicketStatus::from($data['status']) : null,
            files: $request->file('attachments'),
        );

        if (filled($data['time_spent'] ?? null) && $user->can('logTime', $ticket)) {
            $ticket->timeEntries()->create([
                'user_id' => $user->id,
                'minutes' => TicketTimeEntry::parse($data['time_spent']),
                'worked_on' => today(),
                'description' => $reply->is_internal ? 'Nota interna' : 'Resposta ao chamado',
            ]);
        }

        return redirect()->to(route('tickets.show', $ticket).'#resposta-'.$reply->id)
            ->with('status', $reply->is_internal ? 'Nota interna adicionada.' : 'Resposta enviada.');
    }
}
