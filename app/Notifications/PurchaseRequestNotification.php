<?php

namespace App\Notifications;

use App\Http\Controllers\PurchaseEmailDecisionController;
use App\Models\PurchaseRequest;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Avisos das solicitações de compra (e-mail + sininho).
 * Eventos: nova, reenviada (para quem aprova); para_compras (setor de Compras);
 * aprovada, ajuste, reprovada, andamento (para quem pediu); cancelada (para quem estava com ela).
 */
class PurchaseRequestNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public PurchaseRequest $purchase,
        public string $event,
        public ?string $note = null,
        public ?string $actor = null,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function title(): string
    {
        $p = $this->purchase;
        $ref = "{$p->number} {$p->title}";

        return match ($this->event) {
            'nova' => "Compra para aprovar: {$ref}",
            'reenviada' => "Compra ajustada para aprovar: {$ref}",
            'para_compras' => "Compra aprovada para providenciar: {$ref}",
            'aprovada' => "Sua compra foi aprovada: {$ref}",
            'ajuste' => "Sua compra voltou para ajuste: {$ref}",
            'reprovada' => "Sua compra foi reprovada: {$ref}",
            'cancelada' => "Compra cancelada: {$ref}",
            default => "{$ref}: ".Str::lcfirst($p->statusLabel()),
        };
    }

    private function lead(): string
    {
        $p = $this->purchase;
        $by = $this->actor ? " por {$this->actor}" : '';

        return match ($this->event) {
            'nova', 'reenviada' => ($p->requester?->name ?? 'Alguém').($p->sector ? " ({$p->sector->name})" : '').' pediu uma compra e ela precisa da sua aprovação.',
            'para_compras' => "A compra foi aprovada{$by} e está na fila de Compras.",
            'aprovada' => "Sua solicitação foi aprovada{$by} e seguiu para o setor de Compras.",
            'ajuste' => "Sua solicitação foi devolvida{$by} para você ajustar e reenviar.",
            'reprovada' => "Sua solicitação foi reprovada{$by}.",
            'cancelada' => "A solicitação foi cancelada{$by}.",
            default => "Situação atual: **{$p->statusLabel()}**{$by}.",
        };
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title(),
            'text' => $this->note ? Str::limit($this->note, 140) : Str::limit(strip_tags(Str::markdown($this->lead())), 140),
            'kind' => 'compra',
            'url' => route('purchases.show', $this->purchase),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = $this->purchase;
        $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');

        $mail = (new MailMessage)
            ->subject($this->title())
            ->greeting('Olá, '.Str::before($notifiable->name, ' ').'!')
            ->line($this->lead());

        if ($this->note) {
            $mail->line('> '.str_replace("\n", "\n> ", $this->note));
        }

        $mail->line("**{$p->number} — {$p->title}**")
            ->line('Valor estimado: '.$brl($p->estimated_total).($p->final_total !== null ? ' · valor final: '.$brl($p->final_total) : '')
                .' · urgência: '.Str::lower($p->urgencyLabel()).($p->needed_by ? ' · precisa até '.$p->needed_by->format('d/m/Y') : ''));

        if ($p->expected_delivery && $p->status === 'aguardando_entrega') {
            $mail->line('Previsão de entrega: '.$p->expected_delivery->format('d/m/Y').($p->supplier ? " · fornecedor: {$p->supplier}" : ''));
        }

        // Para quem decide: o botão abre a decisão direto, sem login (link assinado só para esta pessoa).
        if (in_array($this->event, ['nova', 'reenviada'], true) && $notifiable instanceof User) {
            return $mail->action('Aprovar ou reprovar', PurchaseEmailDecisionController::link($p, $notifiable))
                ->line('O botão funciona por 7 dias, sem precisar entrar no painel. Se preferir, abra pelo painel: '.route('purchases.show', $p));
        }

        $action = match ($this->event) {
            'ajuste' => 'Abrir e ajustar',
            'para_compras' => 'Abrir a solicitação',
            default => 'Acompanhar a solicitação',
        };

        return $mail->action($action, route('purchases.show', $p));
    }
}
