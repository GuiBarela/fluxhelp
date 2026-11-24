<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Frota: seguro, licenciamento e revisões vencendo. $items já vem pronto (sem modelos, vai na fila). */
class FleetAlertNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  list<array{plate: string, model: string, vehicle_id: int, what: string, date: ?string, days: ?int, overdue: bool}>  $items */
    public function __construct(public array $items) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    private function title(): string
    {
        $overdue = collect($this->items)->where('overdue', true)->count();

        return 'Frota: '.count($this->items).' vencimento(s)'.($overdue ? " ({$overdue} vencido(s))" : '');
    }

    private function line(array $i): string
    {
        $when = match (true) {
            $i['date'] === null => $i['overdue'] ? 'km passou do previsto' : 'chegando no km',
            $i['days'] < 0 => 'venceu em '.Carbon::parse($i['date'])->format('d/m'),
            $i['days'] === 0 => 'vence hoje',
            default => 'vence em '.$i['days'].' dia(s) ('.Carbon::parse($i['date'])->format('d/m').')',
        };

        return "{$i['plate']} {$i['model']} — {$i['what']}: {$when}";
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title(),
            'text' => collect($this->items)->take(3)->map(fn ($i) => $this->line($i))->join(' · '),
            'kind' => 'frota',
            'url' => route('vehicles.index'),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->title())->greeting('Olá, '.Str::before($notifiable->name, ' ').'!')
            ->line('Estes itens da frota pedem atenção:');
        foreach ($this->items as $i) {
            $mail->line('- '.$this->line($i));
        }

        return $mail->action('Abrir a frota', route('vehicles.index'))
            ->line('Depois de renovar, atualize a data no cadastro do veículo (ou registre a revisão): o aviso para.');
    }
}
