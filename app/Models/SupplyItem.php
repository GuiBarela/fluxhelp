<?php

namespace App\Models;

use App\Enums\Permission;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Item do estoque de um setor (ex.: Limpeza → "Detergente", Cozinha → "Café 500 g").
 * Quando o saldo chega no mínimo, o setor escolhido em "avisar" recebe um e-mail.
 */
#[Fillable(['sector_id', 'alert_sector_id', 'name', 'category', 'unit', 'min_quantity', 'location', 'notes', 'active'])]
class SupplyItem extends Model
{
    /** Unidades da lista: [rótulo, aceita fração?]. Contadas (un, cx...) só aceitam número inteiro. */
    public const UNITS = [
        'un' => ['Unidade (un)', false],
        'cx' => ['Caixa (cx)', false],
        'pct' => ['Pacote (pct)', false],
        'fardo' => ['Fardo', false],
        'rolo' => ['Rolo', false],
        'frasco' => ['Frasco', false],
        'galão' => ['Galão', false],
        'par' => ['Par', false],
        'L' => ['Litro (L)', true],
        'ml' => ['Mililitro (ml)', true],
        'kg' => ['Quilo (kg)', true],
        'g' => ['Grama (g)', true],
        'm' => ['Metro (m)', true],
    ];

    // "quantity" NÃO é fillable: só muda pelas movimentações.
    protected $attributes = ['quantity' => 0, 'min_quantity' => 0, 'unit' => 'un', 'active' => true];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'min_quantity' => 'decimal:2', 'active' => 'boolean', 'low_alerted_at' => 'datetime'];
    }

    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    public function alertSector(): BelongsTo
    {
        return $this->belongsTo(Sector::class, 'alert_sector_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(SupplyMovement::class)->latest('created_at')->latest('id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    public function scopeLow(Builder $query): Builder
    {
        return $query->whereColumn('quantity', '<=', 'min_quantity')->where('min_quantity', '>', 0);
    }

    /** Quem cuida de todos os estoques vê tudo; os demais, o do próprio setor. */
    public function scopeManageableBy(Builder $query, User $user): Builder
    {
        return self::managesAll($user) ? $query : $query->where('sector_id', $user->sector_id ?? 0);
    }

    public static function managesAll(User $user): bool
    {
        return $user->hasPermission(Permission::Supplies);
    }

    public function canBeManagedBy(User $user): bool
    {
        return self::managesAll($user) || ($user->sector_id !== null && $user->sector_id === $this->sector_id);
    }

    public function isLow(): bool
    {
        return (float) $this->min_quantity > 0 && (float) $this->quantity <= (float) $this->min_quantity;
    }

    /** Quanto pedir para voltar a ter o dobro do mínimo. */
    public function suggestedRestock(): float
    {
        return max(1, ceil((float) $this->min_quantity * 2 - (float) $this->quantity));
    }

    /** Litro, quilo... aceitam fração; unidade, caixa, pacote... só inteiro. */
    public static function unitAllowsFraction(?string $unit): bool
    {
        return self::UNITS[$unit][1] ?? true; // unidade antiga fora da lista: não bloqueia
    }

    public function allowsFraction(): bool
    {
        return self::unitAllowsFraction($this->unit);
    }

    /** Valor para campo de formulário: "5" em vez de "5.00"; "1.5" quando tem fração. */
    public static function plain(float|string|null $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }

    public static function fmt(float|string|null $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ',');
    }
}
