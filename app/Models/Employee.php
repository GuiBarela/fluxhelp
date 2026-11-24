<?php

namespace App\Models;

use App\Support\Spreadsheet\SpreadsheetReader;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'sector_id', 'location', 'manager_id', 'job_title', 'email', 'phone', 'extension', 'user_id', 'active'])]
class Employee extends Model
{
    use HasFactory;

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    /**
     * Locais (unidades) da empresa, na ordem da tela.
     *
     * @return list<string>
     */
    public static function locations(): array
    {
        return array_values(config('helpdesk.locations', []));
    }

    /**
     * Local da planilha/digitação → nome oficial; null se não existir.
     * Compara só letras e números (mesma regra dos setores na importação): aceita "ribeirao das neves",
     * "CONTAGEM" e também o que o Excel cola sem a gente ver — espaço "inseparável", dois espaços,
     * caractere de largura zero (caso real: "Ribeirão das Neves" digitado na planilha era recusado).
     */
    public static function matchLocation(?string $value): ?string
    {
        $needle = SpreadsheetReader::normalize((string) $value);
        if ($needle === '') {
            return null;
        }

        foreach (self::locations() as $location) {
            if (SpreadsheetReader::normalize($location) === $needle) {
                return $location;
            }
        }

        return null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    /** Gestor imediato (organograma). */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'manager_id');
    }

    /** Quem responde diretamente a esta pessoa. */
    public function reports(): HasMany
    {
        return $this->hasMany(self::class, 'manager_id');
    }

    /**
     * Escolher $managerId como gestor criaria um ciclo (A → B → A)? Sobe a cadeia de gestores.
     */
    public function wouldCreateCycle(?int $managerId): bool
    {
        $seen = [];
        while ($managerId !== null && ! isset($seen[$managerId])) {
            if ($this->exists && $managerId === $this->id) {
                return true;
            }
            $seen[$managerId] = true;
            $managerId = self::whereKey($managerId)->value('manager_id');
        }

        return $managerId !== null; // parou num ciclo que já existia
    }

    /** Nome do setor (antes era um texto livre no cadastro). */
    protected function department(): Attribute
    {
        return Attribute::get(fn () => $this->sector?->name);
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }
}
