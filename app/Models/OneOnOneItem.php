<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Combinado de uma conversa individual: quem faz (gestor ou colaborador) e até quando. */
#[Fillable(['title', 'owner', 'due_date', 'done_at'])]
class OneOnOneItem extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['due_date' => 'date', 'done_at' => 'datetime'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(OneOnOne::class, 'one_on_one_id');
    }

    public function isOverdue(): bool
    {
        return ! $this->done_at && $this->due_date?->lt(today());
    }
}
