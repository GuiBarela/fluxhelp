<?php

namespace App\Models;

use App\Enums\Permission;
use App\Support\Delegation;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Solicitação de compra. Caminho:
 *   solicitante pede → diretor do setor aprova (ou devolve para ajuste / reprova)
 *   → Compras: em cotação → comprada → aguardando entrega → entregue.
 * "status_since" marca desde quando está parada na situação atual.
 */
#[Fillable([
    'title', 'justification', 'requester_id', 'sector_id', 'approver_id', 'status', 'status_since', 'urgency', 'needed_by',
    'estimated_total', 'decided_by', 'decided_at', 'purchaser_id', 'supplier', 'supplier_id', 'final_total', 'order_number',
    'expected_delivery', 'delivered_at', 'last_update_at',
])]
class PurchaseRequest extends Model
{
    use HasFactory;

    /** status => [rótulo, etapa (com quem está), classes do selo] */
    public const STATUSES = [
        'aguardando_aprovacao' => ['Aguardando aprovação', 'diretoria', 'bg-yellow-100 text-yellow-800'],
        'ajuste' => ['Devolvida para ajuste', 'solicitante', 'bg-orange-100 text-orange-800'],
        'aprovada' => ['Aprovada — na fila de Compras', 'compras', 'bg-sky-100 text-sky-800'],
        'em_cotacao' => ['Em cotação', 'compras', 'bg-indigo-100 text-indigo-800'],
        'comprada' => ['Comprada', 'compras', 'bg-violet-100 text-violet-800'],
        'aguardando_entrega' => ['Aguardando entrega', 'entrega', 'bg-amber-100 text-amber-800'],
        'entregue' => ['Entregue', null, 'bg-green-100 text-green-800'],
        'reprovada' => ['Reprovada', null, 'bg-red-100 text-red-800'],
        'cancelada' => ['Cancelada', null, 'bg-gray-200 text-gray-700'],
    ];

    /** Etapa => [nome, dias parado para virar alerta] */
    public const STAGES = [
        'diretoria' => ['Diretoria (aprovação)', 2],
        'compras' => ['Compras', 5],
        'entrega' => ['Fornecedor (entrega)', 10],
        'solicitante' => ['Solicitante (ajuste)', 5],
    ];

    /** Caminho de Compras, na ordem. Compras só avança (ou registra andamento na mesma situação). */
    public const PURCHASING_FLOW = ['aprovada', 'em_cotacao', 'comprada', 'aguardando_entrega', 'entregue'];

    public const URGENCIES = [
        'baixa' => ['Baixa', 'bg-gray-100 text-gray-700'],
        'normal' => ['Normal', 'bg-blue-50 text-blue-700'],
        'urgente' => ['Urgente', 'bg-red-100 text-red-800'],
    ];

    public const DISK = 'local';

    protected $attributes = ['status' => 'aguardando_aprovacao', 'urgency' => 'normal', 'estimated_total' => 0];

    protected function casts(): array
    {
        return [
            'status_since' => 'datetime',
            'needed_by' => 'date',
            'estimated_total' => 'decimal:2',
            'final_total' => 'decimal:2',
            'decided_at' => 'datetime',
            'expected_delivery' => 'date',
            'delivered_at' => 'datetime',
            'last_update_at' => 'datetime',
        ];
    }

    // ---- Relações -----------------------------------------------------------

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function purchaser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'purchaser_id');
    }

    public function supplierRecord(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseRequestItem::class)->orderBy('position')->orderBy('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(PurchaseRequestEvent::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(PurchaseRequestAttachment::class)->orderBy('id');
    }

    // ---- Consultas ----------------------------------------------------------

    /** Ainda não terminou (nem entregue, nem reprovada, nem cancelada). */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::openStatuses());
    }

    /** @return list<string> */
    public static function openStatuses(): array
    {
        return array_keys(array_filter(self::STATUSES, fn ($s) => $s[1] !== null));
    }

    /** @return list<string> situações de uma etapa (ex.: "compras") */
    public static function statusesOfStage(string $stage): array
    {
        return array_keys(array_filter(self::STATUSES, fn ($s) => $s[1] === $stage));
    }

    /** Pode ver tudo: Compras, quem aprova qualquer compra e a diretoria. */
    public static function seesAll(User $user): bool
    {
        return $user->hasPermission(Permission::Purchasing)
            || $user->hasPermission(Permission::PurchaseApprove)
            || $user->hasPermission(Permission::Executive);
    }

    /** O que a pessoa enxerga: tudo (ver seesAll) ou as próprias + as dos setores que ela aprova. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if (self::seesAll($user)) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q
            ->where('requester_id', $user->id)
            ->orWhereIn('approver_id', Delegation::actingFor($user))
            ->orWhereIn('sector_id', Sector::where('purchase_approver_id', $user->id)->select('id')));
    }

    /** Esperando a decisão desta pessoa (diretor indicado, substituto dele ou quem aprova qualquer compra). */
    public function scopeAwaitingDecisionBy(Builder $query, User $user): Builder
    {
        $query->where('status', 'aguardando_aprovacao');

        return $user->hasPermission(Permission::PurchaseApprove) ? $query : $query->whereIn('approver_id', Delegation::actingFor($user));
    }

    // ---- Regras -------------------------------------------------------------

    public function canBeSeenBy(User $user): bool
    {
        return self::seesAll($user) || $this->requester_id === $user->id || Delegation::canActAs($user, $this->approver_id)
            || ($this->sector_id && $this->sector?->purchase_approver_id === $user->id);
    }

    public function canDecide(User $user): bool
    {
        return $this->status === 'aguardando_aprovacao'
            && (Delegation::canActAs($user, $this->approver_id) || $user->hasPermission(Permission::PurchaseApprove));
    }

    /** O solicitante corrige enquanto ninguém aprovou (ou quando voltou para ajuste). */
    public function canEdit(User $user): bool
    {
        return in_array($this->status, ['aguardando_aprovacao', 'ajuste'], true)
            && ($this->requester_id === $user->id || $user->isAdmin());
    }

    /** O solicitante desiste enquanto não foi comprada. */
    public function canCancel(User $user): bool
    {
        return in_array($this->status, ['aguardando_aprovacao', 'ajuste', 'aprovada', 'em_cotacao'], true)
            && ($this->requester_id === $user->id || $user->isAdmin());
    }

    /** Compras informa a situação depois de aprovada, até a entrega. */
    public function canBeHandledBy(User $user): bool
    {
        return $user->hasPermission(Permission::Purchasing)
            && in_array($this->status, ['aprovada', 'em_cotacao', 'comprada', 'aguardando_entrega'], true);
    }

    /** @return list<string> para onde Compras pode levar (a situação atual = só registrar andamento) */
    public function purchasingOptions(): array
    {
        $at = array_search($this->status, self::PURCHASING_FLOW, true);

        return $at === false ? [] : array_slice(self::PURCHASING_FLOW, max(1, $at));
    }

    /**
     * Quem decide: o diretor indicado no setor; sem ele, quem tem "Aprovar qualquer compra".
     *
     * @return EloquentCollection<int, User>
     */
    public function approvers(): EloquentCollection
    {
        if ($this->approver?->active) {
            return new EloquentCollection(array_filter([$this->approver, Delegation::delegateOf($this->approver)]));
        }

        return User::withAnyPermission([Permission::PurchaseApprove])->get();
    }

    // ---- Andamento ----------------------------------------------------------

    /** Muda a situação (ou só registra um andamento, se for a mesma) e guarda no histórico. */
    public function moveTo(string $status, ?User $user, ?string $note = null, array $extra = []): PurchaseRequestEvent
    {
        $from = $this->status;
        $changed = $from !== $status;

        $this->fill($extra + ['last_update_at' => now()]);
        if ($changed) {
            $this->status = $status;
            $this->status_since = now();
        }
        $this->save();

        return $this->events()->create([
            'user_id' => $user?->id,
            'from_status' => $changed ? $from : null,
            'to_status' => $changed ? $status : null,
            'note' => filled($note) ? trim($note) : null,
            'created_at' => now(),
        ]);
    }

    public function recalculateTotal(): void
    {
        $this->update(['estimated_total' => round($this->items()->get()->sum(fn (PurchaseRequestItem $i) => $i->total() ?? 0), 2)]);
    }

    // ---- Apresentação -------------------------------------------------------

    public static function statusLabelFor(?string $status): string
    {
        return self::STATUSES[$status][0] ?? (string) $status;
    }

    public function statusLabel(): string
    {
        return self::statusLabelFor($this->status);
    }

    public function badgeClasses(): string
    {
        return self::STATUSES[$this->status][2] ?? 'bg-gray-100 text-gray-700';
    }

    public function stage(): ?string
    {
        return self::STATUSES[$this->status][1] ?? null;
    }

    public function isFinished(): bool
    {
        return $this->stage() === null;
    }

    /** "Diretoria · Maria" / "Compras · João" / "Solicitante · Ana" */
    public function holderLabel(): string
    {
        return match ($this->stage()) {
            'diretoria' => 'Diretoria · '.($this->approver?->name ?? 'quem aprova compras'),
            'compras' => 'Compras'.($this->purchaser ? ' · '.$this->purchaser->name : ''),
            'entrega' => 'Fornecedor'.($this->supplier ? ' · '.$this->supplier : ''),
            'solicitante' => 'Solicitante · '.($this->requester?->name ?? '—'),
            default => '—',
        };
    }

    /** Dias completos na situação atual. */
    public function daysInStatus(): int
    {
        return (int) ($this->status_since ?? $this->created_at ?? now())->diffInDays(now());
    }

    /** Parada além do normal para a etapa (ou entrega atrasada). */
    public function isStalled(): bool
    {
        $stage = $this->stage();
        if ($stage === null) {
            return false;
        }
        if ($stage === 'entrega' && $this->expected_delivery) {
            return $this->expected_delivery->lt(today());
        }

        return $this->daysInStatus() >= self::STAGES[$stage][1];
    }

    public function urgencyLabel(): string
    {
        return self::URGENCIES[$this->urgency][0] ?? $this->urgency;
    }

    public function urgencyClasses(): string
    {
        return self::URGENCIES[$this->urgency][1] ?? 'bg-gray-100 text-gray-700';
    }

    /** CMP-0007 */
    protected function number(): Attribute
    {
        return Attribute::get(fn () => 'CMP-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT));
    }

    /** Valor que vale: o final (se Compras informou) ou o estimado. */
    public function amount(): float
    {
        return (float) ($this->final_total ?? $this->estimated_total);
    }
}
