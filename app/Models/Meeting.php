<?php

namespace App\Models;

use App\Enums\Permission;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Reunião (ex.: diretoria): pauta, ata, decisões e as tarefas que saíram dela. */
#[Fillable(['title', 'held_at', 'location', 'agenda', 'minutes', 'decisions', 'created_by'])]
class Meeting extends Model
{
    protected function casts(): array
    {
        return ['held_at' => 'datetime'];
    }

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->orderBy('name');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ActionItem::class)->orderByRaw("CASE WHEN status = 'pendente' THEN 0 ELSE 1 END")->orderBy('due_date')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Quem cuida das reuniões vê todas; os demais, as que participaram ou em que receberam tarefa. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasPermission(Permission::Meetings)) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q
            ->whereHas('participants', fn (Builder $p) => $p->whereKey($user->id))
            ->orWhereHas('tasks', fn (Builder $t) => $t->where('responsible_id', $user->id)));
    }

    /** @return list<string> uma decisão por linha */
    public function decisionList(): array
    {
        return array_values(array_filter(array_map(fn ($l) => trim(ltrim(trim($l), '-•*')), preg_split('/\R/', (string) $this->decisions))));
    }
}
