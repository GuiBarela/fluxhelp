<?php

namespace App\Support;

use App\Models\Absence;
use App\Models\ActionItem;
use App\Models\Announcement;
use App\Models\CompanyDeadline;
use App\Models\Employee;
use App\Models\EmployeeProcess;
use App\Models\Goal;
use App\Models\Monitor;
use App\Models\Problem;
use App\Models\PurchaseRequest;
use App\Models\SectorBudget;
use App\Models\Ticket;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Números do Painel da diretoria: um mês (comparado com o anterior) de atendimento, pessoas,
 * custos recorrentes e vencimentos. Reaproveita os cálculos do Relatório e dos Custos de TI.
 */
class ExecutiveSummary
{
    public static function build(Carbon $month): array
    {
        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth();
        $prevFrom = $from->copy()->subMonthNoOverflow()->startOfMonth();
        $prevTo = $prevFrom->copy()->endOfMonth();

        return [
            'service' => self::service($from, $to, $prevFrom, $prevTo),
            'people' => self::people($from, $to),
            'costs' => self::costs(),
            'deadlines' => self::deadlines(60),
            'infra' => [
                'monitors' => Monitor::active()->count(),
                'down' => Monitor::active()->where('status', 'fora')->get(['id', 'name', 'it_service_id', 'status_changed_at']),
                'problems' => Problem::open()->count(),
            ],
            'trend' => TicketTrends::monthly(6, $month),
            'purchases' => self::purchases($from, $to),
            'management' => self::management($month),
        ];
    }

    /** Compras do mês: aprovado, entregue, onde estão paradas, tempos médios e orçamento do ano. */
    private static function purchases(Carbon $from, Carbon $to): array
    {
        $approved = PurchaseRequest::with('sector:id,name')->whereIn('status', PurchaseWorkflow::APPROVED)
            ->whereBetween('decided_at', [$from, $to])->get();
        $decided = PurchaseRequest::whereNotNull('decided_at')->whereBetween('decided_at', [$from, $to])->get(['id', 'created_at', 'decided_at']);
        $delivered = PurchaseRequest::where('status', 'entregue')->whereBetween('delivered_at', [$from, $to])->get();
        $open = PurchaseRequest::open()->get(['id', 'status', 'status_since', 'created_at', 'expected_delivery', 'estimated_total', 'final_total']);

        $avgDays = fn ($items, $start, $end) => $items->isEmpty() ? null
            : round($items->avg(fn ($p) => max(0, $p->{$start}->diffInHours($p->{$end}, false)) / 24), 1);

        $year = $from->year;
        $budgets = SectorBudget::with('sector:id,name')->where('year', $year)->get()
            ->map(fn (SectorBudget $b) => ['sector' => $b->sector->name] + PurchaseWorkflow::budgetUsage($b->sector_id, $year))
            ->sortByDesc('pct')->values();

        return [
            'approvedCount' => $approved->count(),
            'approvedAmount' => round($approved->sum(fn (PurchaseRequest $p) => $p->amount()), 2),
            'deliveredCount' => $delivered->count(),
            'deliveredAmount' => round($delivered->sum(fn (PurchaseRequest $p) => $p->amount()), 2),
            'avgApprovalDays' => $avgDays($decided, 'created_at', 'decided_at'),
            'avgDeliveryDays' => $avgDays($delivered->filter(fn ($p) => $p->decided_at), 'decided_at', 'delivered_at'),
            'stages' => collect(PurchaseRequest::STAGES)->map(fn ($info, $stage) => [
                'label' => $info[0],
                'count' => $open->filter(fn ($p) => $p->stage() === $stage)->count(),
                'stalled' => $open->filter(fn ($p) => $p->stage() === $stage && $p->isStalled())->count(),
            ]),
            'pendingApproval' => round($open->where('status', 'aguardando_aprovacao')->sum(fn ($p) => $p->amount()), 2),
            'bySector' => $approved->groupBy(fn ($p) => $p->sector?->name ?? 'Sem setor')
                ->map(fn ($g) => round($g->sum(fn ($p) => $p->amount()), 2))->sortDesc()->take(6),
            'budgetYear' => $year,
            'budgets' => $budgets,
        ];
    }

    /** Gestão: tarefas de reunião, metas do mês, comunicados recentes e ausências. */
    private static function management(Carbon $month): array
    {
        $goals = Goal::active()->with(['sector:id,name', 'responsible:id,name', 'values' => fn ($q) => $q->whereDate('month', $month->copy()->startOfMonth()->toDateString())])->get();
        $goalRows = $goals->map(function (Goal $g) use ($month) {
            $value = $g->valueFor($month);
            $actual = $value?->actual !== null ? (float) $value->actual : null;
            $target = $g->targetFor($month);

            return ['goal' => $g, 'actual' => $actual, 'target' => $target, 'situation' => $g->situation($actual, $target), 'pct' => $g->achievement($actual, $target)];
        });

        $nextWeek = today()->addDays(7);

        return [
            'tasksOverdue' => ActionItem::overdue()->with('responsible:id,name')->orderBy('due_date')->get(),
            'tasksOpen' => ActionItem::pending()->count(),
            'tasksDoneInMonth' => ActionItem::where('status', 'concluida')->whereBetween('done_at', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])->count(),
            'goals' => $goalRows,
            'goalCounts' => $goalRows->countBy('situation'),
            'announcements' => Announcement::published()->where('requires_ack', true)->latest('published_at')->limit(3)->withCount('readers')->get()
                ->map(fn (Announcement $a) => ['item' => $a, 'audience' => $a->audienceQuery()->count()]),
            'absentToday' => Absence::between(today(), today())->with('employee:id,name,sector_id')->get(),
            'absentWeek' => Absence::between(today()->addDay(), $nextWeek)->count(),
            'absenceConflicts' => AbsenceCalendar::conflicts(today(), today()->addDays(30)),
        ];
    }

    /** Atendimento de TI no mês e no mês anterior. */
    private static function service(Carbon $from, Carbon $to, Carbon $prevFrom, Carbon $prevTo): array
    {
        $period = fn (Carbon $a, Carbon $b) => [
            'opened' => Ticket::query()->whereBetween('created_at', [$a, $b])->whereNull('merged_into_id')->count(),
            'csat' => ServiceReport::satisfaction($a, $b)['csat'],
        ] + ServiceReport::stats(ServiceReport::resolvedBetween($a, $b));

        $bySector = Ticket::query()->with('requester.sector:id,name')
            ->whereBetween('created_at', [$from, $to])->whereNull('merged_into_id')
            ->get(['id', 'requester_id'])
            ->countBy(fn (Ticket $t) => $t->requester?->sector?->name ?? 'Sem setor')
            ->sortDesc()->take(6);

        return [
            'current' => $period($from, $to),
            'previous' => $period($prevFrom, $prevTo),
            'backlog' => Ticket::active()->count(),
            'overdue' => Ticket::overdue()->count(),
            'bySector' => $bySector,
        ];
    }

    /** Quadro de pessoas, admissões e desligamentos. */
    private static function people(Carbon $from, Carbon $to): array
    {
        $active = Employee::active()->with('sector:id,name')->get(['id', 'sector_id']);
        $processes = EmployeeProcess::query()->where('status', '!=', 'cancelado')
            ->whereBetween('effective_date', [$from->toDateString(), $to->toDateString()])
            ->get(['id', 'type']);
        $offboardings = $processes->where('type', 'desligamento')->count();

        return [
            'headcount' => $active->count(),
            'bySector' => $active->countBy(fn (Employee $e) => $e->sector?->name ?? 'Sem setor')->sortDesc(),
            'admissions' => $processes->where('type', 'admissao')->count(),
            'offboardings' => $offboardings,
            'turnover' => $active->isEmpty() ? null : round($offboardings / $active->count() * 100, 1),
            'upcoming' => EmployeeProcess::open()->with('sector:id,name')
                ->whereBetween('effective_date', [today()->toDateString(), today()->addDays(30)->toDateString()])
                ->orderBy('effective_date')->get(),
        ];
    }

    /** Custos recorrentes: TI (licenças + contratos) e os vencimentos da empresa com valor. */
    private static function costs(): array
    {
        $it = ItCosts::summary(60);
        $company = CompanyDeadline::active()->whereNotNull('cost')->get();
        $companyMonthly = round($company->sum(fn (CompanyDeadline $d) => $d->monthlyCost()), 2);
        $byKind = $company->groupBy(fn (CompanyDeadline $d) => $d->kindLabel())
            ->map(fn (Collection $g) => round($g->sum(fn (CompanyDeadline $d) => $d->monthlyCost()), 2))
            ->filter(fn ($v) => $v > 0);
        if ($it['monthly'] > 0) {
            $byKind['TI (licenças e contratos)'] = $it['monthly'];
        }

        return [
            'itMonthly' => $it['monthly'],
            'companyMonthly' => $companyMonthly,
            'monthly' => round($it['monthly'] + $companyMonthly, 2),
            'byKind' => $byKind->sortDesc(),
            'purchases' => $it['purchases'],
            'itUpcoming' => $it['upcoming'],
        ];
    }

    /**
     * Vencidos e o que vence nos próximos dias: vencimentos da empresa + licenças/contratos de TI.
     *
     * @return array{overdue: Collection, upcoming: Collection}
     */
    private static function deadlines(int $days): array
    {
        $company = CompanyDeadline::active()->with('responsible:id,name')->where('expires_at', '<=', today()->addDays($days))->orderBy('expires_at')->get();

        $upcoming = $company->filter(fn (CompanyDeadline $d) => $d->daysLeft() >= 0)
            ->map(fn (CompanyDeadline $d) => [
                'date' => $d->expires_at, 'what' => $d->kindLabel(), 'name' => $d->name,
                'value' => $d->costLabel(), 'url' => route('deadlines.edit', $d), 'who' => $d->responsible?->name,
            ])
            ->concat(ItCosts::upcoming($days)->map(fn (array $i) => $i + ['who' => 'TI']))
            ->sortBy('date')->values();

        return [
            'overdue' => $company->filter(fn (CompanyDeadline $d) => $d->daysLeft() < 0)->values(),
            'upcoming' => $upcoming,
        ];
    }
}
