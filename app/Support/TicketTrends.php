<?php

namespace App\Support;

use App\Models\Ticket;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Números para os gráficos de gestão (Relatório e Painel).
 * Calculados em PHP sobre poucos campos, para funcionar igual em MySQL e SQLite.
 */
class TicketTrends
{
    /**
     * Mês a mês: abertos, resolvidos, % resolvido no prazo e tempo médio de solução (horas).
     *
     * @return Collection<int, array{month: string, label: string, opened: int, resolved: int, slaRate: ?float, avgHours: ?float}>
     */
    public static function monthly(int $months = 12, ?Carbon $until = null): Collection
    {
        // Termina no mês de $until (padrão: o mês atual).
        $end = ($until ?? now())->copy()->endOfMonth();
        $start = $end->copy()->startOfMonth()->subMonthsNoOverflow($months - 1);

        $opened = Ticket::query()->whereBetween('created_at', [$start, $end])->pluck('created_at')
            ->countBy(fn (Carbon $d) => $d->format('Y-m'));

        $resolved = Ticket::query()->whereBetween('resolved_at', [$start, $end])
            ->get(['id', 'created_at', 'resolved_at', 'due_at'])
            ->groupBy(fn (Ticket $t) => $t->resolved_at->format('Y-m'));

        return collect(range(0, $months - 1))->map(function (int $i) use ($start, $opened, $resolved) {
            $month = $start->copy()->addMonths($i);
            $key = $month->format('Y-m');
            /** @var Collection<int, Ticket> $done */
            $done = $resolved->get($key, collect());

            return [
                'month' => $key,
                'label' => ucfirst($month->translatedFormat('M/y')),
                'opened' => $opened[$key] ?? 0,
                'resolved' => $done->count(),
                'slaRate' => $done->isEmpty() ? null : round($done->filter(fn (Ticket $t) => $t->metSla())->count() / $done->count() * 100, 1),
                'avgHours' => $done->isEmpty() ? null : round($done->avg(fn (Ticket $t) => $t->created_at->diffInMinutes($t->resolved_at) / 60), 1),
            ];
        });
    }

    /**
     * Satisfação mês a mês (pela data da avaliação): nota média e CSAT (% de notas 4 e 5).
     *
     * @return Collection<int, array{month: string, label: string, ratings: int, avg: ?float, csat: ?float}>
     */
    public static function satisfactionMonthly(int $months = 12): Collection
    {
        $start = now()->startOfMonth()->subMonths($months - 1);

        $rated = Ticket::query()->whereNotNull('rating')->where('rated_at', '>=', $start)
            ->get(['id', 'rating', 'rated_at'])
            ->groupBy(fn (Ticket $t) => $t->rated_at->format('Y-m'));

        return collect(range(0, $months - 1))->map(function (int $i) use ($start, $rated) {
            $month = $start->copy()->addMonths($i);
            $key = $month->format('Y-m');
            $done = $rated->get($key, collect());

            return [
                'month' => $key,
                'label' => ucfirst($month->translatedFormat('M/y')),
                'ratings' => $done->count(),
                'avg' => $done->isEmpty() ? null : round($done->avg('rating'), 1),
                'csat' => $done->isEmpty() ? null : round($done->where('rating', '>=', 4)->count() / $done->count() * 100, 1),
            ];
        });
    }

    /**
     * Categorias com mais chamados abertos no período. Além do limite, o resto vira "Outras".
     *
     * @return Collection<string, int>
     */
    public static function categoryRanking(Carbon $from, Carbon $to, int $limit = 7): Collection
    {
        $counts = Ticket::query()->with('category:id,name')
            ->whereBetween('created_at', [$from, $to])
            ->get(['id', 'category_id'])
            ->countBy(fn (Ticket $t) => $t->category?->name ?? 'Sem categoria')
            ->sortDesc();

        if ($counts->count() <= $limit) {
            return $counts;
        }

        return $counts->take($limit)->put('Outras', $counts->skip($limit)->sum());
    }
}
