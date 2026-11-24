<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Quanto o setor pode gastar em compras no ano (a diretoria define em Orçamento por setor). */
#[Fillable(['sector_id', 'year', 'amount', 'alerted_80_at', 'alerted_100_at'])]
class SectorBudget extends Model
{
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'amount' => 'decimal:2',
            'alerted_80_at' => 'datetime',
            'alerted_100_at' => 'datetime',
        ];
    }

    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }
}
