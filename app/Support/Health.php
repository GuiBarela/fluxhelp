<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Verificação de saúde da instalação, consultada pelo monitor de disponibilidade (rota /saude).
 *
 * O agendador grava um "batimento" a cada minuto; se ele parar, a fila de e-mails,
 * as automações e os chamados recorrentes param junto, mesmo com o site no ar.
 */
class Health
{
    public const HEARTBEAT_KEY = 'saude.agendador';

    /** Minutos sem batimento até considerar o agendador parado. */
    public const SCHEDULER_TOLERANCE_MINUTES = 5;

    /** Minutos que um job pode esperar na fila até considerá-la travada. */
    public const QUEUE_TOLERANCE_MINUTES = 15;

    public static function recordHeartbeat(): void
    {
        Cache::forever(self::HEARTBEAT_KEY, now()->getTimestamp());
    }

    /**
     * @return array{banco: bool, agendador: bool, fila: bool}
     */
    public static function checks(): array
    {
        $database = self::databaseIsUp();

        return [
            'banco' => $database,
            'agendador' => $database && self::schedulerIsRunning(),
            'fila' => $database && self::queueIsFlowing(),
        ];
    }

    private static function databaseIsUp(): bool
    {
        try {
            DB::select('select 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private static function schedulerIsRunning(): bool
    {
        try {
            $lastBeat = Cache::get(self::HEARTBEAT_KEY);
        } catch (Throwable) {
            return false;
        }

        return is_numeric($lastBeat)
            && now()->getTimestamp() - (int) $lastBeat <= self::SCHEDULER_TOLERANCE_MINUTES * 60;
    }

    private static function queueIsFlowing(): bool
    {
        if (config('queue.default') !== 'database') {
            return true;
        }

        try {
            $oldest = DB::table(config('queue.connections.database.table', 'jobs'))
                ->whereNull('reserved_at')
                ->where('available_at', '<=', now()->getTimestamp())
                ->min('available_at');
        } catch (Throwable) {
            return false;
        }

        return $oldest === null
            || now()->getTimestamp() - (int) $oldest <= self::QUEUE_TOLERANCE_MINUTES * 60;
    }
}
