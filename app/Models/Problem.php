<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Problema (ITSM): a causa por trás de vários chamados parecidos.
 * Ex.: dez chamados de "internet lenta" → problema "link principal com perda de pacotes".
 * Guarda a causa raiz, a solução de contorno e, ao resolver, pode resolver os chamados vinculados.
 */
#[Fillable(['title', 'description', 'status', 'root_cause', 'workaround', 'solution', 'assignee_id', 'created_by', 'resolved_at'])]
class Problem extends Model
{
    public const STATUSES = [
        'investigando' => 'Investigando',
        'causa_identificada' => 'Causa identificada',
        'resolvido' => 'Resolvido',
    ];

    public const BADGES = [
        'investigando' => 'bg-amber-100 text-amber-800',
        'causa_identificada' => 'bg-blue-100 text-blue-800',
        'resolvido' => 'bg-green-100 text-green-800',
    ];

    protected $attributes = ['status' => 'investigando'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class)->latest();
    }

    public function changes(): HasMany
    {
        return $this->hasMany(ChangeRequest::class)->latest('scheduled_start');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', '!=', 'resolvido');
    }

    public function isResolved(): bool
    {
        return $this->status === 'resolvido';
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function badgeClasses(): string
    {
        return self::BADGES[$this->status] ?? 'bg-gray-100 text-gray-700';
    }

    /** PRB-0007 */
    protected function number(): Attribute
    {
        return Attribute::get(fn () => 'PRB-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT));
    }
}
