<?php

namespace App\Console\Commands;

use App\Models\ActionItem;
use App\Notifications\ActionItemNotification;
use Illuminate\Console\Command;

/**
 * Tarefas das reuniões: avisa o responsável das que vencem amanhã e hoje;
 * às segundas (ou com --atrasadas), também das que já passaram do prazo.
 */
class SendActionItemReminders extends Command
{
    protected $signature = 'reunioes:lembretes {--atrasadas : inclui as atrasadas mesmo fora de segunda-feira}';

    protected $description = 'Lembra os responsáveis das tarefas das reuniões que vencem ou estão atrasadas';

    public function handle(): int
    {
        $withOverdue = $this->option('atrasadas') || today()->isMonday();

        $items = ActionItem::pending()->with(['responsible', 'meeting:id,title,held_at'])
            ->whereNotNull('responsible_id')->whereNotNull('due_date')
            ->where(fn ($q) => $q
                ->where(fn ($w) => $w->whereDate('due_date', '>=', today()->toDateString())->whereDate('due_date', '<=', today()->addDay()->toDateString()))
                ->when($withOverdue, fn ($q) => $q->orWhereDate('due_date', '<', today()->toDateString())))
            ->orderBy('due_date')->get();

        $sent = 0;
        foreach ($items->groupBy('responsible_id') as $tasks) {
            $user = $tasks->first()->responsible;
            if ($user?->active) {
                $user->notify(new ActionItemNotification($tasks->values(), 'lembrete'));
                $sent++;
            }
        }

        $this->info("Lembretes enviados: {$sent}.");

        return self::SUCCESS;
    }
}
