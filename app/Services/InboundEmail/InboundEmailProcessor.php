<?php

namespace App\Services\InboundEmail;

use App\Enums\Permission;
use App\Enums\TicketPriority;
use App\Models\Category;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\TicketReply;
use App\Models\User;
use App\Services\TicketOpener;
use App\Services\TicketReplyService;
use App\Support\AttachmentRules;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Transforma um e-mail recebido em resposta de chamado — ou, se for um e-mail novo
 * (e a opção estiver ligada), em um chamado novo aberto em nome de quem mandou.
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
        private TicketOpener $opener,
    ) {}

    /** Abrir chamado com e-mail novo está ligado? (Configurações de atendimento) */
    public static function createsTickets(): bool
    {
        return (bool) Setting::get('inbound.criar_chamados', true);
    }

    /** @return array{status: 'registrado'|'criado'|'ignorado', motivo: string, reply?: TicketReply, ticket?: Ticket} */
    public function process(InboundMessage $email): array
    {
        // Evita loop: um e-mail do próprio painel que caia na caixa de chamados nunca vira resposta.
        if ($email->sentBySystem) {
            return $this->ignore($email, 'e-mail enviado pelo próprio painel');
        }

        if ($email->isAutoReply) {
            return $this->ignore($email, 'resposta automática');
        }

        if ($email->messageId && (TicketReply::where('email_message_id', $email->messageId)->exists()
            || Ticket::where('source_message_id', $email->messageId)->exists())) {
            return $this->ignore($email, 'e-mail já processado');
        }

        $ticket = $this->findTicket($email);
        $user = User::whereRaw('LOWER(email) = ?', [Str::lower(trim($email->fromEmail))])->first();

        if (! $ticket) {
            // E-mail novo (não é resposta a um chamado): abre um chamado, se a opção estiver ligada.
            return self::createsTickets()
                ? $this->open($email, $user)
                : $this->ignore($email, 'não foi possível identificar o chamado');
        }

        if (! $user || ! $user->active) {
            return $this->ignore($email, "remetente {$email->fromEmail} não tem conta ativa");
        }

        if ($user->id !== $ticket->requester_id && ! $user->isStaff() && ! $ticket->watchers()->whereKey($user->id)->exists()) {
            return $this->ignore($email, "remetente {$email->fromEmail} não participa do chamado {$ticket->number}");
        }

        if ($ticket->status->isFinal()) {
            // Respondeu um chamado já encerrado: quem abriu ganha um chamado novo citando o antigo.
            return self::createsTickets() && $user->id === $ticket->requester_id
                ? $this->open($email, $user, $ticket)
                : $this->ignore($email, "chamado {$ticket->number} está fechado");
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

    /**
     * Abre um chamado a partir do e-mail. Só para quem tem conta ativa e pode abrir chamados:
     * e-mail de fora da empresa é ignorado (não vira chamado de spam).
     */
    private function open(InboundMessage $email, ?User $user, ?Ticket $previous = null): array
    {
        if (! $user || ! $user->active) {
            return $this->ignore($email, "remetente {$email->fromEmail} não tem conta ativa (e-mail novo não vira chamado)");
        }
        if (! $user->hasPermission(Permission::TicketsOpen)) {
            return $this->ignore($email, "remetente {$email->fromEmail} não pode abrir chamados");
        }

        $body = $this->parser->extract($email->text, $email->html);
        if ($body === '' && empty($email->attachments)) {
            return $this->ignore($email, 'mensagem vazia');
        }

        // Assunto sem "RE:", "ENC:", "[Chamado #00042]"...
        $title = trim(preg_replace(['/^\s*((re|res|enc|fw|fwd|tr)\s*:\s*)+/i', '/\[?chamado\s*#?\d+\]?/i'], '', $email->subject));
        $title = Str::limit($title !== '' ? $title : 'Chamado aberto por e-mail', 150, '…');

        $description = ($body !== '' ? Str::limit($body, 10000, '…') : '(anexo enviado por e-mail)')
            .($previous ? "\n\n(Resposta por e-mail ao chamado {$previous->number}, que já estava encerrado.)" : '');

        $ticket = $this->opener->open(
            requester: $user,
            attributes: [
                'title' => $title,
                'description' => $description,
                'category_id' => Category::active()->find(Setting::get('inbound.categoria'))?->id,
                'priority' => TicketPriority::Media,
                'source_message_id' => $email->messageId,
            ],
            event: $previous ? "Aberto por e-mail (resposta ao chamado encerrado {$previous->number})" : 'Aberto por e-mail',
        );

        foreach (array_slice($email->attachments, 0, 10) as $file) {
            AttachmentRules::storeRaw($file['name'], $file['content'], $file['mime'] ?? null, $ticket, $user);
        }

        Log::info("E-mail virou o chamado {$ticket->number}", ['de' => $email->fromEmail]);

        return ['status' => 'criado', 'motivo' => "novo chamado {$ticket->number}", 'ticket' => $ticket];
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
