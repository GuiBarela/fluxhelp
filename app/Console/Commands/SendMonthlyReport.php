<?php

namespace App\Console\Commands;

use App\Enums\Permission;
use App\Models\User;
use App\Notifications\MonthlyReportNotification;
use App\Support\ServiceReport;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

/**
 * Todo dia 1º às 8h: resumo do mês anterior por e-mail para quem tem "Relatório de atendimento"
 * (administradores e setores com essa rotina). Ex.: php artisan relatorio:mensal --mes=2026-10
 */
class SendMonthlyReport extends Command
{
    protected $signature = 'relatorio:mensal {--mes= : Mês no formato AAAA-MM (padrão: mês passado)} {--para= : Enviar só para este e-mail (teste)}';

    protected $description = 'Envia o relatório mensal de atendimento por e-mail para a gestão';

    public function handle(): int
    {
        $month = $this->option('mes');
        if ($month !== null && ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $this->error('Use o formato AAAA-MM, ex.: --mes=2026-10');

            return self::FAILURE;
        }

        $from = ($month ? Carbon::createFromFormat('Y-m-d', "{$month}-01") : now()->subMonthNoOverflow())->startOfMonth();
        $to = $from->copy()->endOfMonth();

        $recipients = User::withAnyPermission([Permission::Reports])
            ->when($this->option('para'), fn ($q, $email) => $q->where('email', $email))
            ->get();

        if ($recipients->isEmpty()) {
            $this->warn('Ninguém para receber (confira o e-mail em --para ou quem tem "Relatório de atendimento").');

            return self::SUCCESS;
        }

        $previousFrom = $from->copy()->subMonthNoOverflow()->startOfMonth();
        $previous = ServiceReport::stats(ServiceReport::resolvedBetween($previousFrom, $previousFrom->copy()->endOfMonth()));

        Notification::send($recipients, new MonthlyReportNotification($from, $to, ServiceReport::build($from, $to), $previous));

        $this->info('Relatório de '.$from->translatedFormat('F/Y').' enviado para '.$recipients->count().' pessoa(s).');

        return self::SUCCESS;
    }
}
