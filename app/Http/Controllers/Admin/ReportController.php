<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\TicketTimeEntry;
use App\Support\TicketTrends;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Relatório de atendimento: SLA, tempo de solução e avaliações por técnico e por categoria.
 * Os números são calculados em PHP sobre os chamados do período (funciona igual em MySQL e SQLite).
 */
class ReportController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filters = $request->validate([
            'de' => ['nullable', 'date_format:Y-m-d'],
            'ate' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:de'],
        ]);

        $from = Carbon::parse($filters['de'] ?? now()->startOfMonth())->startOfDay();
        $to = Carbon::parse($filters['ate'] ?? today())->endOfDay();

        $resolved = Ticket::query()
            ->with(['assignee', 'category'])
            ->whereBetween('resolved_at', [$from, $to])
            ->get();

        $opened = Ticket::query()->whereBetween('created_at', [$from, $to])->count();

        return view('admin.reports.index', [
            'from' => $from,
            'to' => $to,
            'summary' => [
                'opened' => $opened,
                'overdueNow' => Ticket::overdue()->count(),
            ] + $this->stats($resolved),
            'byTechnician' => $this->groupStats($resolved, fn (Ticket $t) => $t->assignee?->name ?? 'Sem responsável'),
            'byCategory' => $this->groupStats($resolved, fn (Ticket $t) => $t->category?->name ?? 'Sem categoria'),
            'monthly' => TicketTrends::monthly(12),
            'categoryRanking' => TicketTrends::categoryRanking($from, $to),
            'timeLogged' => $this->hours($from, $to),
            'comments' => Ticket::query()
                ->with(['assignee', 'requester'])
                ->whereNotNull('rating_comment')
                ->whereBetween('rated_at', [$from, $to])
                ->latest('rated_at')
                ->limit(10)
                ->get(),
        ]);
    }

    /**
     * Horas apontadas no período (pela data do trabalho), por técnico e por categoria.
     *
     * @return array{total: int, byTechnician: Collection<string, int>, byCategory: Collection<string, int>}
     */
    private function hours(Carbon $from, Carbon $to): array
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
     * @param  Collection<int, Ticket>  $tickets
     * @return array{resolved: int, slaRate: ?float, avgHours: ?float, avgRating: ?float, ratings: int}
     */
    private function stats(Collection $tickets): array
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
    private function groupStats(Collection $tickets, callable $key): Collection
    {
        return $tickets->groupBy($key)
            ->map(fn (Collection $group) => $this->stats($group))
            ->sortByDesc('resolved');
    }
}
