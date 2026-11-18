<?php

namespace App\Models;

use App\Enums\TicketPriority;
use App\Support\BusinessCalendar;
use Database\Factories\RecurringTicketFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Modelo de chamado que se repete (diário, semanal ou mensal).
 * O comando chamados:recorrentes abre um chamado sempre que next_run_at chega.
 */
#[Fillable([
    'title', 'description', 'category_id', 'priority', 'requester_id', 'assignee_id',
    'frequency', 'weekday', 'day_of_month', 'time', 'business_days_only', 'active', 'created_by',
])]
class RecurringTicket extends Model
{
    /** @use HasFactory<RecurringTicketFactory> */
    use HasFactory;

    public const FREQUENCIES = [
        'diaria' => 'Todo dia',
        'semanal' => 'Toda semana',
        'mensal' => 'Todo mês',
    ];

    public const WEEKDAYS = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado'];

    protected $attributes = [
        'priority' => 'media',
        'time' => '08:00',
        'business_days_only' => true,
        'active' => true,
    ];

    protected function casts(): array
    {
        return [
            'priority' => TicketPriority::class,
            'weekday' => 'integer',
            'day_of_month' => 'integer',
            'business_days_only' => 'boolean',
            'active' => 'boolean',
            'next_run_at' => 'datetime',
            'last_run_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Mudou a regra (ou foi reativado)? Recalcula a próxima execução a partir de agora.
        static::saving(function (RecurringTicket $recurring) {
            $ruleChanged = $recurring->isDirty(['frequency', 'weekday', 'day_of_month', 'time', 'business_days_only', 'active']);
            if ($recurring->active && ($ruleChanged || $recurring->next_run_at === null)) {
                $recurring->next_run_at = $recurring->nextRunAfter(now());
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    /** Próxima data/hora estritamente depois de $after, seguindo a regra. */
    public function nextRunAfter(Carbon $after): Carbon
    {
        [$hour, $minute] = array_map('intval', explode(':', $this->time ?: '08:00'));
        $calendar = $this->business_days_only ? BusinessCalendar::current() : null;

        // Anda dia a dia a partir de $after até achar a próxima ocorrência válida.
        $day = $after->copy()->startOfDay();
        for ($i = 0; $i < 400; $i++, $day->addDay()) {
            if (! $this->matchesDay($day)) {
                continue;
            }

            $candidate = $day->copy()->setTime($hour, $minute);

            if ($calendar) {
                // Diário: só abre em dia útil. Semanal/mensal em feriado ou fim de semana: próximo dia útil.
                if ($this->frequency === 'diaria' && ! $calendar->isWorkingDay($candidate)) {
                    continue;
                }
                while (! $calendar->isWorkingDay($candidate)) {
                    $candidate->addDay();
                }
            }

            if ($candidate->greaterThan($after)) {
                return $candidate;
            }
        }

        return $after->copy()->addDay()->setTime($hour, $minute);
    }

    private function matchesDay(Carbon $day): bool
    {
        return match ($this->frequency) {
            'semanal' => $day->dayOfWeek === (int) $this->weekday,
            // Dia 31 em mês de 30 dias = último dia do mês.
            'mensal' => $day->day === min((int) $this->day_of_month, $day->daysInMonth),
            default => true,
        };
    }

    /** Ex.: "Toda segunda às 08:00 (só dias úteis)". */
    public function describeRule(): string
    {
        $base = match ($this->frequency) {
            'semanal' => 'Toda '.mb_strtolower(self::WEEKDAYS[$this->weekday] ?? '?'),
            'mensal' => "Todo dia {$this->day_of_month}",
            default => 'Todo dia',
        };

        return "{$base} às {$this->time}".($this->business_days_only ? ' (só dias úteis)' : '');
    }
}
