<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pedido a um setor (RH, Financeiro, Manutenção...). Quem é do setor atende; quem pediu acompanha.
 * Separado dos chamados de TI de propósito: cada setor tem a própria fila.
 */
#[Fillable(['sector_id', 'request_type_id', 'requester_id', 'assignee_id', 'title', 'description', 'status', 'due_at', 'resolved_at', 'last_activity_at'])]
class SectorRequest extends Model
{
    /** status => [rótulo, classes] */
    public const STATUSES = [
        'aberto' => ['Aberto', 'bg-blue-100 text-blue-800'],
        'em_andamento' => ['Em andamento', 'bg-amber-100 text-amber-800'],
        'aguardando' => ['Aguardando quem pediu', 'bg-purple-100 text-purple-800'],
        'concluido' => ['Concluído', 'bg-green-100 text-green-800'],
        'cancelado' => ['Cancelado', 'bg-gray-200 text-gray-700'],
    ];

    public const ACTIVE = ['aberto', 'em_andamento', 'aguardando'];

    public const DISK = 'local';

    protected $attributes = ['status' => 'aberto'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'resolved_at' => 'datetime', 'last_activity_at' => 'datetime'];
    }

    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(RequestType::class, 'request_type_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SectorRequestMessage::class)->orderBy('created_at')->orderBy('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(SectorRequestAttachment::class)->orderBy('id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', self::ACTIVE);
    }

    /** Quem pediu vê os seus; quem é do setor vê a fila do setor; administrador vê tudo. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->where('requester_id', $user->id)
            ->when($user->sector_id, fn ($q) => $q->orWhere('sector_id', $user->sector_id)));
    }

    /** Quem atende: as pessoas do setor (e administradores). */
    public function isAttendant(User $user): bool
    {
        return $user->isAdmin() || ($user->sector_id !== null && $user->sector_id === $this->sector_id);
    }

    public function canBeSeenBy(User $user): bool
    {
        return $this->requester_id === $user->id || $this->isAttendant($user);
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE, true);
    }

    public function isOverdue(): bool
    {
        return $this->isActive() && $this->due_at?->isPast();
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status][0] ?? $this->status;
    }

    public function badgeClasses(): string
    {
        return self::STATUSES[$this->status][1] ?? 'bg-gray-100 text-gray-700';
    }

    /** Registra no histórico (mensagem, nota interna ou só um evento). */
    public function log(?User $user, ?string $body, bool $internal = false, ?string $event = null): SectorRequestMessage
    {
        $this->forceFill(['last_activity_at' => now()])->save();

        return $this->messages()->create([
            'user_id' => $user?->id, 'body' => filled($body) ? trim($body) : null, 'internal' => $internal, 'event' => $event, 'created_at' => now(),
        ]);
    }

    /** PED-0012 */
    protected function number(): Attribute
    {
        return Attribute::get(fn () => 'PED-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT));
    }
}
