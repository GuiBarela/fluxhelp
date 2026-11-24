<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ligação "serviço depende de X" (ver ItService::COMPONENT_TYPES). */
#[Fillable(['it_service_id', 'component_type', 'component_id'])]
class ItServiceComponent extends Model
{
    public function service(): BelongsTo
    {
        return $this->belongsTo(ItService::class, 'it_service_id');
    }
}
