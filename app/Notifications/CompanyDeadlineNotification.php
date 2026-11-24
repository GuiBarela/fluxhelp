<?php

namespace App\Notifications;

use App\Models\CompanyDeadline;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Resumo diário dos vencimentos da empresa (ver empresa:alertas-vencimento). */
class CompanyDeadlineNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  Collection<int, CompanyDeadline>  $items */
    public function __construct(public Collection $items) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    private function title(): string
    {
        $overdue = $this->items->filter(fn (CompanyDeadline $d) => $d->daysLeft() < 0)->count();

        if ($this->items->count() === 1) {
            $d = $this->items->first();

            return "{$d->name}: ".Str::lcfirst($d->situationLabel());
        }

        return 'Vencimentos da empresa: '.$this->items->count().' item(ns)'.($overdue ? " ({$overdue} vencido(s))" : '');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title(),
            'text' => $this->items->take(3)->map(fn (CompanyDeadline $d) => "{$d->name} ({$d->expires_at->format('d/m')})")->join(' · '),
            'kind' => 'vencimento',
            'url' => $this->items->count() === 1 ? route('deadlines.edit', $this->items->first()) : route('deadlines.index'),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->title())
            ->greeting('Olá, '.Str::before($notifiable->name, ' ').'!')
            ->line('Estes vencimentos da empresa pedem atenção:');

        foreach ($this->items as $d) {
            $mail->line("- **{$d->name}** ({$d->kindLabel()}".($d->issuer ? " · {$d->issuer}" : '').") — {$d->situationLabel()}, em {$d->expires_at->format('d/m/Y')}"
                .($d->responsible ? " · responsável: {$d->responsible->name}" : ''));
        }

        return $mail
            ->action('Abrir os vencimentos', route('deadlines.index'))
            ->line('Depois de renovar, clique em "Renovado" e informe a nova validade: os avisos param.');
    }
}
