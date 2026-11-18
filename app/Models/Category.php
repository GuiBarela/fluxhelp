<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'active', 'assignment_mode', 'default_assignee_id'])]
class Category extends Model
{
    use HasFactory;

    /** Regras de atribuição automática (ver App\Services\TicketAutoAssigner). */
    public const ASSIGNMENT_MODES = [
        'manual' => 'Manual (alguém da TI assume)',
        'fixo' => 'Sempre para o técnico escolhido',
        'equilibrado' => 'Para quem tiver menos chamados em aberto',
    ];

    protected $attributes = [
        'active' => true,
        'assignment_mode' => 'manual',
    ];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function defaultAssignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'default_assignee_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }
}
