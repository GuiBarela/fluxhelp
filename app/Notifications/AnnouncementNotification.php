<?php

namespace App\Notifications;

use App\Models\Announcement;
use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Comunicado publicado (ou lembrete para quem ainda não confirmou a leitura). */
class AnnouncementNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Announcement $announcement, public bool $reminder = false) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    private function title(): string
    {
        return ($this->reminder ? 'Lembrete — comunicado: ' : 'Comunicado: ').$this->announcement->title;
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title(),
            'text' => Str::limit(preg_replace('/\s+/', ' ', $this->announcement->body), 140),
            'kind' => 'comunicado',
            'url' => route('announcements.show', $this->announcement),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $a = $this->announcement;
        $mail = (new MailMessage)
            ->subject($this->title())
            ->greeting('Olá, '.Str::before($notifiable->name, ' ').'!');

        if ($this->reminder) {
            $mail->line('Você ainda não confirmou a leitura deste comunicado.');
        }

        foreach (preg_split('/\R{2,}/', trim($a->body)) as $paragraph) {
            $mail->line($paragraph);
        }

        return $mail->action($a->requires_ack ? 'Ler e confirmar a leitura' : 'Abrir no painel', route('announcements.show', $a))
            ->salutation(collect([$a->creator?->name ?? 'Diretoria', Brand::company()])->filter()->implode(' · '));
    }
}
