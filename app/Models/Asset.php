<?php

namespace App\Models;

use App\Enums\AssetStatus;
use App\Enums\AssetType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'tag', 'name', 'type', 'status', 'brand', 'model', 'serial_number', 'employee_id',
    'location', 'purchase_date', 'purchase_value', 'warranty_until', 'specs', 'notes',
])]
class Asset extends Model
{
    use HasFactory;

    protected $attributes = ['status' => 'estoque'];

    protected function casts(): array
    {
        return [
            'type' => AssetType::class,
            'status' => AssetStatus::class,
            'purchase_date' => 'date',
            'warranty_until' => 'date',
            'purchase_value' => 'decimal:2',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(AssetEvent::class)->latest();
    }

    /** Chamados abertos sobre este equipamento. */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class)->latest();
    }

    /** "NB-0012 Notebook Dell" — usado nas listas de seleção e no histórico. */
    public function label(): string
    {
        return "{$this->tag} {$this->name}";
    }

    public function logEvent(?User $user, string $description): AssetEvent
    {
        return $this->events()->create(['user_id' => $user?->id, 'description' => $description]);
    }

    public function warrantyExpired(): bool
    {
        return $this->warranty_until?->isPast() ?? false;
    }
}
