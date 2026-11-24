<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Comunicado da diretoria, para todos ou para setores, com confirmação de leitura ("Li e estou ciente"). */
#[Fillable(['title', 'body', 'requires_ack', 'audience', 'published_at', 'created_by'])]
class Announcement extends Model
{
    protected $attributes = ['requires_ack' => true, 'audience' => 'todos'];

    protected function casts(): array
    {
        return ['requires_ack' => 'boolean', 'published_at' => 'datetime'];
    }

    public function sectors(): BelongsToMany
    {
        return $this->belongsToMany(Sector::class)->orderBy('name');
    }

    /** Quem já leu (com a data). */
    public function readers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'announcement_reads')->withPivot('read_at');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    /** Comunicados que esta pessoa deve receber. */
    public function scopeFor(Builder $query, User $user): Builder
    {
        return $query->published()->where(fn (Builder $q) => $q
            ->where('audience', 'todos')
            ->orWhereHas('sectors', fn (Builder $s) => $s->whereKey($user->sector_id ?? 0)));
    }

    /** Ainda não confirmados por esta pessoa (só os que pedem confirmação). */
    public function scopeUnreadBy(Builder $query, User $user): Builder
    {
        return $query->for($user)->where('requires_ack', true)
            ->whereDoesntHave('readers', fn (Builder $r) => $r->whereKey($user->id));
    }

    /** Público: usuários ativos de todos os setores ou dos setores escolhidos. */
    public function audienceQuery(): Builder
    {
        return User::query()->where('active', true)
            ->when($this->audience === 'setores', fn (Builder $q) => $q->whereIn('sector_id', $this->sectors()->pluck('sectors.id')));
    }

    public function isReadBy(User $user): bool
    {
        return $this->readers()->whereKey($user->id)->exists();
    }

    public function markReadBy(User $user): void
    {
        $this->readers()->syncWithoutDetaching([$user->id => ['read_at' => now()]]);
    }

    public function audienceLabel(): string
    {
        return $this->audience === 'todos' ? 'Todos' : $this->sectors->pluck('name')->join(', ', ' e ');
    }
}
