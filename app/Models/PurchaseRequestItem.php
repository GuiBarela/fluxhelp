<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Item de uma solicitação de compra (o valor é a estimativa de quem pediu). */
#[Fillable(['description', 'quantity', 'unit', 'unit_price', 'link', 'position'])]
class PurchaseRequestItem extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'unit_price' => 'decimal:2', 'position' => 'integer'];
    }

    public function purchaseRequest(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequest::class);
    }

    public function total(): ?float
    {
        return $this->unit_price === null ? null : round((float) $this->quantity * (float) $this->unit_price, 2);
    }

    /** "2" em vez de "2,00"; "1,5" quando tem fração. */
    public function quantityLabel(): string
    {
        $q = (float) $this->quantity;

        return rtrim(rtrim(number_format($q, 2, ',', '.'), '0'), ',').' '.$this->unit;
    }
}
