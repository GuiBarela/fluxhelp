<?php

namespace App\Models;

use App\Enums\Permission;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Meta mensal de um setor (ex.: "Vendas novas", "Chamados resolvidos no prazo").
 * O responsável lança o realizado de cada mês; a meta padrão vale todo mês, salvo ajuste do mês.
 */
#[Fillable(['sector_id', 'name', 'unit', 'direction', 'target', 'responsible_id', 'active', 'created_by'])]
class Goal extends Model
{
    public const UNITS = ['numero' => 'Número', 'percentual' => 'Percentual (%)', 'reais' => 'Valor (R$)'];

    public const DIRECTIONS = ['maior' => 'Quanto maior, melhor', 'menor' => 'Quanto menor, melhor'];

    /** situação => [rótulo, classes] */
    public const SITUATIONS = [
        'atingida' => ['Atingida', 'bg-green-100 text-green-800'],
        'perto' => ['Perto (90%+)', 'bg-amber-100 text-amber-800'],
        'abaixo' => ['Abaixo', 'bg-red-100 text-red-800'],
        'sem_valor' => ['Sem lançamento', 'bg-gray-100 text-gray-600'],
        'sem_meta' => ['Sem meta', 'bg-gray-100 text-gray-600'],
    ];

    protected $attributes = ['unit' => 'numero', 'direction' => 'maior', 'active' => true];

    protected function casts(): array
    {
        return ['target' => 'decimal:2', 'active' => 'boolean'];
    }

    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_id');
    }

    public function values(): HasMany
    {
        return $this->hasMany(GoalValue::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    /** A diretoria vê todas; os demais, as metas pelas quais respondem. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->hasPermission(Permission::Executive) ? $query : $query->where('responsible_id', $user->id);
    }

    public function canRecord(User $user): bool
    {
        return $this->responsible_id === $user->id || $user->hasPermission(Permission::Executive);
    }

    public function valueFor(Carbon $month): ?GoalValue
    {
        $key = $month->copy()->startOfMonth()->toDateString();

        return $this->relationLoaded('values')
            ? $this->values->first(fn (GoalValue $v) => $v->month->toDateString() === $key)
            : $this->values()->whereDate('month', $key)->first();
    }

    public function targetFor(Carbon $month): ?float
    {
        $value = $this->valueFor($month);

        return $value?->target !== null ? (float) $value->target : ($this->target !== null ? (float) $this->target : null);
    }

    /** % da meta (já considerando "quanto menor, melhor"). */
    public function achievement(?float $actual, ?float $target): ?float
    {
        if ($actual === null || $target === null || $target == 0.0) {
            return null;
        }
        if ($this->direction === 'menor') {
            return $actual == 0.0 ? 100.0 : round($target / $actual * 100, 1);
        }

        return round($actual / $target * 100, 1);
    }

    public function situation(?float $actual, ?float $target): string
    {
        if ($target === null) {
            return 'sem_meta';
        }
        if ($actual === null) {
            return 'sem_valor';
        }
        $hit = $this->direction === 'menor' ? $actual <= $target : $actual >= $target;
        if ($hit) {
            return 'atingida';
        }

        return ($this->achievement($actual, $target) ?? 0) >= 90 ? 'perto' : 'abaixo';
    }

    public function situationFor(Carbon $month): string
    {
        $value = $this->valueFor($month);

        return $this->situation($value?->actual !== null ? (float) $value->actual : null, $this->targetFor($month));
    }

    public function format(?float $value): string
    {
        if ($value === null) {
            return '—';
        }

        return match ($this->unit) {
            'reais' => 'R$ '.number_format($value, 2, ',', '.'),
            'percentual' => number_format($value, 1, ',', '.').'%',
            default => rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ','),
        };
    }
}
