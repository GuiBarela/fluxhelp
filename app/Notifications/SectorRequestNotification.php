<?php

namespace App\Notifications;

use App\Models\SectorRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Pedidos aos setores. Eventos: novo (setor), atribuido (quem vai atender), resposta, status (quem pediu). */
class SectorRequestNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public SectorRequest $request, public string $event, public ?string $note = null, public ?string $actor = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    private function title(): string
    {
        $r = $this->request;
        $ref = "{$r->number} {$r->title}";

        return match ($this->event) {
            'novo' => "Novo pedido para {$r->sector->name}: {$ref}",
            'atribuido' => "Pedido para você atender: {$ref}",
            'resposta' => "Nova resposta em {$ref}",
            default => "{$ref}: ".Str::lcfirst($r->statusLabel()),
        };
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title(),
            'text' => Str::limit($this->note ?? $this->request->description, 140),
            'kind' => 'pedido',
            'url' => route('sector-requests.show', $this->request),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = $this->request;
        $mail = (new MailMessage)
            ->subject($this->title())
            ->greeting('Olá, '.Str::before($notifiable->name, ' ').'!')
            ->line(match ($this->event) {
                'novo' => ($r->requester?->name ?? 'Alguém')." fez um pedido ao setor {$r->sector->name}".($r->type ? " ({$r->type->name})" : '').'.',
                'atribuido' => ($this->actor ? "{$this->actor} passou" : 'Foi passado').' este pedido para você.',
                'resposta' => ($this->actor ?? 'Alguém').' respondeu:',
                default => "Situação atual: **{$r->statusLabel()}**".($this->actor ? " (por {$this->actor})" : '').'.',
            });

        if ($this->note) {
            $mail->line('> '.str_replace("\n", "\n> ", $this->note));
        } elseif ($this->event === 'novo') {
            $mail->line('> '.str_replace("\n", "\n> ", Str::limit($r->description, 600)));
        }
        if ($this->event === 'novo' && $r->due_at) {
            $mail->line('Prazo: '.$r->due_at->format('d/m/Y H:i'));
        }

        return $mail->action('Abrir o pedido', route('sector-requests.show', $r));
    }
}
