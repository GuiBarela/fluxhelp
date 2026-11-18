<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Conta de e-mail guardada no cofre.
 *
 * IMPORTANTE: "password" usa o cast "encrypted" — é criptografada com a APP_KEY
 * ao salvar e só é descriptografada quando lida. Se a APP_KEY for perdida ou
 * trocada, as senhas ficam ilegíveis. Guarde a APP_KEY em local seguro.
 */
#[Fillable(['employee_id', 'email', 'password', 'provider', 'notes', 'password_changed_at', 'updated_by'])]
#[Hidden(['password'])]
class EmailAccount extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'password' => 'encrypted',
            'password_changed_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(VaultLog::class);
    }

    /** Provedores já cadastrados, com a quantidade de contas de cada um (para o filtro). */
    public static function providers(): array
    {
        return static::query()
            ->selectRaw("COALESCE(NULLIF(provider, ''), '(sem)') as nome, count(*) as total")
            ->groupBy('nome')
            ->orderBy('nome')
            ->pluck('total', 'nome')
            ->all();
    }
}
