<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'kind', 'capacity', 'location', 'resources', 'active'])]
class Room extends Model
{
    use HasFactory;

    public const KINDS = ['reuniao' => 'Sala de reunião', 'treinamento' => 'Sala de treinamento'];

    protected $attributes = ['active' => true, 'kind' => 'reuniao'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'capacity' => 'integer'];
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }
}
