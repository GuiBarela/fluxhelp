<?php

namespace App\Models;

use App\Enums\Permission;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tarefa que saiu de uma reunião: o quê, quem faz e até quando. */
#[Fillable(['meeting_id', 'title', 'details', 'responsible_id', 'due_date', 'status', 'done_at', 'done_note', 'created_by'])]
class ActionItem extends Model
{
    public const STATUSES = [
        'pendente' => ['Pendente', 'bg-yellow-100 text-yellow-800'],
        'concluida' => ['Concluída', 'bg-green-100 text-green-800'],
        'cancelada' => ['Cancelada', 'bg-gray-200 text-gray-700'],
    ];

    protected $attributes = ['status' => 'pendente'];

    protected function casts(): array
    {
        return ['due_date' => 'date', 'done_at' => 'datetime'];
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pendente');
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->pending()->whereNotNull('due_date')->where('due_date', '<', today());
    }

    public function isPending(): bool
    {
        return $this->status === 'pendente';
    }

    public function isOverdue(): bool
    {
        return $this->isPending() && $this->due_date?->lt(today());
    }

    /** Conclui/reabre: o responsável ou quem cuida das reuniões. */
    public function canBeUpdatedBy(User $user): bool
    {
        return $this->responsible_id === $user->id || $user->hasPermission(Permission::Meetings);
    }

    public function statusLabel(): string
    {
        if ($this->isOverdue()) {
            return 'Atrasada';
        }

        return self::STATUSES[$this->status][0] ?? $this->status;
    }

    public function badgeClasses(): string
    {
        return $this->isOverdue() ? 'bg-red-100 text-red-800' : (self::STATUSES[$this->status][1] ?? 'bg-gray-100 text-gray-700');
    }

    /** "vence hoje", "vence em 3 dias", "atrasada há 2 dias" */
    public function dueLabel(): ?string
    {
        if (! $this->due_date || ! $this->isPending()) {
            return $this->due_date?->format('d/m/Y');
        }
        $days = (int) today()->diffInDays($this->due_date, false);

        return match (true) {
            $days < 0 => 'atrasada há '.abs($days).' dia(s)',
            $days === 0 => 'vence hoje',
            $days === 1 => 'vence amanhã',
            default => 'até '.$this->due_date->format('d/m/Y'),
        };
    }
}
