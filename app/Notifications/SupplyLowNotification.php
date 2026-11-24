<?php

namespace App\Notifications;

use App\Models\SupplyItem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Estoque de um setor chegou no mínimo. */
class SupplyLowNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public SupplyItem $item, public ?string $actor = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    private function title(): string
    {
        $i = $this->item;

        return ((float) $i->quantity <= 0 ? 'Acabou: ' : 'Estoque baixo: ')."{$i->name} ({$i->sector->name})";
    }

    public function toArray(object $notifiable): array
    {
        $i = $this->item;

        return [
            'title' => $this->title(),
            'text' => 'Saldo: '.SupplyItem::fmt($i->quantity)." {$i->unit} · mínimo: ".SupplyItem::fmt($i->min_quantity)." {$i->unit}",
            'kind' => 'estoque',
            'url' => route('supplies.index', ['setor' => $i->sector_id, 'baixo' => 1]),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $i = $this->item;

        return (new MailMessage)
            ->subject($this->title())
            ->greeting('Olá, '.Str::before($notifiable->name, ' ').'!')
            ->line("O estoque de **{$i->name}** do setor {$i->sector->name} chegou no mínimo".($this->actor ? " (última saída por {$this->actor})" : '').'.')
            ->line('Saldo agora: **'.SupplyItem::fmt($i->quantity)." {$i->unit}** · mínimo definido: ".SupplyItem::fmt($i->min_quantity)." {$i->unit}"
                .($i->location ? " · guardado em: {$i->location}" : ''))
            ->line('Sugestão de reposição: '.SupplyItem::fmt($i->suggestedRestock())." {$i->unit}.")
            ->action('Ver o estoque e pedir a compra', route('supplies.index', ['setor' => $i->sector_id, 'baixo' => 1]))
            ->line('Você recebe este aviso uma vez; ele volta a valer depois que o item for reposto acima do mínimo.');
    }
}
