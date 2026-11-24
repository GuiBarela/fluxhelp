<?php

namespace App\Http\Controllers;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

/**
 * Avaliação pelo link do e-mail (sem precisar entrar no painel).
 * O link é assinado e vale 15 dias. Abrir o link NÃO grava nada — filtros de e-mail
 * (ex.: Microsoft Safe Links) visitam os links sozinhos; a nota só é gravada no "Enviar".
 * Se o chamado estava "Resolvido", avaliar também confirma a solução e fecha.
 */
class TicketRatingController extends Controller
{
    public function show(Request $request, Ticket $ticket, int $nota): View
    {
        abort_unless($nota >= 1 && $nota <= 5, 404);

        return view('tickets.rate', [
            'ticket' => $ticket,
            'nota' => $nota,
            'state' => $this->state($ticket),
            'action' => URL::temporarySignedRoute('ratings.store', now()->addHour(), ['ticket' => $ticket->id]),
        ]);
    }

    public function store(Request $request, Ticket $ticket): View|RedirectResponse
    {
        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'rating_comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $saved = DB::transaction(function () use ($ticket, $data) {
            $locked = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            if ($this->state($locked) !== 'ok') {
                return false;
            }

            $description = "Avaliado por e-mail ({$data['rating']}/5)";
            if ($locked->status === TicketStatus::Resolvido) {
                $locked->transitionTo(TicketStatus::Fechado);
                $description = "Solicitante confirmou a solução por e-mail e fechou o chamado (avaliação: {$data['rating']}/5)";
            }

            $locked->rating = (int) $data['rating'];
            $locked->rating_comment = filled($data['rating_comment'] ?? null) ? trim($data['rating_comment']) : null;
            $locked->rated_at = now();
            $locked->save();
            $locked->logEvent($locked->requester, $description);

            return true;
        });

        return view('tickets.rate', [
            'ticket' => $ticket->refresh(),
            'nota' => (int) $data['rating'],
            'state' => $saved ? 'obrigado' : $this->state($ticket),
            'action' => null,
        ]);
    }

    /** ok = pode avaliar | avaliado = já tem nota | reaberto = voltou para a TI | pendente = ainda em atendimento */
    private function state(Ticket $ticket): string
    {
        return match (true) {
            $ticket->rating !== null => 'avaliado',
            in_array($ticket->status, [TicketStatus::Resolvido, TicketStatus::Fechado], true) => 'ok',
            $ticket->resolved_at === null && $ticket->closed_at === null && $ticket->status->isActive() => 'reaberto',
            default => 'pendente',
        };
    }
}
