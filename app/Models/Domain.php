<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

#[Fillable(['name', 'kind', 'registrar', 'dns_provider', 'expires_at', 'ssl_expires_at', 'notes'])]
class Domain extends Model
{
    public const KINDS = ['externo' => 'Internet (externo)', 'interno' => 'Active Directory (interno)'];

    /** Avisar com quantos dias de antecedência. */
    public const WARN_DAYS = 30;

    protected function casts(): array
    {
        return ['expires_at' => 'date', 'ssl_expires_at' => 'date'];
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    /** 'vencido' | 'proximo' | 'ok' | null — usado para colorir datas de vencimento. */
    public static function urgency(?Carbon $date): ?string
    {
        return match (true) {
            $date === null => null,
            $date->isPast() => 'vencido',
            $date->lte(now()->addDays(self::WARN_DAYS)) => 'proximo',
            default => 'ok',
        };
    }

    public function needsAttention(): bool
    {
        return in_array(self::urgency($this->expires_at), ['vencido', 'proximo'], true)
            || in_array(self::urgency($this->ssl_expires_at), ['vencido', 'proximo'], true);
    }
}
