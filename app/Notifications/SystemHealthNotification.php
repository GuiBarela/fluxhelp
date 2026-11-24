<?php

namespace App\Notifications;

use App\Support\Brand;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Aviso para os administradores quando algo do painel parou (ver painel:saude).
 * Não usa fila de propósito: a fila pode ser exatamente o que parou.
 */
class SystemHealthNotification extends Notification
{
    /** @param  list<string>  $problems  vazio = e-mail de teste */
    public function __construct(public array $problems) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->greeting('Olá, '.Str::before($notifiable->name, ' ').'!');

        if ($this->problems === []) {
            return $mail
                ->subject(Brand::name().': teste do alerta de saúde')
                ->line('Este é um e-mail de teste: está tudo certo com o painel. Se você recebeu, os alertas vão chegar.');
        }

        $mail->error()
            ->subject('⚠ '.Brand::name().': '.count($this->problems).' problema(s) no servidor')
            ->line('A verificação automática encontrou:');

        foreach ($this->problems as $problem) {
            $mail->line("- {$problem}");
        }

        return $mail
            ->line('Este aviso é enviado às 8h e logo após o backup da noite, enquanto o problema continuar.');
    }
}
