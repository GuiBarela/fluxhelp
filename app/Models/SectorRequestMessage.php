<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Mensagem, nota interna ou evento de um pedido ao setor. */
#[Fillable(['user_id', 'body', 'internal', 'event', 'created_at'])]
class SectorRequestMessage extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['internal' => 'boolean', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
