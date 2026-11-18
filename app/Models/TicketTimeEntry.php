<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tempo que alguém da equipe gastou num chamado. */
#[Fillable(['ticket_id', 'user_id', 'minutes', 'worked_on', 'description'])]
class TicketTimeEntry extends Model
{
    protected function casts(): array
    {
        return ['minutes' => 'integer', 'worked_on' => 'date'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** "1h30", "45 min", "2h". */
    public static function format(int $minutes): string
    {
        [$h, $m] = [intdiv($minutes, 60), $minutes % 60];

        return match (true) {
            $h === 0 => "{$m} min",
            $m === 0 => "{$h}h",
            default => sprintf('%dh%02d', $h, $m),
        };
    }

    /**
     * Converte o que a pessoa digitou em minutos: "1h30", "1h", "90", "90min", "1:30", "1,5h".
     * Devolve null se não entender.
     */
    public static function parse(string $input): ?int
    {
        $value = str_replace(' ', '', mb_strtolower(trim($input)));

        $minutes = match (true) {
            (bool) preg_match('/^(\d+):([0-5]\d)$/', $value, $m) => (int) $m[1] * 60 + (int) $m[2],
            (bool) preg_match('/^(\d+)h(?:(\d{1,2})(?:m|min)?)?$/', $value, $m) => (int) $m[1] * 60 + (int) ($m[2] ?? 0),
            (bool) preg_match('/^(\d+(?:[.,]\d+)?)h$/', $value, $m) => (int) round((float) str_replace(',', '.', $m[1]) * 60),
            (bool) preg_match('/^(\d+)(?:m|min)?$/', $value, $m) => (int) $m[1],
            default => null,
        };

        return $minutes !== null && $minutes > 0 ? $minutes : null;
    }
}
