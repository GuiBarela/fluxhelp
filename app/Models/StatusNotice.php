<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aviso de status no topo do painel (ex.: "E-mail fora do ar, já estamos resolvendo").
 * Evita dezenas de chamados repetidos sobre a mesma falha.
 * Fica visível de starts_at (ou já) até ends_at (ou até alguém encerrar).
 */
#[Fillable(['title', 'message', 'level', 'starts_at', 'ends_at', 'resolved_at', 'created_by', 'change_request_id'])]
class StatusNotice extends Model
{
    public const LEVELS = [
        'incidente' => 'Incidente (algo fora do ar)',
        'manutencao' => 'Manutenção programada',
        'informativo' => 'Informativo',
    ];

    protected $attributes = ['level' => 'incidente'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function changeRequest(): BelongsTo
    {
        return $this->belongsTo(ChangeRequest::class);
    }

    /** Aparecendo agora para todo mundo. */
    public function scopeCurrent(Builder $query): Builder
    {
        return $query->whereNull('resolved_at')
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    /** Programado para aparecer mais tarde. */
    public function scopeScheduled(Builder $query): Builder
    {
        return $query->whereNull('resolved_at')->where('starts_at', '>', now());
    }

    public function isCurrent(): bool
    {
        return $this->resolved_at === null
            && ($this->starts_at === null || $this->starts_at->lte(now()))
            && ($this->ends_at === null || $this->ends_at->gt(now()));
    }

    public function levelLabel(): string
    {
        return self::LEVELS[$this->level] ?? $this->level;
    }

    /** Cores da faixa no topo do painel. */
    public function bannerClasses(): string
    {
        return match ($this->level) {
            'incidente' => 'border-red-200 bg-red-50 text-red-900',
            'manutencao' => 'border-amber-200 bg-amber-50 text-amber-900',
            default => 'border-sky-200 bg-sky-50 text-sky-900',
        };
    }

    public function icon(): string
    {
        return match ($this->level) {
            'incidente' => '🔴',
            'manutencao' => '🛠',
            default => 'ℹ️',
        };
    }
}
