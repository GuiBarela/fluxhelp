<?php

namespace App\Notifications;

use App\Models\Meeting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Ata da reunião (decisões e tarefas) para os participantes. */
class MeetingMinutesNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Meeting $meeting) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => "Ata: {$this->meeting->title} ({$this->meeting->held_at->format('d/m')})",
            'text' => Str::limit(implode(' · ', $this->meeting->decisionList()) ?: 'Ata registrada.', 140),
            'kind' => 'reuniao',
            'url' => route('meetings.show', $this->meeting),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $m = $this->meeting->loadMissing('tasks.responsible:id,name');
        $mail = (new MailMessage)
            ->subject("Ata: {$m->title} — {$m->held_at->format('d/m/Y')}")
            ->greeting('Olá, '.Str::before($notifiable->name, ' ').'!')
            ->line("Segue o resumo da reunião **{$m->title}** de {$m->held_at->format('d/m/Y H:i')}.");

        if ($decisions = $m->decisionList()) {
            $mail->line('**Decisões**');
            foreach ($decisions as $d) {
                $mail->line("- {$d}");
            }
        }

        if ($m->tasks->isNotEmpty()) {
            $mail->line('**Tarefas**');
            foreach ($m->tasks as $t) {
                $mail->line("- {$t->title} — ".($t->responsible?->name ?? 'sem responsável').($t->due_date ? ', até '.$t->due_date->format('d/m') : ''));
            }
        }

        return $mail->action('Ver a ata completa', route('meetings.show', $m));
    }
}
