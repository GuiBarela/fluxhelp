<?php

namespace App\Models;

use App\Enums\Permission;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma rotina liberada para um setor (a chave vem do enum App\Enums\Permission).
 */
#[Fillable(['sector_id', 'permission'])]
class SectorPermission extends Model
{
    use Auditable;

    public function auditName(): string
    {
        return 'Permissão de setor';
    }

    public function auditLabel(): string
    {
        return (string) (($this->sector?->name ?? 'setor').': '.(Permission::tryFrom($this->permission)?->label() ?? $this->permission));
    }

    public $timestamps = false;

    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }
}
