<?php

namespace App\Console\Commands;

use App\Enums\TicketStatus;
use App\Models\Setting;
use App\Models\Ticket;
use App\Services\TeamsNotifier;
use App\Services\TicketNotifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Automações dos chamados (agendado a cada 5 minutos):
 *  - avisa o técnico quando o prazo está perto de vencer;
 *  - avisa (e escalona para os admins) quando o prazo vence;
 *  - fecha chamados resolvidos que o usuário não confirmou em N dias.
 * Configuração em Gestão → Configurações de atendimento.
 */
class RunTicketAutomations extends Command
{
    protected $signature = 'chamados:automacoes';

    protected $description = 'Avisos de prazo, escalonamento de atrasos e fechamento automático de resolvidos';

    public function handle(TicketNotifier $notifier): int
    {
        $warned = $this->warnUpcomingDeadlines($notifier);
        $breached = $this->flagBreachedDeadlines($notifier);
        $closed = $this->closeStaleResolved($notifier);

        $this->info("Avisos de prazo: {$warned} · Atrasos: {$breached} · Fechados automaticamente: {$closed}");

        return self::SUCCESS;
    }

    private function warnUpcomingDeadlines(TicketNotifier $notifier): int
    {
        $minutes = (int) Setting::get('automacao.aviso_minutos', 60);
        if ($minutes <= 0) {
            return 0;
        }

        $tickets = Ticket::query()->active()->whereNull('sla_paused_at')
            ->whereNull('sla_warned_at')
            ->whereBetween('due_at', [now(), now()->addMinutes($minutes)])
            ->with(['assignee', 'requester', 'category'])
            ->get();

        foreach ($tickets as $ticket) {
            $ticket->forceFill(['sla_warned_at' => now()])->saveQuietly();
            $notifier->slaWarning($ticket);
        }

        return $tickets->count();
    }

    private function flagBreachedDeadlines(TicketNotifier $notifier): int
    {
        $escalate = (bool) Setting::get('automacao.escalar_atraso', true);

        $tickets = Ticket::query()->overdue()->whereNull('sla_breached_at')
            ->with(['assignee', 'requester', 'category'])
            ->get();

        foreach ($tickets as $ticket) {
            $ticket->forceFill(['sla_breached_at' => now()])->saveQuietly();
            $ticket->logEvent(null, 'Prazo (SLA) vencido'.($escalate ? ' — administradores avisados' : ''));
            $notifier->slaBreached($ticket, $escalate);
            app(TeamsNotifier::class)->slaBreached($ticket);
        }

        return $tickets->count();
    }

    private function closeStaleResolved(TicketNotifier $notifier): int
    {
        $days = (int) Setting::get('automacao.fechar_apos_dias', 3);
        if ($days <= 0) {
            return 0;
        }

        $ids = Ticket::query()
            ->where('status', TicketStatus::Resolvido)
            ->where('resolved_at', '<=', now()->subDays($days))
            ->pluck('id');

        $closed = 0;
        foreach ($ids as $id) {
            // Trava o chamado: se o usuário respondeu agora mesmo, ele não é mais "Resolvido".
            $ticket = DB::transaction(function () use ($id, $days) {
                $ticket = Ticket::query()->lockForUpdate()->find($id);
                if ($ticket?->status !== TicketStatus::Resolvido) {
                    return null;
                }
                $ticket->transitionTo(TicketStatus::Fechado);
                $ticket->save();
                $ticket->logEvent(null, "Fechado automaticamente: sem retorno do usuário {$days} dia(s) depois da solução");

                return $ticket;
            });

            if ($ticket) {
                $notifier->autoClosed($ticket, $days);
                $closed++;
            }
        }

        return $closed;
    }
}
