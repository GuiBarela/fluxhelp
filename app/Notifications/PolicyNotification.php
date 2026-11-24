<?php

namespace App\Notifications;

use App\Models\PolicyVersion;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Política nova, versão nova ou lembrete de aceite. */
class PolicyNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public PolicyVersion $version, public bool $reminder = false) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    private function title(): string
    {
        $p = $this->version->policy;

        return match (true) {
            $this->reminder => "Lembrete: leia e aceite “{$p->title}”",
            $this->version->number > 1 => "Nova versão: {$p->title} (v{$this->version->number})",
            default => "Novo documento: {$p->title}",
        };
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title(),
            'text' => Str::limit($this->version->changes ?? $this->version->policy->summary ?? '', 140),
            'kind' => 'politica',
            'url' => route('policies.show', $this->version->policy_id),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $v = $this->version;
        $p = $v->policy;
        $mail = (new MailMessage)->subject($this->title())->greeting('Olá, '.Str::before($notifiable->name, ' ').'!')
            ->line("**{$p->title}** ({$p->categoryLabel()})".($v->number > 1 ? " foi atualizado para a versão {$v->number}." : ' foi publicado.'));

        if ($p->summary) {
            $mail->line($p->summary);
        }
        if ($v->changes && $v->number > 1) {
            $mail->line("O que mudou: {$v->changes}");
        }

        return $mail->action($p->requires_acceptance ? 'Ler e aceitar' : 'Ler o documento', route('policies.show', $p))
            ->line($p->requires_acceptance ? 'Depois de ler, clique em “Li e concordo”. O aceite fica registrado.' : '');
    }
}
