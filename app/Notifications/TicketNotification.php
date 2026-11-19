<?php

namespace App\Notifications;

use App\Models\Ticket;
use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Email;

/**
 * E-mail sobre um chamado (aberto, resposta, solucionado...).
 *
 * Quando as respostas por e-mail estão ligadas (config helpdesk.inbound), o e-mail sai com
 * "Responder para" = caixa de chamados e com cabeçalhos que identificam o chamado. Assim,
 * quando a pessoa responde, o comando chamados:ler-emails sabe em qual chamado registrar.
 *
 * Vai pela fila (enviada só depois do commit): a tela não espera o servidor de e-mail e,
 * se o envio falhar, a fila tenta de novo em vez de perder o aviso.
 */
class TicketNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** Linha que separa a resposta nova do e-mail citado. O leitor corta tudo daqui para baixo. */
    public const REPLY_MARKER = 'Responda acima desta linha para incluir sua mensagem no chamado';

    public function __construct(
        public Ticket $ticket,
        public string $kind,                 // aberto | novo | resposta | resolvido | status | atribuido | nota
        public string $title,
        public ?string $intro = null,
        public ?string $message = null,
        public ?string $messageAuthor = null,
        public ?string $outro = null,
        public bool $allowEmailReply = true,
    ) {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public static function emailRepliesEnabled(): bool
    {
        return config('helpdesk.inbound.enabled') && filled(config('helpdesk.inbound.address'));
    }

    /** Identificador do chamado usado nos cabeçalhos Message-ID / References. */
    public static function threadId(Ticket $ticket): string
    {
        return "chamado-{$ticket->id}@fluxhelp";
    }

    public function toMail(object $notifiable): MailMessage
    {
        $ticket = $this->ticket->loadMissing(['category', 'assignee']);
        $acceptsReplies = $this->allowEmailReply && self::emailRepliesEnabled();

        $mail = (new MailMessage)
            ->subject("[Chamado {$ticket->number}] {$ticket->title}")
            ->markdown('mail.ticket', [
                'ticket' => $ticket,
                'kind' => $this->kind,
                'title' => $this->title,
                'name' => Str::before($notifiable->name, ' '),
                'intro' => $this->intro,
                'messageHtml' => $this->message ? str_replace(["\r", "\n"], '', nl2br(e(trim($this->message)))) : null,
                'messageAuthor' => $this->messageAuthor,
                'outro' => $this->outro,
                'url' => route('tickets.show', $ticket),
                'acceptsReplies' => $acceptsReplies,
                'marker' => self::REPLY_MARKER,
            ]);

        if ($acceptsReplies) {
            $mail->replyTo(config('helpdesk.inbound.address'), Brand::name().' — Chamados');
        }

        // Agrupa todos os e-mails do chamado na mesma conversa e permite achar o chamado na resposta.
        $thread = self::threadId($ticket);
        $mail->withSymfonyMessage(function (Email $message) use ($thread) {
            $headers = $message->getHeaders();
            $headers->addIdHeader('Message-ID', str_replace('@', '.'.Str::lower(Str::random(12)).'@', $thread));
            $headers->addIdHeader('References', $thread);
            $headers->addTextHeader('X-Chamado', (string) $this->ticket->id);
        });

        return $mail;
    }
}
