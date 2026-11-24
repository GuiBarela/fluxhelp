<?php

namespace App\Models;

use App\Enums\Permission;
use App\Support\Delegation;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Reembolso de despesas: a pessoa lança os gastos com comprovante, o gestor do setor aprova
 * e o Financeiro (rotina "reembolsos") marca como pago.
 */
#[Fillable([
    'requester_id', 'sector_id', 'approver_id', 'title', 'status', 'total', 'pix_key',
    'decided_by', 'decided_at', 'decision_note', 'paid_by', 'paid_on', 'payment_note',
])]
class ExpenseClaim extends Model
{
    /** status => [rótulo, classes] */
    public const STATUSES = [
        'enviado' => ['Aguardando aprovação', 'bg-yellow-100 text-yellow-800'],
        'devolvido' => ['Devolvido para ajuste', 'bg-orange-100 text-orange-800'],
        'aprovado' => ['Aprovado — aguardando pagamento', 'bg-sky-100 text-sky-800'],
        'pago' => ['Pago', 'bg-green-100 text-green-800'],
        'reprovado' => ['Reprovado', 'bg-red-100 text-red-800'],
        'cancelado' => ['Cancelado', 'bg-gray-200 text-gray-700'],
    ];

    public const CATEGORIES = [
        'combustivel' => 'Combustível',
        'transporte' => 'Transporte (táxi, app, ônibus)',
        'estacionamento' => 'Estacionamento / pedágio',
        'alimentacao' => 'Alimentação',
        'hospedagem' => 'Hospedagem',
        'material' => 'Material / compra pequena',
        'outros' => 'Outros',
    ];

    public const DISK = 'local';

    protected $attributes = ['status' => 'enviado', 'total' => 0];

    protected function casts(): array
    {
        return ['total' => 'decimal:2', 'decided_at' => 'datetime', 'paid_on' => 'date'];
    }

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

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ExpenseItem::class)->orderBy('spent_on')->orderBy('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ExpenseAttachment::class)->orderBy('id');
    }

    /** Financeiro, quem aprova qualquer compra e a diretoria veem todos; os demais, os seus e os que aprovam. */
    public static function seesAll(User $user): bool
    {
        return $user->hasPermission(Permission::Reimbursements) || $user->hasPermission(Permission::PurchaseApprove) || $user->hasPermission(Permission::Executive);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if (self::seesAll($user)) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->where('requester_id', $user->id)->orWhereIn('approver_id', Delegation::actingFor($user))
            ->orWhereIn('sector_id', Sector::where('manager_id', $user->id)->select('id')));
    }

    public function scopeAwaitingDecisionBy(Builder $query, User $user): Builder
    {
        $query->where('status', 'enviado')->where('requester_id', '!=', $user->id);

        return $user->hasPermission(Permission::PurchaseApprove) ? $query : $query->whereIn('approver_id', Delegation::actingFor($user));
    }

    public function canBeSeenBy(User $user): bool
    {
        return self::seesAll($user) || $this->requester_id === $user->id || Delegation::canActAs($user, $this->approver_id)
            || ($this->sector_id && $this->sector?->manager_id === $user->id);
    }

    public function canDecide(User $user): bool
    {
        return $this->status === 'enviado' && (Delegation::canActAs($user, $this->approver_id) || $user->hasPermission(Permission::PurchaseApprove))
            && $this->requester_id !== $user->id;
    }

    public function canEdit(User $user): bool
    {
        return in_array($this->status, ['enviado', 'devolvido'], true) && $this->requester_id === $user->id;
    }

    public function canPay(User $user): bool
    {
        return $this->status === 'aprovado' && $user->hasPermission(Permission::Reimbursements);
    }

    /**
     * Quem aprova: o indicado; sem ele, quem tem "Aprovar qualquer compra".
     *
     * @return EloquentCollection<int, User>
     */
    public function approvers(): EloquentCollection
    {
        if ($this->approver?->active) {
            return new EloquentCollection(array_filter([$this->approver, Delegation::delegateOf($this->approver)]));
        }

        return User::withAnyPermission([Permission::PurchaseApprove])->where('id', '!=', $this->requester_id)->get();
    }

    /** Gestor do setor; sem gestor, o diretor de compras do setor (nunca a própria pessoa). */
    public static function approverFor(?Sector $sector, User $requester): ?int
    {
        foreach ([$sector?->manager, $sector?->purchaseApprover] as $candidate) {
            if ($candidate && $candidate->active && $candidate->id !== $requester->id) {
                return $candidate->id;
            }
        }

        return null;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status][0] ?? $this->status;
    }

    public function badgeClasses(): string
    {
        return self::STATUSES[$this->status][1] ?? 'bg-gray-100 text-gray-700';
    }

    /** RMB-0003 */
    protected function number(): Attribute
    {
        return Attribute::get(fn () => 'RMB-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT));
    }
}
