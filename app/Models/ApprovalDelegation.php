<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** "Enquanto eu estiver fora, Fulano aprova por mim" (compras, reembolsos e solicitações do catálogo). */
#[Fillable(['user_id', 'delegate_id', 'starts_on', 'ends_on', 'note'])]
class ApprovalDelegation extends Model
{
    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function delegate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegate_id');
    }

    /** Valendo no dia (hoje, se não informado). */
    public function scopeActiveOn(Builder $query, ?Carbon $day = null): Builder
    {
        $day = ($day ?? today())->toDateString();

        return $query->whereDate('starts_on', '<=', $day)->whereDate('ends_on', '>=', $day);
    }

    public function isActive(): bool
    {
        return today()->betweenIncluded($this->starts_on, $this->ends_on);
    }
}
