<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\User;

/**
 * Atribui um chamado novo conforme a regra da categoria dele
 * (Gestão → Categorias de chamado): técnico fixo ou quem tem menos chamados em aberto.
 */
class TicketAutoAssigner
{
    /** Devolve quem recebeu o chamado (ou null se a regra for manual / ninguém disponível). */
    public function assign(Ticket $ticket): ?User
    {
        $category = $ticket->category;

        if ($ticket->assignee_id !== null || $category === null) {
            return null;
        }

        $assignee = match ($category->assignment_mode) {
            'fixo' => $this->fixed($category->default_assignee_id),
            'equilibrado' => $this->leastBusy(),
            default => null,
        };

        if ($assignee === null) {
            return null;
        }

        $ticket->assignee_id = $assignee->id;
        $ticket->save();
        $ticket->logEvent(null, "Atribuído automaticamente a {$assignee->name} (regra da categoria {$category->name})");

        return $assignee;
    }

    /** Técnico escolhido na categoria, se ainda estiver ativo e na equipe. */
    private function fixed(?int $userId): ?User
    {
        return $userId ? User::staff()->find($userId) : null;
    }

    /** Quem da equipe tem menos chamados em atendimento (empate: quem está há mais tempo na equipe). */
    private function leastBusy(): ?User
    {
        return User::staff()
            ->withCount(['assignedTickets as open_tickets_count' => fn ($q) => $q->active()])
            ->orderBy('open_tickets_count')
            ->orderBy('id')
            ->first();
    }
}
