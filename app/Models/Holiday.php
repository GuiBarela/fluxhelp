<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Feriado: o prazo (SLA) dos chamados não corre neste dia. */
#[Fillable(['date', 'name'])]
class Holiday extends Model
{
    protected function casts(): array
    {
        return ['date' => 'date'];
    }
}
