<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** Veículo da empresa: motorista, km, revisões, seguro, licenciamento e multas. */
#[Fillable([
    'plate', 'model', 'brand', 'year', 'color', 'status', 'sector_id', 'driver_id', 'km',
    'insurance_until', 'licensing_due', 'next_service_on', 'next_service_km', 'notes',
])]
class Vehicle extends Model
{
    public const STATUSES = [
        'disponivel' => ['Disponível', 'bg-green-100 text-green-800'],
        'em_uso' => ['Em uso', 'bg-blue-100 text-blue-800'],
        'manutencao' => ['Em manutenção', 'bg-amber-100 text-amber-800'],
        'inativo' => ['Inativo / vendido', 'bg-gray-200 text-gray-600'],
    ];

    protected $attributes = ['status' => 'disponivel', 'km' => 0];

    protected function casts(): array
    {
        return [
            'year' => 'integer', 'km' => 'integer', 'next_service_km' => 'integer',
            'insurance_until' => 'date', 'licensing_due' => 'date', 'next_service_on' => 'date',
        ];
    }

    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'driver_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(VehicleEvent::class)->latest('happened_on')->latest('id');
    }

    public function label(): string
    {
        return "{$this->plate} · {$this->model}";
    }

    /**
     * O que vence (ou venceu): seguro, licenciamento, revisão por data ou por km.
     *
     * @return list<array{what: string, date: ?Carbon, days: ?int, overdue: bool}>
     */
    public function dueItems(int $withinDays = 30): array
    {
        $items = [];
        foreach (['insurance_until' => 'Seguro', 'licensing_due' => 'Licenciamento / IPVA', 'next_service_on' => 'Revisão'] as $field => $what) {
            $date = $this->{$field};
            if ($date && $date->lte(today()->addDays($withinDays))) {
                $days = (int) today()->diffInDays($date, false);
                $items[] = ['what' => $what, 'date' => $date, 'days' => $days, 'overdue' => $days < 0];
            }
        }
        if ($this->next_service_km && $this->km >= $this->next_service_km - 500) {
            $items[] = ['what' => 'Revisão por km ('.number_format($this->next_service_km, 0, ',', '.').' km)', 'date' => null, 'days' => null, 'overdue' => $this->km >= $this->next_service_km];
        }

        return $items;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status][0] ?? $this->status;
    }

    public function statusClasses(): string
    {
        return self::STATUSES[$this->status][1] ?? 'bg-gray-100 text-gray-700';
    }
}
