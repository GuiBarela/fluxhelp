<?php

namespace App\Models;

use App\Enums\TicketPriority;
use App\Models\Concerns\Auditable;
use Database\Factories\ServiceItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Serviço do catálogo ("Novo colaborador", "Solicitar equipamento"...).
 * Tem campos próprios no formulário e pode exigir aprovação antes de chegar à TI.
 */
#[Fillable([
    'name', 'description', 'icon', 'category_id', 'priority', 'fields',
    'requires_approval', 'approver_mode', 'approver_id', 'active', 'sort_order',
])]
class ServiceItem extends Model
{
    use Auditable;

    public function auditName(): string
    {
        return 'Catálogo de serviços';
    }

    public function auditLabel(): string
    {
        return (string) ($this->name);
    }

    /** @use HasFactory<ServiceItemFactory> */
    use HasFactory;

    public const FIELD_TYPES = [
        'text' => 'Texto curto',
        'textarea' => 'Texto longo',
        'select' => 'Lista de opções',
        'date' => 'Data',
        'number' => 'Número',
        'cpf' => 'CPF',
        'checkbox' => 'Sim/Não',
    ];

    public const APPROVER_MODES = [
        'gestor' => 'Gestor do setor de quem pediu',
        'usuario' => 'Uma pessoa específica',
    ];

    protected $attributes = [
        'priority' => 'media',
        'requires_approval' => false,
        'approver_mode' => 'gestor',
        'active' => true,
        'sort_order' => 0,
    ];

    protected function casts(): array
    {
        return [
            'fields' => 'array',
            'priority' => TicketPriority::class,
            'requires_approval' => 'boolean',
            'active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    /**
     * Quem aprova a solicitação desta pessoa. null = qualquer administrador
     * (quando o setor não tem gestor ou a pessoa escolhida saiu).
     */
    public function approverFor(User $requester): ?User
    {
        $approver = $this->designatedApprover($requester);

        // Ninguém aprova o próprio pedido; contas inativas também não.
        if ($approver === null || ! $approver->active || $approver->is($requester)) {
            return null;
        }

        return $approver;
    }

    /**
     * Motivo para a solicitação já nascer aprovada, ou null se precisa esperar alguém:
     * quem pede é o próprio aprovador definido, ou é administrador (que seria o aprovador
     * de reserva). Mandar para outra pessoa conferir só atrasaria o pedido.
     */
    public function autoApprovalReasonFor(User $requester): ?string
    {
        if (! $this->requires_approval) {
            return null;
        }

        if ($this->designatedApprover($requester)?->is($requester)) {
            return 'quem pediu é o aprovador';
        }

        return $requester->isAdmin() ? 'quem pediu é administrador' : null;
    }

    /** Aprovador pela regra do serviço, sem os filtros de approverFor(). */
    private function designatedApprover(User $requester): ?User
    {
        return match ($this->approver_mode) {
            'usuario' => $this->approver,
            default => $requester->sector?->manager,
        };
    }

    /** Administradores: aprovam quando não há aprovador definido. */
    public static function fallbackApprovers(): Collection
    {
        return User::admins()->get();
    }
}
