<?php

namespace App\Notifications;

use App\Http\Controllers\PurchaseEmailDecisionController;
use App\Models\PurchaseRequest;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Lembrete de compras paradas (ver compras:lembretes). $kind: aprovar | compras | ajuste. */
class PurchaseReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  Collection<int, PurchaseRequest>  $items */
    public function __construct(public Collection $items, public string $kind) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    private function title(): string
    {
        $n = $this->items->count();

        return match ($this->kind) {
            'aprovar' => $n === 1 ? 'Compra esperando a sua aprovação há '.$this->items->first()->daysInStatus().' dias' : "{$n} compras esperando a sua aprovação",
            'compras' => "Compras: {$n} solicitação(ões) parada(s) ou com entrega atrasada",
            default => $n === 1 ? 'Sua solicitação de compra está esperando o seu ajuste' : "{$n} solicitações de compra esperando o seu ajuste",
        };
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title(),
            'text' => $this->items->take(3)->map(fn (PurchaseRequest $p) => "{$p->number} {$p->title}")->join(' · '),
            'kind' => 'compra',
            'url' => $this->items->count() === 1 ? route('purchases.show', $this->items->first())
                : route('purchases.index', $this->kind === 'aprovar' ? ['ver' => 'decidir'] : ($this->kind === 'ajuste' ? ['ver' => 'minhas'] : ['etapa' => 'compras'])),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');

        $mail = (new MailMessage)
            ->subject($this->title())
            ->greeting('Olá, '.Str::before($notifiable->name, ' ').'!')
            ->line(match ($this->kind) {
                'aprovar' => 'Estas solicitações de compra estão paradas esperando a sua decisão:',
                'compras' => 'Resumo da semana: solicitações paradas com Compras ou com a entrega atrasada.',
                default => 'Estas solicitações voltaram para você ajustar e ainda não foram reenviadas:',
            });

        foreach ($this->items as $p) {
            $line = "- **{$p->number}** {$p->title} — ".$brl($p->amount())." · {$p->statusLabel()} há {$p->daysInStatus()} dia(s)"
                .($p->sector ? " · {$p->sector->name}" : '');
            if ($p->status === 'aguardando_entrega' && $p->expected_delivery) {
                $line .= ' · previsão '.$p->expected_delivery->format('d/m');
            }
            if ($this->kind === 'aprovar' && $notifiable instanceof User) {
                $line .= ' · [decidir]('.PurchaseEmailDecisionController::link($p, $notifiable).')';
            }
            $mail->line($line);
        }

        return $mail->action('Abrir as solicitações de compra', $this->toArray($notifiable)['url']);
    }
}
