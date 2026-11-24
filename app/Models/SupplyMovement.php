<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Entrada, saída ou ajuste (contagem) do estoque de um setor. */
#[Fillable(['user_id', 'type', 'quantity', 'balance', 'reason', 'created_at'])]
class SupplyMovement extends Model
{
    public const UPDATED_AT = null;

    public const TYPES = ['entrada' => 'Entrada', 'saida' => 'Saída', 'ajuste' => 'Contagem (ajuste)'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'balance' => 'decimal:2', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(SupplyItem::class, 'supply_item_id');
    }
}
