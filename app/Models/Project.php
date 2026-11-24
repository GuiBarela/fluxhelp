<?php

namespace App\Models;

use App\Enums\Permission;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Projeto/iniciativa: responsável, marcos com prazo e situação (verde, amarelo, vermelho). */
#[Fillable(['name', 'description', 'owner_id', 'sector_id', 'status', 'health', 'starts_on', 'due_on', 'budget', 'created_by'])]
class Project extends Model
{
    public const STATUSES = [
        'planejado' => ['Planejado', 'bg-gray-100 text-gray-700'],
        'em_andamento' => ['Em andamento', 'bg-blue-100 text-blue-800'],
        'pausado' => ['Pausado', 'bg-amber-100 text-amber-800'],
        'concluido' => ['Concluído', 'bg-green-100 text-green-800'],
        'cancelado' => ['Cancelado', 'bg-gray-200 text-gray-600'],
    ];

    public const HEALTH = [
        'verde' => ['No prazo', 'bg-green-500'],
        'amarelo' => ['Atenção', 'bg-amber-400'],
        'vermelho' => ['Em risco', 'bg-red-500'],
    ];

    protected $attributes = ['status' => 'em_andamento', 'health' => 'verde'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'due_on' => 'date', 'budget' => 'decimal:2'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(ProjectMilestone::class)->orderBy('position')->orderBy('due_on')->orderBy('id');
    }

    public function updates(): HasMany
    {
        return $this->hasMany(ProjectUpdate::class)->latest('created_at')->latest('id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', ['planejado', 'em_andamento', 'pausado']);
    }

    /** Quem cuida de projetos e a diretoria veem todos; os demais, os que são responsáveis (projeto ou marco). */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if (self::seesAll($user)) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->where('owner_id', $user->id)
            ->orWhereHas('milestones', fn (Builder $m) => $m->where('responsible_id', $user->id)));
    }

    public static function seesAll(User $user): bool
    {
        return $user->hasPermission(Permission::Projects) || $user->hasPermission(Permission::Executive);
    }

    public function canEdit(User $user): bool
    {
        return $user->hasPermission(Permission::Projects) || $this->owner_id === $user->id;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['planejado', 'em_andamento', 'pausado'], true);
    }

    /** Situação que aparece: a informada, mas nunca "verde" com marco atrasado ou prazo vencido. */
    public function effectiveHealth(): string
    {
        if (! $this->isOpen()) {
            return $this->health;
        }
        $late = $this->due_on?->lt(today()) || $this->milestones->contains(fn (ProjectMilestone $m) => $m->isOverdue());

        return $late && $this->health === 'verde' ? 'amarelo' : $this->health;
    }

    public function progress(): ?int
    {
        $total = $this->milestones->count();

        return $total ? (int) round($this->milestones->whereNotNull('done_at')->count() / $total * 100) : null;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status][0] ?? $this->status;
    }

    public function statusClasses(): string
    {
        return self::STATUSES[$this->status][1] ?? 'bg-gray-100 text-gray-700';
    }
}
