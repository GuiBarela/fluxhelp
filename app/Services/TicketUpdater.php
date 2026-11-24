<?php

namespace App\Services;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Asset;
use App\Models\Category;
use App\Models\Problem;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Alterações da equipe num chamado (status, prioridade, categoria, responsável, equipamento,
 * problema): registra no histórico, recalcula o prazo quando precisa e avisa quem deve saber.
 * Usado pela tela do chamado ("Gerenciar") e pelas ações em lote da lista.
 *
 * Só muda o que vier em $changes (chave ausente = não mexe).
 */
class TicketUpdater
{
    public function __construct(private TicketNotifier $notifier) {}

    /**
     * @param  array{status?: TicketStatus, priority?: TicketPriority, category_id?: ?int, assignee_id?: ?int, asset_id?: ?int, problem_id?: ?int}  $changes
     * @return bool se algo mudou
     */
    public function apply(Ticket $ticket, User $user, array $changes): bool
    {
        $status = $changes['status'] ?? $ticket->status;
        $statusChanged = array_key_exists('status', $changes) && $status !== $ticket->status;
        $assigneeChanged = array_key_exists('assignee_id', $changes) && (int) $changes['assignee_id'] !== (int) $ticket->assignee_id;
        $previousAssigneeId = $ticket->assignee_id;

        DB::transaction(function () use ($ticket, $user, $changes, $status, $statusChanged, $assigneeChanged) {
            if ($statusChanged) {
                $ticket->logEvent($user, "Status alterado de “{$ticket->status->label()}” para “{$status->label()}”");
                $ticket->transitionTo($status);
            }

            if (array_key_exists('priority', $changes) && $changes['priority'] !== $ticket->priority) {
                $ticket->logEvent($user, "Prioridade alterada de {$ticket->priority->label()} para {$changes['priority']->label()}");
                $ticket->priority = $changes['priority'];
                // Recalcula o prazo (horário de expediente) com o SLA da nova prioridade.
                $ticket->recalculateDueDate();
            }

            if (array_key_exists('category_id', $changes) && (int) $changes['category_id'] !== (int) $ticket->category_id) {
                $hadOwnSla = (bool) $ticket->category?->sla_hours;
                $ticket->category_id = $changes['category_id'];
                $ticket->unsetRelation('category');
                $ticket->logEvent($user, 'Categoria alterada para '.(Category::find($changes['category_id'])?->name ?? '—'));

                // Categoria com prazo próprio (antes ou agora): o prazo é recalculado.
                if (($hadOwnSla || $ticket->category?->sla_hours) && $ticket->status->isActive()) {
                    $ticket->recalculateDueDate();
                }
            }

            if (array_key_exists('asset_id', $changes) && (int) $changes['asset_id'] !== (int) $ticket->asset_id) {
                $ticket->asset_id = $changes['asset_id'];
                $asset = Asset::find($ticket->asset_id);
                $ticket->logEvent($user, $asset ? 'Equipamento vinculado: '.$asset->label() : 'Equipamento desvinculado');
                $asset?->logEvent($user, "Chamado {$ticket->number} vinculado: {$ticket->title}");
            }

            if (array_key_exists('problem_id', $changes) && (int) $changes['problem_id'] !== (int) $ticket->problem_id) {
                $ticket->problem_id = $changes['problem_id'];
                $problem = Problem::find($ticket->problem_id);
                $ticket->logEvent($user, $problem ? "Vinculado ao problema {$problem->number}: {$problem->title}" : 'Desvinculado do problema');
            }

            if ($assigneeChanged) {
                $ticket->assignee_id = $changes['assignee_id'];
                $ticket->logEvent($user, $changes['assignee_id']
                    ? 'Responsável definido: '.User::find($changes['assignee_id'])->name
                    : 'Responsável removido');
            }

            $ticket->save();
        });

        $ticket->refresh();

        if ($statusChanged) {
            $this->notifier->statusChanged($ticket, $user);
        }
        if ($assigneeChanged) {
            $this->notifier->assigned($ticket, $user, $previousAssigneeId);
        }

        return $ticket->wasChanged() || $statusChanged || $assigneeChanged;
    }
}
