<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use App\Notifications\SystemHealthNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use SplFileObject;

/**
 * Confere se o painel está funcionando por trás das telas: agendador rodando, fila de e-mails
 * andando, tarefas sem falha, backup recente, log sem erros e disco com espaço.
 * Se algo estiver errado, avisa os administradores por e-mail na hora (sem passar pela fila,
 * que pode ser justamente o que parou).
 */
class CheckSystemHealth extends Command
{
    protected $signature = 'painel:saude {--teste : Manda o e-mail mesmo com tudo certo, para conferir a entrega}';

    protected $description = 'Confere agendador, fila, backup, log e disco; avisa os administradores se algo estiver errado';

    public function handle(): int
    {
        $problems = $this->problems();

        foreach ($problems as $problem) {
            $this->warn("- {$problem}");
        }

        if ($problems === [] && ! $this->option('teste')) {
            $this->info('Tudo certo.');

            return self::SUCCESS;
        }

        // Problema técnico: vai para a TI (superadministradores); sem nenhum, para os administradores.
        $admins = User::where('active', true)->where('role', Role::SuperAdmin->value)->get();
        if ($admins->isEmpty()) {
            $admins = User::admins()->get();
        }
        Notification::sendNow($admins, new SystemHealthNotification($problems));

        $this->info(($problems === [] ? 'E-mail de teste' : count($problems).' problema(s) avisado(s)').' para '.$admins->count().' administrador(es).');

        // O aviso foi enviado: a verificação cumpriu o papel. Retornar falha aqui fazia o agendador gravar
        // "painel:saude failed" no log — e esse erro alimentava o próprio aviso do dia seguinte.
        return self::SUCCESS;
    }

    /** @return list<string> */
    public function problems(): array
    {
        return array_values(array_filter([
            $this->checkScheduler(),
            $this->checkQueue(),
            $this->checkFailedJobs(),
            $this->checkInbox(),
            $this->checkBackup(),
            $this->checkLogErrors(),
            $this->checkDisk(),
        ]));
    }

    private function checkScheduler(): ?string
    {
        $file = config('helpdesk.health.heartbeat_file');
        $max = config('helpdesk.health.heartbeat_max_minutes');

        if (! is_file($file)) {
            return 'O agendador nunca rodou (ou o arquivo de controle sumiu). E-mails, leitura da caixa de chamados e automações de prazo estão parados.';
        }

        $last = $this->localTime(filemtime($file));
        if ($last->lt(now()->subMinutes($max))) {
            return "O agendador não roda desde {$last->format('d/m/Y H:i')}. E-mails, leitura da caixa de chamados e automações de prazo estão parados. Confira a tarefa \"Painel - Agendador Laravel\" no Agendador de Tarefas.";
        }

        return null;
    }

    private function checkQueue(): ?string
    {
        $limit = now()->subMinutes(config('helpdesk.health.queue_max_minutes'))->getTimestamp();
        $stuck = DB::table('jobs')->where('available_at', '<', $limit);
        $count = $stuck->count();

        if ($count === 0) {
            return null;
        }

        $oldest = $this->localTime((int) $stuck->min('available_at'));

        return "{$count} tarefa(s) parada(s) na fila (e-mails, na maioria), a mais antiga desde {$oldest->format('d/m/Y H:i')}.";
    }

    private function checkFailedJobs(): ?string
    {
        $count = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();

        return $count > 0
            ? "{$count} tarefa(s) falharam nas últimas 24 horas (ex.: e-mail que não saiu). Veja com: php artisan queue:failed"
            : null;
    }

    /** Leitura da caixa de chamados falhando seguidamente (quedas isoladas não contam). */
    private function checkInbox(): ?string
    {
        $failures = (int) Cache::get(ReadTicketEmails::FAILURES_KEY, 0);

        return config('helpdesk.inbound.enabled') && $failures >= ReadTicketEmails::ALERT_AFTER
            ? "A caixa de chamados não responde: {$failures} tentativas seguidas de leitura falharam (cerca de {$failures} minutos). Respostas por e-mail não estão entrando nos chamados; confira a senha e o servidor IMAP no .env."
            : null;
    }

    private function checkBackup(): ?string
    {
        $path = config('helpdesk.health.backup_path');
        if (blank($path)) {
            return null;
        }

        if (! is_dir($path)) {
            return "A pasta de backup {$path} não existe ou não está acessível.";
        }

        $newest = collect(glob(rtrim($path, '\\/').DIRECTORY_SEPARATOR.'painel_db_*.zip') ?: [])
            ->map(fn ($f) => filemtime($f))
            ->max();

        if ($newest === null) {
            return "Nenhum backup do banco encontrado em {$path}.";
        }

        $last = $this->localTime($newest);
        $max = config('helpdesk.health.backup_max_hours');

        return $last->lt(now()->subHours($max))
            ? "O último backup do banco é de {$last->format('d/m/Y H:i')} (mais de {$max} horas). Confira a tarefa \"Painel - Backup diario\" e o backup.log em {$path}."
            : null;
    }

    private function checkLogErrors(): ?string
    {
        $since = now()->subDay();
        $count = 0;
        $last = null;

        foreach (glob(config('helpdesk.health.log_path').DIRECTORY_SEPARATOR.'laravel*.log') ?: [] as $file) {
            if (filemtime($file) < $since->getTimestamp()) {
                continue;
            }

            foreach (new SplFileObject($file) as $line) {
                if (preg_match('/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\] \w+\.(ERROR|CRITICAL|ALERT|EMERGENCY): (.*)$/', (string) $line, $m)
                    && Carbon::parse($m[1])->gte($since)
                    && ! str_contains($m[3], 'painel:saude] failed')) { // a própria verificação não conta (versões antigas registravam)
                    $count++;
                    $last = $m[3];
                }
            }
        }

        return $count > 0
            ? "{$count} erro(s) registrado(s) no log nas últimas 24 horas. Último: ".Str::limit($last, 200)
            : null;
    }

    /** Horário de um timestamp no fuso do sistema (o Carbon 3 devolveria em UTC). */
    private function localTime(int $timestamp): Carbon
    {
        return Carbon::createFromTimestamp($timestamp, config('app.timezone'));
    }

    private function checkDisk(): ?string
    {
        $free = @disk_free_space(base_path());
        $total = @disk_total_space(base_path());

        if (! $free || ! $total) {
            return null;
        }

        $percent = $free / $total * 100;
        $min = config('helpdesk.health.min_free_disk_percent');

        return $percent < $min
            ? sprintf('Pouco espaço no disco do servidor: %.1f GB livres (%.0f%%).', $free / 1024 ** 3, $percent)
            : null;
    }
}
