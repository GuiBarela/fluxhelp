<?php

namespace App\Notifications;

use App\Models\ApprovalDelegation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Você foi indicado como substituto nas aprovações de alguém. */
class DelegationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public ApprovalDelegation $delegation) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    private function title(): string
    {
        $d = $this->delegation;

        return "Você vai aprovar por {$d->user->name} de {$d->starts_on->format('d/m')} a {$d->ends_on->format('d/m')}";
    }

    public function toArray(object $notifiable): array
    {
        return ['title' => $this->title(), 'text' => $this->delegation->note ?? 'Compras, reembolsos e solicitações do catálogo.', 'kind' => 'aprovacao', 'url' => route('approvals.index')];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $d = $this->delegation;

        return (new MailMessage)->subject($this->title())->greeting('Olá, '.Str::before($notifiable->name, ' ').'!')
            ->line("{$d->user->name} indicou você como substituto nas aprovações enquanto estiver fora.")
            ->line('No período, o que esperar a decisão dele(a) — compras, reembolsos e solicitações do catálogo — aparece também em Aprovações para você, e você recebe os avisos.')
            ->line($d->note ? "Recado: {$d->note}" : '')
            ->action('Abrir Aprovações', route('approvals.index'));
    }
}
