<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Celular da empresa: aparelho, linha, IMEI, conta configurada e com quem está.
 * Senhas não são guardadas aqui (o sistema não tem cofre de senhas).
 */
#[Fillable(['brand', 'model', 'phone_number', 'color', 'imei', 'imei2', 'email', 'recovery_email', 'employee_id', 'notes', 'updated_by'])]
class Phone extends Model
{
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** "Samsung Galaxy A54 · (19) 99999-0000" */
    public function label(): string
    {
        return trim("{$this->brand} {$this->model}").($this->phone_number ? " · {$this->phone_number}" : '');
    }
}
