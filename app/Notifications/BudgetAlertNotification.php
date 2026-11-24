<?php

namespace App\Notifications;

use App\Models\PurchaseRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** O setor passou de 80% (ou estourou) o orçamento de compras do ano. */
class BudgetAlertNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $sector,
        public int $year,
        public float $pct,
        public float $spent,
        public float $amount,
        public ?PurchaseRequest $purchase = null,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    private function title(): string
    {
        $pct = number_format($this->pct, 0, ',', '.');

        return $this->pct >= 100
            ? "Orçamento estourado: {$this->sector} usou {$pct}% de {$this->year}"
            : "Orçamento: {$this->sector} já usou {$pct}% de {$this->year}";
    }

    public function toArray(object $notifiable): array
    {
        $brl = fn ($v) => 'R$ '.number_format($v, 2, ',', '.');

        return [
            'title' => $this->title(),
            'text' => 'Aprovado: '.$brl($this->spent).' de '.$brl($this->amount).($this->purchase ? " · última: {$this->purchase->number}" : ''),
            'kind' => 'orcamento',
            'url' => route('budgets.index', ['ano' => $this->year]),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $brl = fn ($v) => 'R$ '.number_format($v, 2, ',', '.');

        $mail = (new MailMessage)
            ->subject($this->title())
            ->greeting('Olá, '.Str::before($notifiable->name, ' ').'!')
            ->line("O setor **{$this->sector}** já tem ".$brl($this->spent).' em compras aprovadas em '.$this->year
                .', de um orçamento de '.$brl($this->amount).' ('.number_format($this->pct, 1, ',', '.').'%).');

        if ($this->purchase) {
            $mail->line("A última aprovação foi {$this->purchase->number} — {$this->purchase->title} (".$brl($this->purchase->amount()).').');
        }

        return $mail->action('Ver o orçamento por setor', route('budgets.index', ['ano' => $this->year]))
            ->line('Você recebe este aviso uma vez ao passar de 80% e outra ao passar de 100%.');
    }
}
