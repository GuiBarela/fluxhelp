<?php

namespace App\Support;

use App\Enums\Permission;
use App\Models\Absence;
use App\Models\ActionItem;
use App\Models\Employee;
use App\Models\ExpenseClaim;
use App\Models\Goal;
use App\Models\OneOnOne;
use App\Models\OneOnOneItem;
use App\Models\Policy;
use App\Models\Project;
use App\Models\PurchaseRequest;
use App\Models\Sector;
use App\Models\SectorRequest;
use App\Models\SupplyItem;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Tudo de um setor numa tela ("Meu setor") e no resumo semanal do gestor:
 * pessoas, aprovações, compras, orçamento, tarefas, metas, estoque, pedidos, políticas, projetos e 1:1.
 */
class SectorSummary
{
    /** Setores que esta pessoa acompanha: os que gerencia; a diretoria e o administrador, todos. */
    public static function sectorsFor(User $user): Collection
    {
        $all = $user->isAdmin() || $user->hasPermission(Permission::Executive);

        return Sector::query()->when(! $all, fn ($q) => $q->where('manager_id', $user->id))->orderBy('name')->get(['id', 'name', 'manager_id']);
    }

    public static function build(Sector $sector, User $viewer): array
    {
        $userIds = User::where('active', true)->where('sector_id', $sector->id)->pluck('id');
        $employees = Employee::active()->where('sector_id', $sector->id)->count();

        $absences = Absence::between(today(), today()->addDays(14))->with('employee:id,name,sector_id')
            ->whereHas('employee', fn ($q) => $q->where('sector_id', $sector->id))->orderBy('starts_on')->get();

        $purchases = PurchaseRequest::open()->where('sector_id', $sector->id)->get();
        $year = now()->year;

        // Políticas: quantas pessoas do setor ainda não aceitaram a versão atual.
        $policies = Policy::active()->where('requires_acceptance', true)->with('currentVersion')->get()
            ->map(function (Policy $p) use ($userIds) {
                $accepted = $p->currentVersion ? $p->currentVersion->acceptances()->whereIn('users.id', $userIds)->count() : 0;

                return ['policy' => $p, 'missing' => $userIds->count() - $accepted];
            })->filter(fn ($r) => $r['missing'] > 0)->values();

        $requests = SectorRequest::active()->where('sector_id', $sector->id);
        $goals = Goal::active()->where('sector_id', $sector->id)->with(['values' => fn ($q) => $q->whereDate('month', now()->startOfMonth()->toDateString())])->get();

        return [
            'sector' => $sector,
            'people' => [
                'employees' => $employees,
                'users' => $userIds->count(),
                'outToday' => $absences->filter(fn (Absence $a) => $a->covers(today()))->values(),
                'upcoming' => $absences->reject(fn (Absence $a) => $a->covers(today()))->values(),
            ],
            'approvals' => [
                'purchases' => PurchaseRequest::awaitingDecisionBy($viewer)->count(),
                'expenses' => ExpenseClaim::awaitingDecisionBy($viewer)->count(),
                'catalog' => Ticket::awaitingApprovalBy($viewer)->count(),
            ],
            'purchases' => [
                'open' => $purchases->count(),
                'stalled' => $purchases->filter->isStalled()->values(),
                'budget' => PurchaseWorkflow::budgetUsage($sector->id, $year),
            ],
            'expensesPending' => ExpenseClaim::where('sector_id', $sector->id)->whereIn('status', ['enviado', 'aprovado'])->count(),
            'tasks' => ActionItem::pending()->whereIn('responsible_id', $userIds)->with(['responsible:id,name', 'meeting:id,title'])
                ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')->orderBy('due_date')->get(),
            'goals' => $goals->map(fn (Goal $g) => ['goal' => $g, 'situation' => $g->situationFor(now()), 'actual' => $g->valueFor(now())?->actual, 'target' => $g->targetFor(now())]),
            'lowStock' => SupplyItem::active()->low()->where('sector_id', $sector->id)->get(),
            'requests' => [
                'open' => (clone $requests)->count(),
                'unassigned' => (clone $requests)->whereNull('assignee_id')->count(),
                'overdue' => (clone $requests)->whereNotNull('due_at')->where('due_at', '<', now())->count(),
            ],
            'policies' => $policies,
            'projects' => Project::open()->where('sector_id', $sector->id)->with(['owner:id,name', 'milestones'])->get(),
            'oneOnOnes' => self::oneOnOnes($viewer),
        ];
    }

    /** Para o gestor: quem da equipe está sem conversa há 60+ dias e combinados atrasados. */
    private static function oneOnOnes(User $manager): array
    {
        $team = OneOnOne::teamOf($manager);
        if ($team->isEmpty()) {
            return ['team' => 0, 'stale' => collect(), 'overdueItems' => 0];
        }
        $last = OneOnOne::where('manager_id', $manager->id)->selectRaw('employee_id, max(held_on) as last_on')->groupBy('employee_id')->pluck('last_on', 'employee_id');

        return [
            'team' => $team->count(),
            'stale' => $team->filter(fn (Employee $e) => ! isset($last[$e->id]) || Carbon::parse($last[$e->id])->lt(today()->subDays(60)))->values(),
            'overdueItems' => OneOnOneItem::whereNull('done_at')->whereNotNull('due_date')->whereDate('due_date', '<', today()->toDateString())
                ->whereHas('conversation', fn ($q) => $q->where('manager_id', $manager->id))->count(),
        ];
    }

    /** Linhas curtas do que pede atenção (para o e-mail de segunda). */
    public static function attention(array $s): array
    {
        $lines = [];
        $a = $s['approvals'];
        if ($n = $a['purchases'] + $a['expenses'] + $a['catalog']) {
            $lines[] = "{$n} aprovação(ões) esperando você";
        }
        if ($s['purchases']['stalled']->isNotEmpty()) {
            $lines[] = $s['purchases']['stalled']->count().' compra(s) do setor parada(s)';
        }
        if (($pct = $s['purchases']['budget']['pct']) !== null && $pct >= 80) {
            $lines[] = 'Orçamento de compras do ano em '.number_format($pct, 0, ',', '.').'%';
        }
        if ($late = $s['tasks']->filter->isOverdue()->count()) {
            $lines[] = "{$late} tarefa(s) de reunião atrasada(s) na equipe";
        }
        if ($below = collect($s['goals'])->where('situation', 'abaixo')->count()) {
            $lines[] = "{$below} meta(s) abaixo no mês";
        }
        if ($missing = collect($s['goals'])->where('situation', 'sem_valor')->count()) {
            $lines[] = "{$missing} meta(s) sem lançamento no mês";
        }
        if ($s['lowStock']->isNotEmpty()) {
            $lines[] = $s['lowStock']->count().' item(ns) de estoque no mínimo';
        }
        if ($s['requests']['overdue']) {
            $lines[] = "{$s['requests']['overdue']} pedido(s) ao setor atrasado(s)";
        }
        if ($s['policies']->isNotEmpty()) {
            $lines[] = 'Política(s) sem aceite de toda a equipe: '.$s['policies']->map(fn ($r) => $r['policy']->title." ({$r['missing']})")->join(', ');
        }
        if ($red = $s['projects']->filter(fn (Project $p) => $p->effectiveHealth() !== 'verde')->count()) {
            $lines[] = "{$red} projeto(s) do setor em atenção ou risco";
        }
        if ($s['oneOnOnes']['stale']->isNotEmpty()) {
            $lines[] = $s['oneOnOnes']['stale']->count().' pessoa(s) da equipe sem conversa individual há 60+ dias';
        }
        if ($s['people']['upcoming']->isNotEmpty() || $s['people']['outToday']->isNotEmpty()) {
            $lines[] = 'Ausências: '.$s['people']['outToday']->concat($s['people']['upcoming'])->map(fn (Absence $x) => $x->employee->name.' '.$x->periodLabel())->join(', ');
        }

        return $lines;
    }
}
