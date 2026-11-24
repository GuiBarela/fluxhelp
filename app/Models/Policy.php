<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Política ou documento interno (regimento, código de conduta, procedimento...).
 * Cada versão nova pede o aceite de novo; o aceite fica registrado por versão.
 */
#[Fillable(['title', 'category', 'summary', 'requires_acceptance', 'active', 'created_by'])]
class Policy extends Model
{
    public const CATEGORIES = [
        'politica' => 'Política',
        'regimento' => 'Regimento / regulamento interno',
        'conduta' => 'Código de conduta',
        'procedimento' => 'Procedimento (passo a passo)',
        'manual' => 'Manual',
        'formulario' => 'Formulário / modelo',
    ];

    public const DISK = 'local';

    protected $attributes = ['category' => 'politica', 'requires_acceptance' => true, 'active' => true];

    protected function casts(): array
    {
        return ['requires_acceptance' => 'boolean', 'active' => 'boolean'];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(PolicyVersion::class)->orderByDesc('number');
    }

    public function currentVersion(): HasOne
    {
        return $this->hasOne(PolicyVersion::class)->ofMany('number', 'max');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    /** Pedem aceite e a versão atual ainda não foi aceita por esta pessoa. */
    public function scopePendingFor(Builder $query, User $user): Builder
    {
        return $query->active()->where('requires_acceptance', true)
            ->whereHas('currentVersion', fn (Builder $v) => $v->whereDoesntHave('acceptances', fn (Builder $a) => $a->where('user_id', $user->id)));
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? $this->category;
    }
}
