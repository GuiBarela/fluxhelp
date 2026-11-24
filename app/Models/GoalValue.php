<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Realizado (e, se for o caso, meta ajustada) de uma meta num mês. */
#[Fillable(['goal_id', 'month', 'target', 'actual', 'note', 'updated_by'])]
class GoalValue extends Model
{
    protected function casts(): array
    {
        return ['month' => 'date', 'target' => 'decimal:2', 'actual' => 'decimal:2'];
    }

    public function goal(): BelongsTo
    {
        return $this->belongsTo(Goal::class);
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
