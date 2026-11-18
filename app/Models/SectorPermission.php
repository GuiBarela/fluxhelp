<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma rotina liberada para um setor (a chave vem do enum App\Enums\Permission).
 */
#[Fillable(['sector_id', 'permission'])]
class SectorPermission extends Model
{
    public $timestamps = false;

    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }
}
