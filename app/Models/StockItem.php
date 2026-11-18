<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'category', 'unit', 'min_quantity', 'location', 'notes'])]
class StockItem extends Model
{
    use HasFactory;

    // "quantity" NÃO é fillable de propósito: só muda via movimentação (entrada/saída).
    protected $attributes = ['quantity' => 0, 'min_quantity' => 0, 'unit' => 'un'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'min_quantity' => 'integer'];
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class)->latest();
    }

    public function isLow(): bool
    {
        return $this->quantity <= $this->min_quantity;
    }

    public function scopeLow(Builder $query): Builder
    {
        return $query->whereColumn('quantity', '<=', 'min_quantity');
    }
}
