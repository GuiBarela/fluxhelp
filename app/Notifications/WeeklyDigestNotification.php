<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Resumo de segunda-feira: pendências por setor (gestor) ou da empresa (diretoria). */
class WeeklyDigestNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  array<string, list<string>>  $sections  título => linhas */
    public function __construct(public array $sections, public string $audience) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    private function total(): int
    {
        return collect($this->sections)->sum(fn ($l) => count($l));
    }

    private function title(): string
    {
        $n = $this->total();

        return 'Resumo da semana'.($this->audience === 'gestor' ? ' do setor' : ' da empresa').': '.($n ? "{$n} ponto(s) de atenção" : 'tudo em dia');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title(),
            'text' => Str::limit(collect($this->sections)->flatten()->join(' · ') ?: 'Nada pendente.', 160),
            'kind' => 'resumo',
            'url' => $this->audience === 'gestor' ? route('my-sector') : route('executive.index'),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->title())->greeting('Bom dia, '.Str::before($notifiable->name, ' ').'!');

        foreach ($this->sections as $title => $lines) {
            if (count($this->sections) > 1 || $this->audience === 'gestor') {
                $mail->line("**{$title}**");
            }
            if (! $lines) {
                $mail->line('Tudo em dia. ✓');
            }
            foreach ($lines as $line) {
                $mail->line("- {$line}");
            }
        }

        return $mail->action($this->audience === 'gestor' ? 'Abrir Meu setor' : 'Abrir o Painel da diretoria', $this->toArray($notifiable)['url'])
            ->line('Este resumo chega toda segunda às 8h.');
    }
}
