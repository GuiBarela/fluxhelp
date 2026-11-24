<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Linha telefônica da empresa. O número fica guardado só com dígitos e é exibido formatado. */
#[Fillable(['number', 'carrier', 'type', 'plan', 'monthly_cost', 'iccid', 'employee_id', 'sector_id', 'phone_id', 'status', 'notes', 'updated_by'])]
class PhoneLine extends Model
{
    use Auditable;

    public const TYPES = ['pos' => 'Pós-pago', 'pre' => 'Pré-pago', 'dados' => 'Só dados (chip de internet)'];

    /** status => [rótulo, classes] */
    public const STATUSES = [
        'ativa' => ['Ativa', 'bg-green-100 text-green-800'],
        'suspensa' => ['Suspensa', 'bg-amber-100 text-amber-800'],
        'cancelada' => ['Cancelada', 'bg-gray-200 text-gray-600'],
    ];

    public const CARRIERS = ['Vivo', 'Claro', 'TIM', 'Oi', 'Algar', 'Nextel'];

    protected $attributes = ['type' => 'pos', 'status' => 'ativa'];

    protected function casts(): array
    {
        return ['monthly_cost' => 'decimal:2'];
    }

    public function auditName(): string
    {
        return 'Linha telefônica';
    }

    public function auditLabel(): string
    {
        return $this->formattedNumber();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    public function phone(): BelongsTo
    {
        return $this->belongsTo(Phone::class);
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', '!=', 'cancelada');
    }

    /** "(19) 99999-0000" / "(19) 3333-0000"; outros formatos ficam como vieram. */
    public static function format(?string $digits): string
    {
        $d = preg_replace('/\D/', '', (string) $digits);

        return match (strlen($d)) {
            11 => sprintf('(%s) %s-%s', substr($d, 0, 2), substr($d, 2, 5), substr($d, 7)),
            10 => sprintf('(%s) %s-%s', substr($d, 0, 2), substr($d, 2, 4), substr($d, 6)),
            default => (string) $digits,
        };
    }

    public function formattedNumber(): string
    {
        return self::format($this->number);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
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
