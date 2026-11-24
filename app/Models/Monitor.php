<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Teste automático feito a cada minuto (ver monitor:verificar):
 *  - ping: o servidor responde na rede;
 *  - porta: um serviço aceita conexão (ex.: 3389, 443, 993);
 *  - site: a página responde (http/https, sem erro 5xx).
 * Depois de DOWN_AFTER falhas seguidas, abre um incidente e (se marcado) publica o aviso de status.
 */
#[Fillable([
    'name', 'type', 'target', 'port', 'it_service_id', 'server_id', 'active', 'publish_notice', 'status', 'failures',
    'latency_ms', 'last_error', 'last_checked_at', 'status_changed_at', 'ticket_id', 'status_notice_id', 'created_by',
])]
class Monitor extends Model
{
    use Auditable;

    /** Campos que o teste automático atualiza a cada minuto: não entram na auditoria. */
    protected array $auditIgnoreFields = ['status', 'failures', 'latency_ms', 'last_error', 'last_checked_at', 'status_changed_at', 'ticket_id', 'status_notice_id'];

    public function auditName(): string
    {
        return 'Monitor';
    }

    public function auditLabel(): string
    {
        return (string) ($this->name);
    }

    /** Falhas seguidas até considerar fora do ar (≈ minutos). Evita alarme por uma perda de pacote. */
    public const DOWN_AFTER = 3;

    public const TYPES = [
        'ping' => 'Ping (responde na rede)',
        'porta' => 'Porta (serviço aceita conexão)',
        'site' => 'Site / sistema web (http/https)',
    ];

    protected $attributes = ['status' => 'desconhecido', 'active' => true, 'publish_notice' => true, 'failures' => 0];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'publish_notice' => 'boolean',
            'port' => 'integer',
            'failures' => 'integer',
            'latency_ms' => 'integer',
            'last_checked_at' => 'datetime',
            'status_changed_at' => 'datetime',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(ItService::class, 'it_service_id');
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function notice(): BelongsTo
    {
        return $this->belongsTo(StatusNotice::class, 'status_notice_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    /** O nome que as pessoas reconhecem: o do serviço, se houver. */
    public function displayName(): string
    {
        return $this->service?->name ?? $this->name;
    }

    public function targetLabel(): string
    {
        return $this->type === 'porta' ? "{$this->target}:{$this->port}" : $this->target;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'no_ar' => 'No ar',
            'fora' => 'Fora do ar',
            default => 'Aguardando 1º teste',
        };
    }

    public function statusClasses(): string
    {
        return match ($this->status) {
            'no_ar' => 'bg-green-100 text-green-800',
            'fora' => 'bg-red-100 text-red-800',
            default => 'bg-gray-100 text-gray-600',
        };
    }
}
