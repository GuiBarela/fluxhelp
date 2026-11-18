<?php

namespace App\Console\Commands;

use App\Enums\TicketStatus;
use App\Models\RecurringTicket;
use App\Services\TicketOpener;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Abre os chamados recorrentes que chegaram na hora. Se o agendador ficou parado,
 * abre só uma ocorrência (não uma pilha de atrasados) e segue para a próxima data.
 */
class CreateRecurringTickets extends Command
{
    protected $signature = 'chamados:recorrentes';

    protected $description = 'Abre os chamados recorrentes programados';

    public function handle(TicketOpener $opener): int
    {
        $created = 0;

        $dueIds = RecurringTicket::where('active', true)->where('next_run_at', '<=', now())->pluck('id');

        foreach ($dueIds as $id) {
            // Trava a linha: duas execuções ao mesmo tempo não abrem o chamado duas vezes.
            $recurring = DB::transaction(function () use ($id): ?RecurringTicket {
                $recurring = RecurringTicket::with(['requester', 'assignee'])->lockForUpdate()->find($id);
                if (! $recurring?->active || $recurring->next_run_at === null || $recurring->next_run_at->isFuture()) {
                    return null;
                }

                $recurring->forceFill([
                    'last_run_at' => now(),
                    'next_run_at' => $recurring->nextRunAfter(now()),
                ])->saveQuietly();

                return $recurring;
            });

            if ($recurring === null) {
                continue;
            }

            $opener->open(
                requester: $recurring->requester,
                attributes: [
                    'title' => $recurring->title,
                    'description' => $recurring->description,
                    'category_id' => $recurring->category_id,
                    'priority' => $recurring->priority,
                    'status' => TicketStatus::Aberto,
                    // Responsável desativado: deixa a regra da categoria escolher.
                    'assignee_id' => $recurring->assignee?->active ? $recurring->assignee_id : null,
                    'recurring_ticket_id' => $recurring->id,
                ],
                event: 'Chamado recorrente aberto automaticamente ('.$recurring->describeRule().')',
            );
            $created++;
        }

        $this->info("{$created} chamado(s) recorrente(s) aberto(s).");

        return self::SUCCESS;
    }
}
