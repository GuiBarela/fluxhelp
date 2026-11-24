<?php

namespace App\Notifications;

use App\Models\ActionItem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Tarefas das reuniões. $kind:
 *  nova = você recebeu tarefa(s); lembrete = vencendo/atrasadas; concluida = alguém concluiu (para quem criou).
 */
class ActionItemNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  Collection<int, ActionItem>  $items */
    public function __construct(public Collection $items, public string $kind, public ?string $actor = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    private function title(): string
    {
        $n = $this->items->count();
        $first = $this->items->first();

        return match ($this->kind) {
            'nova' => $n === 1 ? "Nova tarefa para você: {$first->title}" : "{$n} tarefas novas para você",
            'concluida' => "Tarefa concluída: {$first->title}",
            default => $n === 1 ? "Tarefa {$first->dueLabel()}: {$first->title}" : "{$n} tarefas vencendo ou atrasadas",
        };
    }

    public function toArray(object $notifiable): array
    {
        $first = $this->items->first();

        return [
            'title' => $this->title(),
            'text' => $this->items->take(3)->map(fn (ActionItem $i) => $i->title.($i->due_date ? ' ('.$i->due_date->format('d/m').')' : ''))->join(' · '),
            'kind' => 'tarefa',
            'url' => $this->items->count() === 1 && $first->meeting_id ? route('meetings.show', $first->meeting_id) : route('meetings.index', ['aba' => 'tarefas']),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->title())
            ->greeting('Olá, '.Str::before($notifiable->name, ' ').'!')
            ->line(match ($this->kind) {
                'nova' => ($this->actor ? "{$this->actor} registrou" : 'Foi registrada').' uma tarefa para você:',
                'concluida' => ($this->actor ?? 'O responsável').' marcou como concluída:',
                default => 'Lembrete das suas tarefas:',
            });

        foreach ($this->items as $i) {
            $mail->line("- **{$i->title}**".($i->due_date ? " — {$i->dueLabel()}" : '').($i->meeting ? " · reunião “{$i->meeting->title}” de {$i->meeting->held_at->format('d/m')}" : ''));
            if ($this->kind === 'nova' && $i->details) {
                $mail->line('  '.Str::limit($i->details, 300));
            }
            if ($this->kind === 'concluida' && $i->done_note) {
                $mail->line('> '.$i->done_note);
            }
        }

        return $mail->action('Abrir', $this->toArray($notifiable)['url'])
            ->line($this->kind === 'concluida' ? '' : 'Quando terminar, marque como concluída no painel: quem acompanha fica sabendo.');
    }
}
