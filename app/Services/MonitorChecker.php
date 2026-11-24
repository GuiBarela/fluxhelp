<?php

namespace App\Services;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Monitor;
use App\Models\StatusNotice;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Testa um monitor e trata a mudança de situação:
 *  - caiu (DOWN_AFTER falhas seguidas): abre incidente para a TI e publica o aviso de status;
 *  - voltou: resolve o incidente e encerra o aviso.
 */
class MonitorChecker
{
    public function __construct(
        private MonitorProbe $probe,
        private TicketOpener $opener,
        private TicketNotifier $notifier,
        private TeamsNotifier $teams,
    ) {}

    /** Testa e atualiza a situação. Devolve a situação nova. */
    public function check(Monitor $monitor): string
    {
        $result = $this->probe->probe($monitor);
        $previous = $monitor->status;

        $monitor->fill([
            'last_checked_at' => now(),
            'latency_ms' => $result['latency'],
            'last_error' => $result['error'],
            'failures' => $result['ok'] ? 0 : $monitor->failures + 1,
        ]);

        $status = match (true) {
            $result['ok'] => 'no_ar',
            $monitor->failures >= Monitor::DOWN_AFTER => 'fora',
            default => $previous, // falha isolada: ainda não muda
        };

        if ($status !== $previous) {
            $monitor->status = $status;
            $monitor->status_changed_at = now();
        }
        $monitor->save();

        if ($status === 'fora' && $previous !== 'fora') {
            $this->wentDown($monitor);
        } elseif ($status === 'no_ar' && $previous === 'fora') {
            $this->cameBack($monitor);
        }

        return $status;
    }

    private function wentDown(Monitor $monitor): void
    {
        $monitor->loadMissing(['service', 'creator']);
        $requester = $monitor->creator?->active ? $monitor->creator : User::admins()->orderBy('id')->first();
        if (! $requester) {
            return;
        }

        $name = $monitor->displayName();
        $ticket = $this->opener->open(
            requester: $requester,
            attributes: [
                'title' => "🔴 {$name} fora do ar",
                'description' => "O monitoramento automático detectou que {$monitor->name} ({$monitor->targetLabel()}) não responde desde "
                    .now()->subMinutes(Monitor::DOWN_AFTER - 1)->format('d/m/Y H:i').".\nÚltimo erro: ".($monitor->last_error ?? '—')
                    ."\n\nO chamado é resolvido sozinho quando voltar a responder.",
                'priority' => match ($monitor->service?->criticality) {
                    'alta' => TicketPriority::Urgente,
                    'baixa' => TicketPriority::Media,
                    default => TicketPriority::Alta,
                },
            ],
            event: 'Aberto pelo monitoramento automático',
        );

        $notice = $monitor->publish_notice ? StatusNotice::create([
            'title' => "{$name} fora do ar — a TI já foi avisada",
            'message' => 'Não precisa abrir chamado: já estamos verificando. Este aviso some quando voltar.',
            'level' => 'incidente',
            'created_by' => $requester->id,
        ]) : null;

        $monitor->update(['ticket_id' => $ticket->id, 'status_notice_id' => $notice?->id]);
        $this->teams->monitorDown($monitor->load('ticket'));
    }

    private function cameBack(Monitor $monitor): void
    {
        $monitor->loadMissing(['ticket.requester', 'notice']);
        $monitor->notice?->update(['resolved_at' => now()]);

        $ticket = $monitor->ticket;
        if ($ticket && $ticket->status->isActive()) {
            $minutes = (int) $ticket->created_at->diffInMinutes(now()) + Monitor::DOWN_AFTER - 1;
            DB::transaction(function () use ($ticket, $minutes) {
                $ticket->logEvent(null, 'Voltou a responder às '.now()->format('H:i')." (fora por cerca de {$minutes} min). Resolvido pelo monitoramento.");
                $ticket->transitionTo(TicketStatus::Resolvido);
                $ticket->save();
            });
            $this->notifier->statusChanged($ticket->refresh(), $ticket->requester);
        }

        $monitor->update(['ticket_id' => null, 'status_notice_id' => null]);
        $this->teams->monitorUp($monitor);
    }
}
