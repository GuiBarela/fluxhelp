<?php

namespace App\Notifications;

use App\Models\AccessReview;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Pede ao gestor (ou aos administradores) a revisão de acessos do trimestre. */
class AccessReviewNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public AccessReview $review) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => "Revisão de acessos {$this->review->period}: {$this->review->groupName()}",
            'text' => 'Confirme quem do setor ainda deve ter os acessos. Prazo: '.$this->review->due_at->format('d/m/Y').'.',
            'kind' => 'revisao',
            'url' => route('access-reviews.show', $this->review),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $count = $this->review->items()->count();

        return (new MailMessage)
            ->subject("Revisão de acessos {$this->review->period}: {$this->review->groupName()}")
            ->greeting('Olá, '.Str::before($notifiable->name, ' ').'!')
            ->line("Chegou a revisão trimestral de acessos de **{$this->review->groupName()}** ({$count} pessoa(s)).")
            ->line('Confira se cada pessoa ainda deve ter o acesso que tem hoje no painel. Leva poucos minutos.')
            ->action('Fazer a revisão', route('access-reviews.show', $this->review))
            ->line('Prazo: '.$this->review->due_at->format('d/m/Y').'. Se marcar alguém para remover, a TI recebe um chamado para ajustar.');
    }
}
