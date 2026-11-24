<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Gasto de um pedido de reembolso. */
#[Fillable(['spent_on', 'category', 'description', 'amount'])]
class ExpenseItem extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['spent_on' => 'date', 'amount' => 'decimal:2'];
    }

    public function categoryLabel(): string
    {
        return ExpenseClaim::CATEGORIES[$this->category] ?? $this->category;
    }
}
