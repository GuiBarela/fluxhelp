<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Feriado: o prazo (SLA) dos chamados não corre neste dia. */
#[Fillable(['date', 'name'])]
class Holiday extends Model
{
    use Auditable;

    public function auditName(): string
    {
        return 'Feriado';
    }

    public function auditLabel(): string
    {
        return (string) ($this->name.' ('.$this->date?->format('d/m/Y').')');
    }

    protected function casts(): array
    {
        return ['date' => 'date'];
    }
}
