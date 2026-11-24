<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Revisão de acessos de um setor num trimestre: o gestor confirma, pessoa por pessoa,
 * quem ainda deve ter os acessos do setor. Fica registrada como evidência (LGPD / auditoria).
 * sector_id null = revisão dos administradores (feita por um administrador).
 */
#[Fillable(['period', 'sector_id', 'reviewer_id', 'due_at', 'completed_at', 'completed_by', 'notes', 'ticket_id'])]
class AccessReview extends Model
{
    protected function casts(): array
    {
        return ['due_at' => 'date', 'completed_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(AccessReviewItem::class);
    }

    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->whereNull('completed_at');
    }

    /** Revisões que esta pessoa deve fazer: as atribuídas a ela e, para administradores, as sem revisor. */
    public function scopeAssignedTo(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('reviewer_id', $user->id)
            ->when($user->isAdmin(), fn ($q) => $q->orWhereNull('reviewer_id')));
    }

    public function canBeDoneBy(User $user): bool
    {
        return $this->reviewer_id === $user->id || ($this->reviewer_id === null && $user->isAdmin());
    }

    public function groupName(): string
    {
        return $this->sector?->name ?? 'Administradores do painel';
    }

    public function isOverdue(): bool
    {
        return $this->completed_at === null && $this->due_at->isPast() && ! $this->due_at->isToday();
    }
}
