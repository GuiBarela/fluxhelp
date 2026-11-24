<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Tipo de pedido que um setor atende (ex.: RH → "Declaração de vínculo", prazo 48 h). */
#[Fillable(['sector_id', 'name', 'description', 'sla_hours', 'active'])]
class RequestType extends Model
{
    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'sla_hours' => 'integer'];
    }

    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    public function requests(): HasMany
    {
        return $this->hasMany(SectorRequest::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    public function slaLabel(): ?string
    {
        if (! $this->sla_hours) {
            return null;
        }

        return $this->sla_hours % 24 === 0 ? ($this->sla_hours / 24).' dia(s)' : $this->sla_hours.' h';
    }
}
