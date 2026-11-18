<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma vaga da licença em uso: por uma pessoa (ex.: Office 365) ou por um equipamento (ex.: Windows).
 */
#[Fillable(['license_id', 'employee_id', 'asset_id', 'notes'])]
class LicenseAssignment extends Model
{
    public function license(): BelongsTo
    {
        return $this->belongsTo(License::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function holderName(): string
    {
        return $this->employee?->name
            ?? ($this->asset ? "{$this->asset->tag} — {$this->asset->name}" : '—');
    }
}
