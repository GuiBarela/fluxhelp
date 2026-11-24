<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Bem da empresa fora da TI: móveis, eletrodomésticos, ar-condicionado, ferramentas... */
#[Fillable([
    'tag', 'name', 'category', 'status', 'sector_id', 'employee_id', 'location', 'brand', 'model',
    'serial_number', 'purchase_date', 'purchase_value', 'warranty_until', 'notes',
])]
class CompanyAsset extends Model
{
    public const CATEGORIES = [
        'movel' => 'Móvel (mesa, cadeira, armário)',
        'eletrodomestico' => 'Eletrodoméstico (geladeira, micro-ondas, cafeteira)',
        'climatizacao' => 'Ar-condicionado / ventilação',
        'eletronico' => 'Eletrônico (TV, som, projetor)',
        'ferramenta' => 'Ferramenta / equipamento',
        'veiculo' => 'Veículo',
        'decoracao' => 'Decoração / sinalização',
        'outro' => 'Outro',
    ];

    /** status => [rótulo, classes] */
    public const STATUSES = [
        'em_uso' => ['Em uso', 'bg-green-100 text-green-800'],
        'guardado' => ['Guardado', 'bg-gray-100 text-gray-700'],
        'manutencao' => ['Em manutenção', 'bg-amber-100 text-amber-800'],
        'emprestado' => ['Emprestado', 'bg-sky-100 text-sky-800'],
        'baixado' => ['Baixado (descartado/vendido)', 'bg-gray-200 text-gray-600'],
    ];

    protected $attributes = ['category' => 'movel', 'status' => 'em_uso'];

    protected function casts(): array
    {
        return ['purchase_date' => 'date', 'warranty_until' => 'date', 'purchase_value' => 'decimal:2'];
    }

    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(CompanyAssetEvent::class)->latest('created_at')->latest('id');
    }

    public function logEvent(?User $user, string $description): void
    {
        $this->events()->create(['user_id' => $user?->id, 'description' => $description, 'created_at' => now()]);
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? $this->category;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status][0] ?? $this->status;
    }

    public function badgeClasses(): string
    {
        return self::STATUSES[$this->status][1] ?? 'bg-gray-100 text-gray-700';
    }

    /** Próxima etiqueta livre: PAT-0001, PAT-0002... */
    public static function nextTag(): string
    {
        $last = self::where('tag', 'like', 'PAT-%')->orderByDesc('id')->value('tag');
        $n = $last ? ((int) substr($last, 4)) + 1 : 1;
        do {
            $tag = 'PAT-'.str_pad((string) $n++, 4, '0', STR_PAD_LEFT);
        } while (self::where('tag', $tag)->exists());

        return $tag;
    }
}
