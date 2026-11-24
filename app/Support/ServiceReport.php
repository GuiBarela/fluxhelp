<?php

namespace App\Support;

use App\Models\Asset;
use App\Models\Ticket;
use App\Models\TicketTimeEntry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Números do atendimento num período: usados pelo Relatório de atendimento, pelo
 * painel de SLA e pelo relatório mensal por e-mail.
 * Calculados em PHP sobre os chamados do período (funciona igual em MySQL e SQLite).
 */
class ServiceReport
{
    /**
     * @return array{
     *     summary: array<string, mixed>,
     *     byTechnician: Collection, byCategory: Collection, bySector: Collection,
     *     categoryRanking: Collection, timeLogged: array, comments: Collection,
     *     satisfaction: array, topAssets: Collection
     * }
     */
    public static function build(Carbon $from, Carbon $to): array
    {
        $resolved = self::resolvedBetween($from, $to);

        return [
            'summary' => [
                'opened' => Ticket::query()->whereBetween('created_at', [$from, $to])->count(),
                'overdueNow' => Ticket::overdue()->count(),
                'firstResponseRate' => self::firstResponseRate($from, $to),
            ] + self::stats($resolved),
            'byTechnician' => self::groupStats($resolved, fn (Ticket $t) => $t->assignee?->name ?? 'Sem responsável'),
            'byCategory' => self::groupStats($resolved, fn (Ticket $t) => $t->category?->name ?? 'Sem categoria'),
            'bySector' => self::groupStats($resolved, fn (Ticket $t) => $t->requester?->sector?->name ?? 'Sem setor'),
            'categoryRanking' => TicketTrends::categoryRanking($from, $to),
            'timeLogged' => self::hours($from, $to),
            'comments' => Ticket::query()
                ->with(['assignee', 'requester'])
                ->whereNotNull('rating_comment')
                ->whereBetween('rated_at', [$from, $to])
                ->latest('rated_at')
                ->limit(10)
                ->get(),
            'satisfaction' => self::satisfaction($from, $to),
            'topAssets' => self::topAssets($from, $to),
        ];
    }

    /**
     * % dos chamados abertos no período que tiveram a primeira resposta da TI dentro do prazo.
     * Conta os já respondidos e os que estouraram o prazo sem resposta; ignora os que ainda estão no prazo.
     */
    public static function firstResponseRate(Carbon $from, Carbon $to): ?float
    {
        $tickets = Ticket::query()
            ->whereBetween('created_at', [$from, $to])
            ->whereNotNull('first_response_due_at')
            ->whereNull('merged_into_id')
            ->where(fn ($q) => $q->whereNotNull('first_response_at')->orWhere('first_response_due_at', '<', now()))
            ->get(['id', 'first_response_at', 'first_response_due_at']);

        return $tickets->isEmpty() ? null
            : round($tickets->filter(fn (Ticket $t) => $t->metFirstResponse() === true)->count() / $tickets->count() * 100, 1);
    }

    /** @return Collection<int, Ticket> */
    public static function resolvedBetween(Carbon $from, Carbon $to): Collection
    {
        return Ticket::query()
            ->with(['assignee', 'category', 'requester.sector'])
            ->whereBetween('resolved_at', [$from, $to])
            ->get();
    }

    /**
     * @param  Collection<int, Ticket>  $tickets
     * @return array{resolved: int, slaRate: ?float, avgHours: ?float, avgRating: ?float, ratings: int}
     */
    public static function stats(Collection $tickets): array
    {
        $rated = $tickets->whereNotNull('rating');

        return [
            'resolved' => $tickets->count(),
            'slaRate' => $tickets->isEmpty() ? null : round($tickets->filter(fn (Ticket $t) => $t->metSla())->count() / $tickets->count() * 100, 1),
            'avgHours' => $tickets->isEmpty() ? null : round($tickets->avg(fn (Ticket $t) => $t->created_at->diffInMinutes($t->resolved_at) / 60), 1),
            'avgRating' => $rated->isEmpty() ? null : round($rated->avg('rating'), 1),
            'ratings' => $rated->count(),
        ];
    }

    /**
     * @param  Collection<int, Ticket>  $tickets
     * @return Collection<string, array{resolved: int, slaRate: ?float, avgHours: ?float, avgRating: ?float, ratings: int}>
     */
    public static function groupStats(Collection $tickets, callable $key): Collection
    {
        return $tickets->groupBy($key)
            ->map(fn (Collection $group) => self::stats($group))
            ->sortByDesc('resolved');
    }

    /**
     * Horas apontadas no período (pela data do trabalho), por técnico e por categoria.
     *
     * @return array{total: int, byTechnician: Collection<string, int>, byCategory: Collection<string, int>}
     */
    public static function hours(Carbon $from, Carbon $to): array
    {
        $entries = TicketTimeEntry::query()
            ->with(['user:id,name', 'ticket:id,category_id', 'ticket.category:id,name'])
            ->whereBetween('worked_on', [$from->toDateString(), $to->toDateString()])
            ->get();

        $sum = fn (callable $key) => $entries->groupBy($key)->map->sum('minutes')->sortDesc();

        return [
            'total' => (int) $entries->sum('minutes'),
            'byTechnician' => $sum(fn (TicketTimeEntry $e) => $e->user->name),
            'byCategory' => $sum(fn (TicketTimeEntry $e) => $e->ticket?->category?->name ?? 'Sem categoria'),
        ];
    }

    /**
     * Satisfação (avaliações feitas no período):
     *  - CSAT = % de notas 4 e 5 entre as avaliações;
     *  - taxa de resposta = chamados fechados no período que receberam nota;
     *  - distribuição das notas, por técnico e as avaliações ruins (1 e 2) para acompanhar.
     *
     * @return array{rated: int, avg: ?float, csat: ?float, responseRate: ?float, closed: int,
     *     distribution: array<int, int>, byTechnician: Collection, negatives: Collection}
     */
    public static function satisfaction(Carbon $from, Carbon $to): array
    {
        $rated = Ticket::query()->with(['assignee', 'requester'])
            ->whereNotNull('rating')
            ->whereBetween('rated_at', [$from, $to])
            ->latest('rated_at')
            ->get();

        // Chamados que o solicitante poderia ter avaliado (fechados no período, sem os duplicados mesclados).
        $closed = Ticket::query()->whereBetween('closed_at', [$from, $to])->whereNull('merged_into_id');
        $closedCount = (clone $closed)->count();
        $closedRated = (clone $closed)->whereNotNull('rating')->count();

        $csat = fn (Collection $c) => $c->isEmpty() ? null : round($c->where('rating', '>=', 4)->count() / $c->count() * 100, 1);

        return [
            'rated' => $rated->count(),
            'avg' => $rated->isEmpty() ? null : round($rated->avg('rating'), 1),
            'csat' => $csat($rated),
            'responseRate' => $closedCount === 0 ? null : round($closedRated / $closedCount * 100, 1),
            'closed' => $closedCount,
            'distribution' => collect(range(5, 1))->mapWithKeys(fn (int $n) => [$n => $rated->where('rating', $n)->count()])->all(),
            'byTechnician' => $rated->groupBy(fn (Ticket $t) => $t->assignee?->name ?? 'Sem responsável')
                ->map(fn (Collection $g) => ['ratings' => $g->count(), 'avg' => round($g->avg('rating'), 1), 'csat' => $csat($g)])
                ->sortByDesc('ratings'),
            'negatives' => $rated->where('rating', '<=', 2)->values(),
        ];
    }

    /**
     * Equipamentos com mais chamados abertos no período (os que dão mais problema).
     *
     * @return Collection<int, array{asset: Asset, total: int}>
     */
    public static function topAssets(Carbon $from, Carbon $to, int $limit = 10): Collection
    {
        $counts = Ticket::query()
            ->whereNotNull('asset_id')
            ->whereBetween('created_at', [$from, $to])
            ->pluck('asset_id')
            ->countBy()
            ->sortDesc()
            ->take($limit);

        $assets = Asset::query()->with('employee:id,name')->findMany($counts->keys())->keyBy('id');

        return $counts->map(fn (int $total, int $id) => ['asset' => $assets[$id] ?? null, 'total' => $total])
            ->filter(fn (array $row) => $row['asset'] !== null)
            ->values();
    }
}
