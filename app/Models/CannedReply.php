<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Resposta pronta para os técnicos. O texto aceita {nome} (primeiro nome do solicitante)
 * e {chamado} (número do chamado), trocados na hora de inserir na resposta.
 */
#[Fillable(['title', 'body', 'updated_by'])]
class CannedReply extends Model
{
    use HasFactory;

    public const PLACEHOLDERS = ['{nome}' => 'primeiro nome do solicitante', '{chamado}' => 'número do chamado'];

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
