<?php

namespace App\Notifications;

use App\Models\TicketTimeEntry;
use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Relatório mensal de atendimento (ver relatorio:mensal). Os números já vêm calculados,
 * então o e-mail mostra a foto do mês no momento do envio.
 */
class MonthlyReportNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, mixed>  $report  saída de ServiceReport::build()
     * @param  array<string, mixed>  $previous  ServiceReport::stats() do mês anterior (para comparar)
     */
    public function __construct(
        public Carbon $from,
        public Carbon $to,
        public array $report,
        public array $previous = [],
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $month = ucfirst($this->from->translatedFormat('F/Y'));
        $s = $this->report['summary'];
        $sat = $this->report['satisfaction'];

        $mail = (new MailMessage)
            ->subject(Brand::name().": relatório de atendimento de {$month}")
            ->greeting('Olá, '.Str::before($notifiable->name, ' ').'!')
            ->line("Resumo do atendimento da TI em **{$month}**:")
            ->line('- Chamados abertos: **'.$s['opened'].'**')
            ->line('- Chamados resolvidos: **'.$s['resolved'].'**'.$this->compare($s['resolved'], $this->previous['resolved'] ?? null, 'int'))
            ->line('- Resolvidos dentro do prazo (SLA): **'.$this->pct($s['slaRate']).'**'.$this->compare($s['slaRate'], $this->previous['slaRate'] ?? null, 'pp'))
            ->line('- Primeira resposta dentro do prazo: **'.$this->pct($s['firstResponseRate'] ?? null).'**')
            ->line('- Tempo médio de solução: **'.$this->hours($s['avgHours']).'**')
            ->line('- Satisfação (CSAT, notas 4 e 5): **'.$this->pct($sat['csat']).'** em '.$sat['rated'].' avaliação(ões), nota média '.($sat['avg'] === null ? '—' : $this->num($sat['avg']).' ★'))
            ->line('- Atrasados neste momento: **'.$s['overdueNow'].'**');

        if ($this->report['byTechnician']->isNotEmpty()) {
            $mail->line('**Por técnico** (resolvidos · no prazo · nota):');
            foreach ($this->report['byTechnician'] as $name => $row) {
                $mail->line("- {$name}: {$row['resolved']} · ".$this->pct($row['slaRate']).' · '.($row['avgRating'] === null ? '—' : $this->num($row['avgRating']).' ★'));
            }
        }

        if ($this->report['categoryRanking']->isNotEmpty()) {
            $mail->line('**Categorias com mais chamados:** '.$this->report['categoryRanking']->take(5)
                ->map(fn ($total, $name) => "{$name} ({$total})")->join(', ').'.');
        }

        if ($this->report['topAssets']->isNotEmpty()) {
            $mail->line('**Equipamentos com mais chamados:** '.$this->report['topAssets']->take(5)
                ->map(fn ($row) => $row['asset']->label()." ({$row['total']})")->join(', ').'.');
        }

        if ($this->report['timeLogged']['total'] > 0) {
            $mail->line('**Horas apontadas pela equipe:** '.TicketTimeEntry::format($this->report['timeLogged']['total']).'.');
        }

        if ($sat['negatives']->isNotEmpty()) {
            $mail->line('**Avaliações ruins (1 e 2) para acompanhar:** '.$sat['negatives']
                ->map(fn ($t) => "{$t->number} ({$t->rating}★)")->join(', ').'.');
        }

        return $mail
            ->action('Ver o relatório completo', route('admin.reports.index', ['de' => $this->from->toDateString(), 'ate' => $this->to->toDateString()]))
            ->line('Você recebe este resumo todo dia 1º porque tem acesso ao Relatório de atendimento.');
    }

    private function num(float $v, int $dec = 1): string
    {
        return number_format($v, $dec, ',', '.');
    }

    private function pct(?float $v): string
    {
        return $v === null ? '—' : $this->num($v).'%';
    }

    private function hours(?float $h): string
    {
        return match (true) {
            $h === null => '—',
            $h >= 48 => $this->num($h / 24).' dias',
            default => $this->num($h).' h',
        };
    }

    /** " (↑ 12 em relação ao mês anterior)" */
    private function compare(int|float|null $now, int|float|null $before, string $unit): string
    {
        if ($now === null || $before === null || $now == $before) {
            return '';
        }

        $diff = $now - $before;
        $arrow = $diff > 0 ? '↑' : '↓';
        $value = $unit === 'pp' ? $this->num(abs($diff)).' p.p.' : (string) abs($diff);

        return " ({$arrow} {$value} em relação ao mês anterior)";
    }
}
