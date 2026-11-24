<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\ContractFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Contrato com fornecedor. Com renovação automática, o que importa é o prazo
 * para cancelar (fim do contrato menos os dias de aviso prévio).
 */
#[Fillable(['name', 'supplier', 'kind', 'starts_at', 'ends_at', 'monthly_value', 'auto_renew', 'notice_days', 'contact', 'notes'])]
class Contract extends Model
{
    use Auditable;

    public function auditName(): string
    {
        return 'Contrato';
    }

    public function auditLabel(): string
    {
        return (string) ($this->name);
    }

    /** @use HasFactory<ContractFactory> */
    use HasFactory;

    public const KINDS = [
        'internet' => 'Link de internet',
        'telefonia' => 'Telefonia',
        'impressao' => 'Impressão',
        'suporte' => 'Suporte / manutenção',
        'software' => 'Software / nuvem',
        'locacao' => 'Locação de equipamentos',
        'outro' => 'Outro',
    ];

    protected $attributes = [
        'kind' => 'outro',
        'auto_renew' => false,
        'notice_days' => 30,
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'date',
            'ends_at' => 'date',
            'monthly_value' => 'decimal:2',
            'auto_renew' => 'boolean',
            'notice_days' => 'integer',
        ];
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    /** Último dia para avisar o fornecedor de que não vai renovar. */
    public function noticeDeadline(): ?Carbon
    {
        if (! $this->auto_renew || $this->ends_at === null || $this->notice_days < 1) {
            return null;
        }

        return $this->ends_at->copy()->subDays($this->notice_days);
    }

    /** A data que pede ação primeiro: o prazo de cancelamento (se houver) ou o fim do contrato. */
    public function urgency(): ?string
    {
        $deadline = $this->noticeDeadline();

        return Domain::urgency($deadline !== null && ! $deadline->isPast() ? $deadline : $this->ends_at);
    }
}
