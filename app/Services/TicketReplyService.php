<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketReply;
use App\Models\User;
use App\Support\AttachmentRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Registra uma resposta no chamado — usada pelo site e pelas respostas por e-mail,
 * para que as duas sigam exatamente as mesmas regras de status e notificação.
 */
class TicketReplyService
{
    public function __construct(private TicketNotifier $notifier) {}

    /**
     * @param  array<UploadedFile>|null  $files  anexos enviados pelo site
     * @param  array<array{name:string,content:string,mime:?string}>  $rawFiles  anexos vindos de e-mail
     */
    public function reply(
        Ticket $ticket,
        User $user,
        string $body,
        bool $internal = false,
        ?TicketStatus $newStatus = null,
        ?array $files = null,
        array $rawFiles = [],
        string $via = 'web',
        ?string $emailMessageId = null,
    ): TicketReply {
        // Só a equipe pode criar nota interna ou mudar status pela resposta.
        $internal = $internal && $user->isStaff();
        $newStatus = $user->isStaff() ? $newStatus : null;
        $statusBefore = $ticket->status;

        $reply = DB::transaction(function () use ($ticket, $user, $body, $internal, $newStatus, $files, $rawFiles, $via, $emailMessageId) {
            $reply = $ticket->replies()->create([
                'user_id' => $user->id,
                'body' => $body,
                'is_internal' => $internal,
                'via' => $via,
                'email_message_id' => $emailMessageId,
            ]);

            AttachmentRules::store($files, $ticket, $user, $reply);
            foreach ($rawFiles as $file) {
                AttachmentRules::storeRaw($file['name'], $file['content'], $file['mime'] ?? null, $ticket, $user, $reply);
            }

            if ($user->isStaff()) {
                // Primeira resposta pública da TI: conta para o prazo de primeira resposta.
                if (! $internal && $ticket->first_response_at === null && $user->id !== $ticket->requester_id) {
                    $ticket->first_response_at = now();
                }

                // Primeira resposta pública de um técnico: assume o chamado automaticamente.
                if (! $internal && ! $ticket->assignee_id) {
                    $ticket->assignee_id = $user->id;
                    $ticket->logEvent($user, "{$user->name} assumiu o chamado");
                }

                $target = $newStatus ?? ($ticket->status === TicketStatus::Aberto && ! $internal ? TicketStatus::EmAndamento : null);
            } else {
                // Solicitante respondeu: volta para a fila da equipe (reabre se estava resolvido).
                $target = in_array($ticket->status, [TicketStatus::AguardandoUsuario, TicketStatus::Resolvido], true)
                    ? ($ticket->assignee_id ? TicketStatus::EmAndamento : TicketStatus::Aberto)
                    : null;
            }

            if ($target && $target !== $ticket->status) {
                $ticket->logEvent($user, "Status alterado de “{$ticket->status->label()}” para “{$target->label()}”");
                $ticket->transitionTo($target);
            }

            $ticket->touch(); // salva as alterações e atualiza updated_at

            return $reply;
        });

        $statusChanged = $ticket->status !== $statusBefore;

        // Resposta pública: um único e-mail já leva a mensagem e o novo status (ex.: "solucionado").
        $this->notifier->replied($reply, $statusChanged ? $ticket->status : null);

        // Nota interna não chega ao solicitante, então a mudança de status é avisada à parte.
        if ($statusChanged && $internal) {
            $this->notifier->statusChanged($ticket, $user);
        }

        return $reply;
    }
}
