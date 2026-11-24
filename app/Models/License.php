<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\LicenseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Licença de software. "seats" é quantas instalações/usuários ela permite;
 * cada atribuição (pessoa ou equipamento) ocupa uma.
 *
 * IMPORTANTE: "license_key" usa o cast "encrypted" (APP_KEY): sem a chave, não dá para ler.
 */
#[Fillable(['name', 'vendor', 'kind', 'seats', 'license_key', 'cost', 'billing', 'purchased_at', 'expires_at', 'notes'])]
class License extends Model
{
    use Auditable;

    public function auditName(): string
    {
        return 'Licença';
    }

    public function auditLabel(): string
    {
        return (string) ($this->name);
    }

    /** @use HasFactory<LicenseFactory> */
    use HasFactory;

    public const KINDS = ['assinatura' => 'Assinatura', 'perpetua' => 'Perpétua'];

    public const BILLING = ['mensal' => 'por mês', 'anual' => 'por ano', 'unico' => 'pagamento único'];

    protected $hidden = ['license_key'];

    protected function casts(): array
    {
        return [
            'seats' => 'integer',
            'license_key' => 'encrypted',
            'cost' => 'decimal:2',
            'purchased_at' => 'date',
            'expires_at' => 'date',
        ];
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(LicenseAssignment::class)->latest();
    }

    /** Em uso (usa o assignments_count do withCount quando houver). */
    public function seatsUsed(): int
    {
        return $this->assignments_count ?? $this->assignments()->count();
    }

    /** Vagas livres; null = ilimitada. */
    public function seatsFree(): ?int
    {
        return $this->seats === null ? null : $this->seats - $this->seatsUsed();
    }

    public function isFull(): bool
    {
        return $this->seats !== null && $this->seatsUsed() >= $this->seats;
    }

    /** Custo por ano, para somar licenças mensais e anuais na mesma base. */
    public function yearlyCost(): ?float
    {
        if ($this->cost === null) {
            return null;
        }

        return match ($this->billing) {
            'mensal' => (float) $this->cost * 12,
            'anual' => (float) $this->cost,
            default => null,
        };
    }

    public function urgency(): ?string
    {
        return Domain::urgency($this->expires_at);
    }
}
