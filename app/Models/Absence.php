<?php

namespace App\Models;

use App\Enums\Permission;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Férias ou ausência de um funcionário. O motivo (atestado, licença...) só aparece para quem lança
 * as ausências e para a diretoria; os demais veem "Férias" ou "Ausente".
 */
#[Fillable(['employee_id', 'type', 'starts_on', 'ends_on', 'notes', 'created_by'])]
class Absence extends Model
{
    /** tipo => [rótulo, cor da barra] */
    public const TYPES = [
        'ferias' => ['Férias', 'bg-sky-500'],
        'atestado' => ['Atestado médico', 'bg-rose-500'],
        'licenca' => ['Licença (maternidade, paternidade...)', 'bg-violet-500'],
        'folga' => ['Folga / compensação', 'bg-amber-500'],
        'outro' => ['Outra ausência', 'bg-gray-500'],
    ];

    protected $attributes = ['type' => 'ferias'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Ausências que tocam o período [de, até]. */
    public function scopeBetween(Builder $query, Carbon $from, Carbon $to): Builder
    {
        return $query->whereDate('starts_on', '<=', $to->toDateString())->whereDate('ends_on', '>=', $from->toDateString());
    }

    public function covers(Carbon $day): bool
    {
        return $day->betweenIncluded($this->starts_on, $this->ends_on);
    }

    public function days(): int
    {
        return (int) $this->starts_on->diffInDays($this->ends_on) + 1;
    }

    public static function seesReason(User $user): bool
    {
        return $user->hasPermission(Permission::Absences) || $user->hasPermission(Permission::Executive);
    }

    /** O que mostrar para esta pessoa. */
    public function labelFor(User $user): string
    {
        if ($this->type === 'ferias' || self::seesReason($user)) {
            return self::TYPES[$this->type][0] ?? $this->type;
        }

        return 'Ausente';
    }

    public function colorFor(User $user): string
    {
        if ($this->type === 'ferias' || self::seesReason($user)) {
            return self::TYPES[$this->type][1] ?? 'bg-gray-500';
        }

        return 'bg-gray-500';
    }

    /** "05/01 a 19/01" */
    public function periodLabel(): string
    {
        return $this->starts_on->format('d/m').($this->ends_on->isSameDay($this->starts_on) ? '' : ' a '.$this->ends_on->format('d/m'));
    }
}
