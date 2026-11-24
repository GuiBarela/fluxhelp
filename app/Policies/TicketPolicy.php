<?php

namespace App\Policies;

use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\User;
use App\Support\Delegation;

class TicketPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    /** Equipe vê tudo; os demais veem o que abriram, acompanham (CC) ou precisam aprovar. */
    public function view(User $user, Ticket $ticket): bool
    {
        return $user->isStaff()
            || $ticket->requester_id === $user->id
            || Delegation::canActAs($user, $ticket->approver_id)
            || $ticket->watchers()->whereKey($user->id)->exists();
    }

    /** Aprovar ou recusar uma solicitação do catálogo. */
    public function approve(User $user, Ticket $ticket): bool
    {
        return $ticket->canBeApprovedBy($user);
    }

    /** Incluir/remover acompanhantes: quem abriu o chamado ou a equipe. */
    public function manageWatchers(User $user, Ticket $ticket): bool
    {
        return ($user->isStaff() || $ticket->requester_id === $user->id) && ! $ticket->status->isFinal();
    }

    /** Apontar horas: só a equipe de atendimento. */
    public function logTime(User $user, Ticket $ticket): bool
    {
        return $user->isStaff();
    }

    public function create(User $user): bool
    {
        return true;
    }

    /** Chamados fechados não recebem novas respostas. */
    public function reply(User $user, Ticket $ticket): bool
    {
        return $this->view($user, $ticket) && ! $ticket->status->isFinal();
    }

    /** Alterar status, prioridade, categoria e responsável. */
    public function manage(User $user, Ticket $ticket): bool
    {
        // Enquanto espera aprovação, a TI não mexe: senão pularia a aprovação.
        return $user->isStaff() && ! $ticket->isAwaitingApproval();
    }

    public function downloadAttachment(User $user, Ticket $ticket, TicketAttachment $attachment): bool
    {
        if (! $this->view($user, $ticket) || $attachment->ticket_id !== $ticket->id) {
            return false;
        }

        // Anexo de nota interna: só a equipe.
        return ! $attachment->reply?->is_internal || $user->isStaff();
    }
}
