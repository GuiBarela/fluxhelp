<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Support\AttachmentRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Único caminho para abrir chamados (site, catálogo de serviços e chamados recorrentes):
 * cria o chamado, registra anexos e acompanhantes, aplica a atribuição automática e avisa.
 */
class TicketOpener
{
    public function __construct(
        private TicketNotifier $notifier,
        private TicketAutoAssigner $assigner,
        private TeamsNotifier $teams,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes  campos do chamado (title, description, category_id, priority...)
     * @param  array<UploadedFile>|null  $files
     * @param  list<int>  $watcherIds  acompanhantes (CC)
     */
    public function open(
        User $requester,
        array $attributes,
        ?array $files = null,
        array $watcherIds = [],
        string $event = 'Chamado aberto',
        ?User $openedBy = null,
    ): Ticket {
        $ticket = DB::transaction(function () use ($requester, $attributes, $files, $watcherIds, $event, $openedBy) {
            $ticket = Ticket::create(['requester_id' => $requester->id] + $attributes);

            AttachmentRules::store($files, $ticket, $openedBy ?? $requester);
            $ticket->watchers()->sync(array_values(array_diff(array_unique($watcherIds), [$requester->id])));
            $ticket->logEvent($openedBy ?? $requester, $event);

            return $ticket;
        });

        if ($ticket->status === TicketStatus::AguardandoAprovacao) {
            $this->notifier->approvalRequested($ticket);
        } else {
            $this->sendToTeam($ticket);
        }

        return $ticket;
    }

    /**
     * O chamado entrou na fila da TI (na abertura ou depois de aprovado):
     * atribuição automática pela categoria + avisos para o solicitante e a equipe.
     */
    public function sendToTeam(Ticket $ticket, bool $confirmToRequester = true): void
    {
        $assignee = $this->assigner->assign($ticket);

        $this->notifier->created($ticket, $confirmToRequester);
        $this->teams->urgentTicket($ticket);

        if ($assignee) {
            $this->notifier->autoAssigned($ticket);
        }
    }
}
