<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Throwable;

/**
 * Registro de auditoria: quem mudou o quê (usuários, setores, permissões, configurações...)
 * e as entradas no painel. Guardado por 1 ano (apagado sozinho pelo model:prune).
 */
#[Fillable(['user_id', 'user_name', 'event', 'subject_type', 'subject_id', 'subject_label', 'changes', 'ip', 'created_at'])]
class AuditLog extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    public const EVENTS = [
        'criado' => 'Criou',
        'alterado' => 'Alterou',
        'excluido' => 'Excluiu',
        'login' => 'Entrou no painel',
        'login_falhou' => 'Tentativa de login com erro',
        'logout' => 'Saiu do painel',
        'senha_redefinida' => 'Redefiniu a senha',
        'anonimizado' => 'Anonimizou (LGPD)',
    ];

    protected function casts(): array
    {
        return ['changes' => 'array', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subYear());
    }

    /**
     * Grava um registro. Nunca derruba a ação principal se a gravação falhar.
     *
     * @param  array<string, array{0: mixed, 1: mixed}>|null  $changes
     */
    public static function record(string $event, ?string $subjectType = null, ?int $subjectId = null, ?string $subjectLabel = null, ?array $changes = null, ?User $actor = null): void
    {
        try {
            $actor ??= auth()->user();

            static::create([
                'user_id' => $actor?->id,
                'user_name' => $actor?->name,
                'event' => $event,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'subject_label' => $subjectLabel ? mb_substr($subjectLabel, 0, 250) : null,
                'changes' => $changes ?: null,
                'ip' => app()->runningInConsole() ? null : request()->ip(),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function eventLabel(): string
    {
        return self::EVENTS[$this->event] ?? $this->event;
    }
}
