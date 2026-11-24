<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Mudança planejada (ITSM): algo que a TI vai alterar e que pode afetar as pessoas
 * (ex.: "troca do firewall no sábado"). Passa por aprovação de um administrador antes de executar.
 */
#[Fillable([
    'title', 'description', 'risk', 'status', 'impact', 'rollback_plan', 'scheduled_start', 'scheduled_end',
    'assignee_id', 'created_by', 'approved_by', 'approved_at', 'finished_at', 'result_notes', 'problem_id',
])]
class ChangeRequest extends Model
{
    public const STATUSES = [
        'planejada' => 'Aguardando aprovação',
        'aprovada' => 'Aprovada',
        'em_execucao' => 'Em execução',
        'concluida' => 'Concluída',
        'falhou' => 'Falhou / desfeita',
        'cancelada' => 'Cancelada',
    ];

    public const BADGES = [
        'planejada' => 'bg-yellow-100 text-yellow-800',
        'aprovada' => 'bg-blue-100 text-blue-800',
        'em_execucao' => 'bg-amber-100 text-amber-800',
        'concluida' => 'bg-green-100 text-green-800',
        'falhou' => 'bg-red-100 text-red-800',
        'cancelada' => 'bg-gray-200 text-gray-700',
    ];

    public const RISKS = [
        'baixo' => 'Baixo',
        'medio' => 'Médio',
        'alto' => 'Alto',
    ];

    /** De cada status, para onde a mudança pode ir pelos botões da tela. */
    public const TRANSITIONS = [
        'planejada' => ['aprovada', 'cancelada'],
        'aprovada' => ['em_execucao', 'cancelada'],
        'em_execucao' => ['concluida', 'falhou'],
        'concluida' => [],
        'falhou' => [],
        'cancelada' => [],
    ];

    protected $attributes = ['status' => 'planejada', 'risk' => 'baixo'];

    protected function casts(): array
    {
        return [
            'scheduled_start' => 'datetime',
            'scheduled_end' => 'datetime',
            'approved_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function problem(): BelongsTo
    {
        return $this->belongsTo(Problem::class);
    }

    /** Serviços afetados (mapa de serviços). */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(ItService::class, 'change_request_it_service')->orderBy('name');
    }

    public function notices(): HasMany
    {
        return $this->hasMany(StatusNotice::class);
    }

    /** Ainda vai acontecer ou está acontecendo. */
    public function scopePending(Builder $query): Builder
    {
        return $query->whereIn('status', ['planejada', 'aprovada', 'em_execucao']);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, ['concluida', 'falhou', 'cancelada'], true);
    }

    public function canMoveTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function badgeClasses(): string
    {
        return self::BADGES[$this->status] ?? 'bg-gray-100 text-gray-700';
    }

    public function riskLabel(): string
    {
        return self::RISKS[$this->risk] ?? $this->risk;
    }

    public function riskClasses(): string
    {
        return match ($this->risk) {
            'alto' => 'bg-red-100 text-red-800',
            'medio' => 'bg-amber-100 text-amber-800',
            default => 'bg-gray-100 text-gray-700',
        };
    }

    /** "sáb 22/11 08:00 – 12:00" */
    public function windowLabel(): string
    {
        $start = $this->scheduled_start;
        $end = $this->scheduled_end;

        $text = $start->translatedFormat('D d/m H:i');
        if ($end) {
            $text .= ' – '.($end->isSameDay($start) ? $end->format('H:i') : $end->translatedFormat('D d/m H:i'));
        }

        return $text;
    }

    /** MUD-0003 */
    protected function number(): Attribute
    {
        return Attribute::get(fn () => 'MUD-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT));
    }
}
