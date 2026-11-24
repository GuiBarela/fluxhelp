<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Registro da frota: km, revisão, manutenção, abastecimento, multa, sinistro, troca de motorista. */
#[Fillable(['user_id', 'type', 'happened_on', 'km', 'cost', 'employee_id', 'description', 'due_on', 'created_at'])]
class VehicleEvent extends Model
{
    public const UPDATED_AT = null;

    public const TYPES = [
        'km' => 'Atualização de km',
        'abastecimento' => 'Abastecimento',
        'revisao' => 'Revisão',
        'manutencao' => 'Manutenção / conserto',
        'multa' => 'Multa',
        'sinistro' => 'Sinistro / batida',
        'motorista' => 'Troca de motorista',
    ];

    protected function casts(): array
    {
        return ['happened_on' => 'date', 'due_on' => 'date', 'km' => 'integer', 'cost' => 'decimal:2', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
