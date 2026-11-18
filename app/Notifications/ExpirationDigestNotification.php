<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Resumo diário do que está vencendo (domínios, certificados, garantias). Ver inventario:alertas-vencimento.
 */
class ExpirationDigestNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<array{what: string, name: string, date: string, days: int, url: string}>  $items
     */
    public function __construct(public array $items) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Vencimentos próximos: '.count($this->items).' item(ns)')
            ->greeting('Olá, '.Str::before($notifiable->name, ' ').'!')
            ->line('Estes itens do inventário estão perto de vencer:');

        foreach ($this->items as $item) {
            $when = match (true) {
                $item['days'] === 0 => '**vence hoje**',
                $item['days'] === 1 => '**vence amanhã**',
                default => "vence em {$item['days']} dias",
            };
            $mail->line("- {$item['what']}: [{$item['name']}]({$item['url']}) — {$when} ({$item['date']})");
        }

        return $mail
            ->action('Abrir o inventário', route('infra.index'))
            ->line('Você recebe este lembrete 30, 15, 7 e 1 dia(s) antes de cada vencimento.');
    }
}
