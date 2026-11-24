<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Vencimento da empresa (fora da TI): aluguel, seguro, alvará, AVCB, certificado digital, certidões...
 * O painel avisa o responsável e quem tem "Vencimentos da empresa" a partir de "notice_days" antes.
 */
#[Fillable([
    'name', 'kind', 'issuer', 'sector_id', 'responsible_id', 'expires_at', 'notice_days', 'renew_months',
    'cost', 'cost_period', 'document_path', 'document_name', 'notes', 'active', 'renewed_at', 'created_by',
])]
class CompanyDeadline extends Model
{
    use Auditable, HasFactory;

    public const DISK = 'local';

    public const KINDS = [
        'aluguel' => 'Aluguel / locação de imóvel',
        'seguro' => 'Seguro',
        'alvara' => 'Alvará de funcionamento',
        'avcb' => 'AVCB / vistoria dos bombeiros',
        'licenca' => 'Licença (ambiental, sanitária etc.)',
        'certificado' => 'Certificado digital (e-CNPJ, NF-e)',
        'certidao' => 'Certidão negativa',
        'contrato' => 'Contrato com fornecedor',
        'manutencao' => 'Manutenção obrigatória (extintores, elevador, dedetização)',
        'outro' => 'Outro',
    ];

    public const PERIODS = [
        'mensal' => 'por mês',
        'anual' => 'por ano',
        'unico' => 'pagamento único',
    ];

    protected $attributes = ['kind' => 'outro', 'notice_days' => 30, 'cost_period' => 'anual', 'active' => true];

    /** Os arquivos do documento mudam de nome a cada envio: não poluem a auditoria. */
    protected array $auditIgnoreFields = ['document_path'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'date',
            'renewed_at' => 'datetime',
            'notice_days' => 'integer',
            'renew_months' => 'integer',
            'cost' => 'decimal:2',
            'active' => 'boolean',
        ];
    }

    public function auditName(): string
    {
        return 'Vencimento';
    }

    public function auditLabel(): string
    {
        return (string) $this->name;
    }

    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    /** Dias até vencer (negativo = vencido). */
    public function daysLeft(): int
    {
        return (int) today()->diffInDays($this->expires_at->copy()->startOfDay(), false);
    }

    /** vencido | avisar (dentro da antecedência) | em_dia */
    public function situation(): string
    {
        $days = $this->daysLeft();

        return match (true) {
            $days < 0 => 'vencido',
            $days <= $this->notice_days => 'avisar',
            default => 'em_dia',
        };
    }

    public function situationLabel(): string
    {
        $days = $this->daysLeft();

        return match (true) {
            $days < -1 => 'Vencido há '.abs($days).' dias',
            $days === -1 => 'Venceu ontem',
            $days === 0 => 'Vence hoje',
            $days === 1 => 'Vence amanhã',
            default => "Vence em {$days} dias",
        };
    }

    public function situationClasses(): string
    {
        return match ($this->situation()) {
            'vencido' => 'bg-red-100 text-red-800',
            'avisar' => 'bg-amber-100 text-amber-800',
            default => 'bg-green-100 text-green-800',
        };
    }

    /** Próxima validade sugerida ao renovar (mesmo intervalo de antes; sem intervalo, 12 meses). */
    public function suggestedRenewal(): Carbon
    {
        $months = $this->renew_months ?: 12;
        $base = $this->expires_at->isPast() ? today() : $this->expires_at;

        return $base->copy()->addMonthsNoOverflow($months);
    }

    /** Valor convertido para o mês (pagamento único não é recorrente). */
    public function monthlyCost(): float
    {
        return match ($this->cost_period) {
            'mensal' => (float) $this->cost,
            'anual' => (float) $this->cost / 12,
            default => 0.0,
        };
    }

    public function costLabel(): ?string
    {
        return $this->cost === null ? null
            : 'R$ '.number_format((float) $this->cost, 2, ',', '.').' '.(self::PERIODS[$this->cost_period] ?? '');
    }
}
