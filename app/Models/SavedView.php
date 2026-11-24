<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Fila salva da lista de chamados: um nome para um conjunto de filtros (ex.: "Impressoras sem responsável"). */
#[Fillable(['user_id', 'name', 'filters', 'sort'])]
class SavedView extends Model
{
    protected function casts(): array
    {
        return ['filters' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
