<?php

namespace App\Notifications;

use App\Models\ExpenseClaim;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Reembolsos. Eventos: novo/reenviado (quem aprova), para_pagar (Financeiro), aprovado/devolvido/reprovado/pago (quem pediu). */
class ExpenseClaimNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public ExpenseClaim $claim, public string $event, public ?string $note = null, public ?string $actor = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    private function title(): string
    {
        $c = $this->claim;
        $ref = "{$c->number} ({$this->brl($c->total)})";

        return match ($this->event) {
            'novo' => "Reembolso para aprovar: {$ref} — {$c->requester?->name}",
            'reenviado' => "Reembolso ajustado para aprovar: {$ref}",
            'para_pagar' => "Reembolso aprovado para pagar: {$ref} — {$c->requester?->name}",
            'aprovado' => "Seu reembolso foi aprovado: {$ref}",
            'devolvido' => "Seu reembolso voltou para ajuste: {$ref}",
            'reprovado' => "Seu reembolso foi reprovado: {$ref}",
            'pago' => "Seu reembolso foi pago: {$ref}",
            default => "Reembolso {$ref}",
        };
    }

    private function brl($v): string
    {
        return 'R$ '.number_format((float) $v, 2, ',', '.');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title(),
            'text' => $this->note ? Str::limit($this->note, 140) : $this->claim->title,
            'kind' => 'reembolso',
            'url' => route('expenses.show', $this->claim),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $c = $this->claim;
        $mail = (new MailMessage)->subject($this->title())->greeting('Olá, '.Str::before($notifiable->name, ' ').'!')
            ->line("**{$c->number} — {$c->title}**: ".$this->brl($c->total).' em '.$c->items()->count().' gasto(s)'.($c->sector ? " · {$c->sector->name}" : '').'.');

        if ($this->actor && ! in_array($this->event, ['novo', 'reenviado'], true)) {
            $mail->line("Por {$this->actor}.");
        }
        if ($this->note) {
            $mail->line('> '.str_replace("\n", "\n> ", $this->note));
        }
        if ($this->event === 'pago' && $c->paid_on) {
            $mail->line('Pago em '.$c->paid_on->format('d/m/Y').'.');
        }

        return $mail->action(in_array($this->event, ['novo', 'reenviado'], true) ? 'Ver comprovantes e decidir' : 'Abrir o reembolso', route('expenses.show', $c));
    }
}
