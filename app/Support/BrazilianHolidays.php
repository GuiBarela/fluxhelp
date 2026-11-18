<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Feriados nacionais do Brasil de um ano (fixos + os que dependem da Páscoa),
 * para cadastrar com um clique. Feriados estaduais e municipais são cadastrados à mão.
 */
class BrazilianHolidays
{
    /** @return array<string, string> data Y-m-d => nome */
    public static function forYear(int $year): array
    {
        $easter = self::easter($year);

        $list = [
            "$year-01-01" => 'Confraternização Universal',
            $easter->copy()->subDays(48)->toDateString() => 'Carnaval (segunda)',
            $easter->copy()->subDays(47)->toDateString() => 'Carnaval (terça)',
            $easter->copy()->subDays(2)->toDateString() => 'Sexta-feira Santa',
            "$year-04-21" => 'Tiradentes',
            "$year-05-01" => 'Dia do Trabalho',
            $easter->copy()->addDays(60)->toDateString() => 'Corpus Christi',
            "$year-09-07" => 'Independência do Brasil',
            "$year-10-12" => 'Nossa Senhora Aparecida',
            "$year-11-02" => 'Finados',
            "$year-11-15" => 'Proclamação da República',
            "$year-11-20" => 'Dia da Consciência Negra',
            "$year-12-25" => 'Natal',
        ];

        ksort($list);

        return $list;
    }

    /** Domingo de Páscoa (algoritmo de Meeus/Jones/Butcher), sem depender da extensão "calendar". */
    public static function easter(int $year): Carbon
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return Carbon::create($year, $month, $day)->startOfDay();
    }
}
