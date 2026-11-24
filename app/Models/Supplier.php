<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Fornecedor: contatos, compras feitas com ele e a nota média das entregas. */
#[Fillable(['name', 'document', 'category', 'contact_name', 'email', 'phone', 'website', 'notes', 'active'])]
class Supplier extends Model
{
    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function ratings(): HasMany
    {
        return $this->hasMany(SupplierRating::class)->latest('created_at');
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(PurchaseRequest::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    /** Média geral (prazo + qualidade) de 1 a 5, ou null sem avaliações. Use withAvg para listas. */
    public function score(): ?float
    {
        $d = $this->ratings_avg_delivery ?? $this->ratings()->avg('delivery');
        $q = $this->ratings_avg_quality ?? $this->ratings()->avg('quality');

        return $d === null ? null : round(((float) $d + (float) $q) / 2, 1);
    }

    /** "★ 4,3" */
    public function scoreLabel(): string
    {
        $s = $this->score();

        return $s === null ? 'sem avaliação' : '★ '.number_format($s, 1, ',', '.');
    }
}
