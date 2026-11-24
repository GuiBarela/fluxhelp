<?php

namespace App\Console\Commands;

use App\Models\Monitor;
use App\Services\MonitorChecker;
use Illuminate\Console\Command;
use Throwable;

/** Testa todos os monitores ativos (agendado a cada minuto). */
class RunMonitors extends Command
{
    protected $signature = 'monitor:verificar';

    protected $description = 'Testa servidores e serviços monitorados; abre incidente e aviso quando algo cai';

    public function handle(MonitorChecker $checker): int
    {
        $monitors = Monitor::active()->get();
        $down = 0;

        foreach ($monitors as $monitor) {
            try {
                $down += $checker->check($monitor) === 'fora' ? 1 : 0;
            } catch (Throwable $e) {
                report($e); // erro do próprio teste não pode parar os outros
            }
        }

        $this->info("{$monitors->count()} monitor(es) testado(s), {$down} fora do ar.");

        return self::SUCCESS;
    }
}
