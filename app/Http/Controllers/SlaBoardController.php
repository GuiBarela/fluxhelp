<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\Ticket;
use App\Support\ServiceReport;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Painel de SLA em tempo real: chamados atrasados (vermelho), perto de vencer (amarelo)
 * e o % cumprido no mês por técnico e por setor. Atualiza sozinho a cada minuto (dá para deixar numa TV).
 */
class SlaBoardController extends Controller
{
    /** "Em risco" = vence nas próximas 2 horas. */
    public const RISK_MINUTES = 120;

    public function __invoke(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->isStaff() || $user->hasPermission(Permission::Reports), 403);

        $with = ['requester', 'assignee', 'category'];
        $overdue = Ticket::overdue()->with($with)->orderBy('due_at')->get();
        $atRisk = Ticket::atRisk(self::RISK_MINUTES)->with($with)->orderBy('due_at')->get();

        $month = ServiceReport::resolvedBetween(now()->startOfMonth(), now());
        $active = Ticket::active();

        return view('sla.index', [
            'overdue' => $overdue,
            'atRisk' => $atRisk,
            'counts' => [
                'overdue' => $overdue->count(),
                'noFirstResponse' => Ticket::awaitingFirstResponse()->count(),
                'atRisk' => $atRisk->count(),
                'paused' => (clone $active)->whereNotNull('sla_paused_at')->count(),
                'onTrack' => (clone $active)->whereNull('sla_paused_at')->where('due_at', '>', now()->addMinutes(self::RISK_MINUTES))->count(),
            ],
            'month' => ServiceReport::stats($month),
            'byTechnician' => ServiceReport::groupStats($month, fn (Ticket $t) => $t->assignee?->name ?? 'Sem responsável'),
            'bySector' => ServiceReport::groupStats($month, fn (Ticket $t) => $t->requester?->sector?->name ?? 'Sem setor'),
            // Atrasados agora, por responsável (para saber quem precisa de ajuda).
            'overdueByAssignee' => $overdue->countBy(fn (Ticket $t) => $t->assignee?->name ?? 'Sem responsável')->sortDesc(),
        ]);
    }
}
