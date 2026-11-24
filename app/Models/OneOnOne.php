<?php

namespace App\Models;

use App\Enums\Permission;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Conversa individual do gestor com alguém da equipe (feedback, desenvolvimento, combinados).
 * Só quem registrou e a diretoria veem.
 */
#[Fillable(['manager_id', 'employee_id', 'held_on', 'notes', 'next_on'])]
class OneOnOne extends Model
{
    protected function casts(): array
    {
        return ['held_on' => 'date', 'next_on' => 'date'];
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OneOnOneItem::class)->orderByRaw('CASE WHEN done_at IS NULL THEN 0 ELSE 1 END')->orderBy('due_date')->orderBy('id');
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->hasPermission(Permission::Executive) ? $query : $query->where('manager_id', $user->id);
    }

    /**
     * Equipe do gestor: pessoas dos setores que ele gerencia + quem responde a ele no organograma.
     *
     * @return Collection<int, Employee>
     */
    public static function teamOf(User $manager): Collection
    {
        $sectorIds = Sector::where('manager_id', $manager->id)->pluck('id');
        $myEmployeeId = Employee::where('user_id', $manager->id)->value('id');

        return Employee::active()->with('sector:id,name')
            ->where(fn (Builder $q) => $q->whereIn('sector_id', $sectorIds)
                ->when($myEmployeeId, fn ($q) => $q->orWhere('manager_id', $myEmployeeId)))
            ->where(fn (Builder $q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $manager->id))
            ->orderBy('name')->get();
    }

    public static function hasTeam(User $user): bool
    {
        return Sector::where('manager_id', $user->id)->exists()
            || Employee::where('manager_id', Employee::where('user_id', $user->id)->value('id') ?? 0)->exists();
    }
}
