<?php

namespace App\Notifications;

use App\Support\ExecutivePdf;
use App\Support\ExecutiveSummary;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Relatório mensal da diretoria (ver diretoria:relatorio-mensal): resumo no corpo do e-mail e o PDF anexado.
 * Guarda só o mês; números e PDF são gerados na hora do envio (o PDF não passa pela fila).
 */
class ExecutiveReportNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $month) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $month = Carbon::createFromFormat('Y-m-d', "{$this->month}-01")->startOfDay();
        $label = ucfirst($month->translatedFormat('F/Y'));
        $data = ExecutiveSummary::build($month);
        $s = $data['service']['current'];
        $pct = fn (?float $v) => $v === null ? '—' : number_format($v, 1, ',', '.').'%';
        $brl = fn (float $v) => 'R$ '.number_format($v, 2, ',', '.');

        $mail = (new MailMessage)
            ->subject("Painel da diretoria: {$label}")
            ->greeting('Olá, '.Str::before($notifiable->name, ' ').'!')
            ->line("Segue o resumo da empresa em **{$label}** (o relatório completo está no PDF anexo):")
            ->line("- **Atendimento de TI:** {$s['opened']} chamado(s) aberto(s), {$s['resolved']} resolvido(s), {$pct($s['slaRate'])} no prazo, satisfação {$pct($s['csat'])}.")
            ->line("- **Pessoas:** {$data['people']['headcount']} ativo(s), {$data['people']['admissions']} admissão(ões) e {$data['people']['offboardings']} desligamento(s) no mês.")
            ->line("- **Custos recorrentes:** {$brl($data['costs']['monthly'])} por mês.");

        if ($data['deadlines']['overdue']->isNotEmpty()) {
            $mail->line('- **Vencidos:** '.$data['deadlines']['overdue']->pluck('name')->join(', ').'.');
        }
        if ($data['deadlines']['upcoming']->isNotEmpty()) {
            $mail->line('- **Vence nos próximos 60 dias:** '.$data['deadlines']['upcoming']->count().' item(ns).');
        }

        return $mail
            ->attachData(ExecutivePdf::render($month), ExecutivePdf::filename($month), ['mime' => 'application/pdf'])
            ->action('Abrir o painel da diretoria', route('executive.index', ['mes' => $this->month]))
            ->line('Você recebe este relatório todo dia 1º porque tem acesso ao Painel da diretoria.');
    }
}
