<?php

namespace App\Console\Commands;

use App\Enums\Permission;
use App\Models\User;
use App\Notifications\ExecutiveReportNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Todo dia 1º: relatório do mês anterior (PDF anexo) para quem tem "Painel da diretoria".
 * Ex.: php artisan diretoria:relatorio-mensal --mes=2026-10 --para=fulano@empresa.com.br
 */
class SendExecutiveReport extends Command
{
    protected $signature = 'diretoria:relatorio-mensal {--mes= : Mês no formato AAAA-MM (padrão: mês passado)} {--para= : Enviar só para este e-mail (teste)}';

    protected $description = 'Envia por e-mail o relatório mensal da diretoria, com o PDF anexo';

    public function handle(): int
    {
        $month = $this->option('mes') ?? now()->subMonthNoOverflow()->format('Y-m');
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $this->error('Use o formato AAAA-MM, ex.: --mes=2026-10');

            return self::FAILURE;
        }

        $recipients = User::withAnyPermission([Permission::Executive])
            ->when($this->option('para'), fn ($q, $email) => $q->where('email', $email))
            ->get();

        if ($recipients->isEmpty()) {
            $this->warn('Ninguém para receber (confira o e-mail em --para ou quem tem "Painel da diretoria").');

            return self::SUCCESS;
        }

        Notification::send($recipients, new ExecutiveReportNotification($month));
        $this->info("Relatório da diretoria de {$month} enviado para {$recipients->count()} pessoa(s).");

        return self::SUCCESS;
    }
}
