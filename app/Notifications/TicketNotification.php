<?php

namespace App\Notifications;

use App\Models\Ticket;
use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;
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
        public bool $askRating = false,      // estrelas de avaliação no e-mail (só para quem abriu o chamado)
    ) {
        $this->afterCommit();
    }

    /** Links das notas 1 a 5 (assinados, valem 15 dias). @return array<int, string> */
    public static function ratingUrls(Ticket $ticket): array
    {
        return collect(range(1, 5))->mapWithKeys(fn (int $n) => [
            $n => URL::temporarySignedRoute('ratings.show', now()->addDays(15), ['ticket' => $ticket->id, 'nota' => $n]),
        ])->all();
    }

    /** E-mail + aviso no painel (o sininho). */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    /** O que aparece na lista de notificações do painel. */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'text' => $this->intro ? Str::limit($this->intro, 160) : null,
            'kind' => $this->kind,
            'ticket_id' => $this->ticket->id,
            'url' => route('tickets.show', $this->ticket),
        ];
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
                // Avaliação de um clique: só para o solicitante (acompanhantes não avaliam) e se ainda não avaliou.
                'rateUrls' => $this->askRating && $notifiable->getKey() === $ticket->requester_id && $ticket->rating === null
                    ? self::ratingUrls($ticket) : [],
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
