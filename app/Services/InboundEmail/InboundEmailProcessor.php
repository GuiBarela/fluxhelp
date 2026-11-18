<?php

namespace App\Services\InboundEmail;

use App\Models\Ticket;
use App\Models\TicketReply;
use App\Models\User;
use App\Services\TicketReplyService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Transforma um e-mail recebido em resposta de chamado.
 *
 * Regras de segurança:
 *  - o chamado é identificado pelos cabeçalhos que NÓS colocamos (References) ou pelo nº no assunto;
 *  - só aceita e-mail vindo do solicitante do chamado ou de alguém da equipe de TI (conta ativa);
 *  - respostas automáticas ("ausente do escritório") e e-mails repetidos são ignorados;
 *  - resposta por e-mail é sempre pública (nunca vira nota interna).
 *
 * Observação: o remetente de um e-mail pode ser falsificado. Por isso a conferência do
 * remetente é uma proteção básica; a proteção real é o servidor de e-mail da empresa
 * (SPF/DKIM/DMARC) rejeitar remetentes forjados.
 */
class InboundEmailProcessor
{
    public function __construct(
        private ReplyParser $parser,
        private TicketReplyService $replies,
    ) {}

    /** @return array{status: 'registrado'|'ignorado', motivo: string, reply?: TicketReply} */
    public function process(InboundMessage $email): array
    {
        // Evita loop: um e-mail do próprio painel que caia na caixa de chamados nunca vira resposta.
        if ($email->sentBySystem) {
            return $this->ignore($email, 'e-mail enviado pelo próprio painel');
        }

        if ($email->isAutoReply) {
            return $this->ignore($email, 'resposta automática');
        }

        if ($email->messageId && TicketReply::where('email_message_id', $email->messageId)->exists()) {
            return $this->ignore($email, 'e-mail já processado');
        }

        $ticket = $this->findTicket($email);
        if (! $ticket) {
            return $this->ignore($email, 'não foi possível identificar o chamado');
        }

        $user = User::whereRaw('LOWER(email) = ?', [Str::lower(trim($email->fromEmail))])->first();
        if (! $user || ! $user->active) {
            return $this->ignore($email, "remetente {$email->fromEmail} não tem conta ativa");
        }

        if ($user->id !== $ticket->requester_id && ! $user->isStaff() && ! $ticket->watchers()->whereKey($user->id)->exists()) {
            return $this->ignore($email, "remetente {$email->fromEmail} não participa do chamado {$ticket->number}");
        }

        if ($ticket->status->isFinal()) {
            return $this->ignore($email, "chamado {$ticket->number} está fechado");
        }

        $body = $this->parser->extract($email->text, $email->html);
        if ($body === '' && empty($email->attachments)) {
            return $this->ignore($email, 'mensagem vazia');
        }

        $reply = $this->replies->reply(
            ticket: $ticket,
            user: $user,
            body: $body !== '' ? Str::limit($body, 10000, '…') : '(anexo enviado por e-mail)',
            rawFiles: array_slice($email->attachments, 0, 10),
            via: 'email',
            emailMessageId: $email->messageId,
        );

        Log::info("E-mail registrado no chamado {$ticket->number}", ['de' => $email->fromEmail, 'resposta' => $reply->id]);

        return ['status' => 'registrado', 'motivo' => "chamado {$ticket->number}", 'reply' => $reply];
    }

    private function findTicket(InboundMessage $email): ?Ticket
    {
        // 1) Cabeçalhos In-Reply-To/References com o identificador que colocamos nos nossos e-mails
        foreach ($email->references as $ref) {
            if (preg_match('/chamado-(\d+)[.@]/i', $ref, $m)) {
                return Ticket::find((int) $m[1]);
            }
        }

        // 2) Número no assunto: "Re: [Chamado #00042] ..."
        if (preg_match('/chamado\s*#?0*(\d+)/i', $email->subject, $m)) {
            return Ticket::find((int) $m[1]);
        }

        return null;
    }

    private function ignore(InboundMessage $email, string $reason): array
    {
        Log::notice("E-mail ignorado: {$reason}", ['de' => $email->fromEmail, 'assunto' => $email->subject]);

        return ['status' => 'ignorado', 'motivo' => $reason];
    }
}
