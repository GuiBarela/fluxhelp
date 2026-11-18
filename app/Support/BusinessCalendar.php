<?php

namespace App\Support;

use App\Models\Holiday;
use App\Models\Setting;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Calendário de expediente usado no prazo (SLA) dos chamados.
 * O prazo só corre nos dias úteis configurados, entre o início e o fim do expediente,
 * e não corre nos feriados cadastrados. Com o horário comercial desligado, corre 24h.
 */
class BusinessCalendar
{
    /** Para não travar em configurações impossíveis (ex.: nenhum dia útil). */
    private const MAX_DAYS = 3660;

    /**
     * @param  list<int>  $workdays  dias úteis no padrão ISO (1 = segunda ... 7 = domingo)
     * @param  list<string>  $holidays  datas Y-m-d
     */
    public function __construct(
        public readonly bool $businessHoursOnly = true,
        public readonly array $workdays = [1, 2, 3, 4, 5],
        public readonly string $start = '08:00',
        public readonly string $end = '18:00',
        public readonly array $holidays = [],
    ) {}

    /** Calendário com o que está configurado em Gestão → Configurações de atendimento. */
    public static function current(): self
    {
        return new self(
            businessHoursOnly: (bool) Setting::get('expediente.ativo', true),
            workdays: array_map('intval', (array) Setting::get('expediente.dias', [1, 2, 3, 4, 5])),
            start: (string) Setting::get('expediente.inicio', '08:00'),
            end: (string) Setting::get('expediente.fim', '18:00'),
            holidays: Holiday::query()->pluck('date')->map(fn ($d) => Carbon::parse($d)->toDateString())->all(),
        );
    }

    public function isWorkingDay(CarbonInterface $date): bool
    {
        return in_array($date->isoWeekday(), $this->workdays, true)
            && ! in_array($date->toDateString(), $this->holidays, true);
    }

    /** Soma minutos de expediente a partir de uma data. */
    public function addMinutes(CarbonInterface $from, int $minutes): Carbon
    {
        $cursor = Carbon::instance($from)->copy()->second(0);

        if (! $this->businessHoursOnly) {
            return $cursor->addMinutes($minutes);
        }

        for ($i = 0; $i < self::MAX_DAYS; $i++) {
            [$dayStart, $dayEnd] = $this->window($cursor);

            if (! $this->isWorkingDay($cursor) || $cursor->gte($dayEnd)) {
                $cursor = $this->window($cursor->copy()->addDay())[0];

                continue;
            }

            if ($cursor->lt($dayStart)) {
                $cursor = $dayStart;
            }

            $available = (int) $cursor->diffInMinutes($dayEnd);
            if ($minutes <= $available) {
                return $cursor->addMinutes($minutes);
            }

            $minutes -= $available;
            $cursor = $this->window($cursor->copy()->addDay())[0];
        }

        return $cursor;
    }

    /** Minutos de expediente entre duas datas (0 se $to for antes de $from). */
    public function minutesBetween(CarbonInterface $from, CarbonInterface $to): int
    {
        if ($to->lte($from)) {
            return 0;
        }

        if (! $this->businessHoursOnly) {
            return (int) $from->diffInMinutes($to);
        }

        $total = 0;
        $day = Carbon::instance($from)->copy()->startOfDay();

        for ($i = 0; $i < self::MAX_DAYS && $day->lte($to); $i++, $day->addDay()) {
            if (! $this->isWorkingDay($day)) {
                continue;
            }

            [$dayStart, $dayEnd] = $this->window($day);
            $start = $from->gt($dayStart) ? Carbon::instance($from) : $dayStart;
            $end = $to->lt($dayEnd) ? Carbon::instance($to) : $dayEnd;

            if ($end->gt($start)) {
                $total += (int) $start->diffInMinutes($end);
            }
        }

        return $total;
    }

    /** @return array{0: Carbon, 1: Carbon} início e fim do expediente no dia da data informada */
    private function window(CarbonInterface $date): array
    {
        [$sh, $sm] = array_map('intval', explode(':', $this->start));
        [$eh, $em] = array_map('intval', explode(':', $this->end));

        return [
            Carbon::instance($date)->copy()->setTime($sh, $sm),
            Carbon::instance($date)->copy()->setTime($eh, $em),
        ];
    }
}
