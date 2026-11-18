<?php

namespace App\Notifications;

use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Boas-vindas para usuário criado pelo admin (ex.: importação): link para criar a própria senha.
 * Vai pela fila, para importar muitas pessoas sem travar a tela (o agendador envia a cada minuto).
 */
class WelcomeNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = route('password.reset', ['token' => $this->token, 'email' => $notifiable->email]);
        $hours = intdiv((int) config('auth.passwords.users.expire'), 60);

        return (new MailMessage)
            ->subject('Seu acesso ao '.Brand::name())
            ->greeting('Olá, '.Str::before($notifiable->name, ' ').'!')
            ->line('Você recebeu acesso ao **'.Brand::name().'**: por lá você abre e acompanha chamados de TI, reserva salas de reunião e consulta ramais e contatos da empresa.')
            ->line("Seu login é o e-mail **{$notifiable->email}**. Para começar, crie sua senha:")
            ->action('Criar minha senha', $url)
            ->line("O link vale por {$hours} horas. Se expirar, use “Esqueci minha senha” na tela de login.")
            ->salutation('Equipe de TI');
    }
}
