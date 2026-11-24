<?php

namespace App\Services;

use App\Jobs\SendTeamsMessage;
use App\Models\Monitor;
use App\Models\Setting;
use App\Models\Ticket;

/**
 * Avisos num canal do Microsoft Teams (webhook configurado em Configurações de atendimento).
 * Só os eventos que pedem ação rápida: chamado urgente, prazo vencido e monitor que caiu/voltou.
 * Vai pela fila: se o Teams estiver lento ou fora, a tela de ninguém trava.
 */
class TeamsNotifier
{
    public const EVENTS = [
        'teams.urgentes' => 'Chamado novo com prioridade urgente',
        'teams.atrasos' => 'Chamado que passou do prazo (SLA)',
        'teams.monitor' => 'Monitoramento: algo caiu ou voltou',
    ];

    public static function enabled(string $event): bool
    {
        return filled(Setting::get('teams.webhook')) && (bool) Setting::get($event, true);
    }

    public function urgentTicket(Ticket $ticket): void
    {
        if ($ticket->priority->value !== 'urgente' || ! self::enabled('teams.urgentes')) {
            return;
        }

        $ticket->loadMissing(['requester', 'category']);
        $this->send("🚨 Chamado urgente {$ticket->number}", $ticket->title, [
            'Solicitante' => $ticket->requester->name.($ticket->requester->department ? " ({$ticket->requester->department})" : ''),
            'Categoria' => $ticket->category?->name ?? '—',
            'Prazo' => $ticket->due_at?->format('d/m H:i') ?? '—',
        ], route('tickets.show', $ticket), 'attention');
    }

    public function slaBreached(Ticket $ticket): void
    {
        if (! self::enabled('teams.atrasos')) {
            return;
        }

        $ticket->loadMissing(['assignee']);
        $this->send("🔴 {$ticket->number} passou do prazo", $ticket->title, [
            'Prioridade' => $ticket->priority->label(),
            'Responsável' => $ticket->assignee?->name ?? 'ninguém assumiu',
            'Venceu em' => $ticket->due_at?->format('d/m H:i') ?? '—',
        ], route('tickets.show', $ticket), 'attention');
    }

    public function monitorDown(Monitor $monitor): void
    {
        if (! self::enabled('teams.monitor')) {
            return;
        }

        $this->send("🔴 {$monitor->displayName()} fora do ar", "{$monitor->name} ({$monitor->targetLabel()}) não responde.", [
            'Erro' => $monitor->last_error ?? '—',
            'Chamado' => $monitor->ticket?->number ?? '—',
        ], $monitor->ticket ? route('tickets.show', $monitor->ticket) : route('monitors.index'), 'attention');
    }

    public function monitorUp(Monitor $monitor): void
    {
        if (! self::enabled('teams.monitor')) {
            return;
        }

        $this->send("🟢 {$monitor->displayName()} voltou", "{$monitor->name} ({$monitor->targetLabel()}) voltou a responder.", [], route('monitors.index'), 'good');
    }

    /** @param  array<string, string>  $facts */
    private function send(string $title, string $text, array $facts, string $url, string $color): void
    {
        SendTeamsMessage::dispatch((string) Setting::get('teams.webhook'), $title, $text, $facts, $url, $color);
    }
}
