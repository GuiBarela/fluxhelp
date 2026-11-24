<?php

namespace App\Support;

use App\Models\Absence;
use App\Models\Employee;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Detecta setor "desfalcado": muita gente do mesmo setor fora ao mesmo tempo.
 * Regra: 2 ou mais pessoas e pelo menos um terço do setor (setor com 1 pessoa nunca conta).
 */
class AbsenceCalendar
{
    public static function limitFor(int $size): int
    {
        return max(2, (int) ceil($size / 3));
    }

    /**
     * Períodos em que algum setor fica desfalcado, entre $from e $to.
     *
     * @return Collection<int, array{sector: string, sector_id: int, from: Carbon, to: Carbon, out: int, size: int, names: string}>
     */
    public static function conflicts(Carbon $from, Carbon $to, ?int $sectorId = null): Collection
    {
        $absences = Absence::between($from, $to)
            ->whereHas('employee', fn ($q) => $q->whereNotNull('sector_id')->when($sectorId, fn ($q) => $q->where('sector_id', $sectorId)))
            ->with('employee:id,name,sector_id', 'employee.sector:id,name')->get();
        if ($absences->count() < 2) {
            return collect();
        }

        $sizes = Employee::active()->whereNotNull('sector_id')->selectRaw('sector_id, count(*) as total')->groupBy('sector_id')->pluck('total', 'sector_id');

        $found = collect();
        foreach ($absences->groupBy(fn (Absence $a) => $a->employee->sector_id) as $sid => $items) {
            $size = (int) ($sizes[$sid] ?? 0);
            if ($size < 2) {
                continue;
            }
            $limit = self::limitFor($size);

            // Dia a dia: junta os dias seguidos em que o setor passa do limite.
            $current = null;
            for ($day = $from->copy()->startOfDay(); $day->lte($to); $day->addDay()) {
                $out = $items->filter(fn (Absence $a) => $a->covers($day));
                if ($out->count() >= $limit) {
                    $names = $out->map(fn ($a) => $a->employee->name)->unique()->sort()->join(', ');
                    if ($current && $current['names'] === $names) {
                        $current['to'] = $day->copy();
                    } else {
                        if ($current) {
                            $found->push($current);
                        }
                        $current = ['sector' => $items->first()->employee->sector->name, 'sector_id' => (int) $sid, 'from' => $day->copy(), 'to' => $day->copy(), 'out' => $out->count(), 'size' => $size, 'names' => $names];
                    }
                } elseif ($current) {
                    $found->push($current);
                    $current = null;
                }
            }
            if ($current) {
                $found->push($current);
            }
        }

        return $found->sortBy('from')->values();
    }
}
