<?php

namespace App\Models;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Support\BusinessCalendar;
use App\Support\Delegation;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

#[Fillable([
    'title', 'description', 'status', 'priority', 'category_id', 'asset_id', 'merged_into_id', 'problem_id',
    'requester_id', 'assignee_id', 'due_at', 'resolved_at', 'closed_at',
    'sla_started_at', 'sla_paused_at', 'sla_paused_minutes', 'sla_warned_at', 'sla_breached_at',
    'rating', 'rating_comment', 'rated_at', 'first_response_due_at', 'first_response_at', 'impact', 'urgency', 'source_message_id',
    'service_item_id', 'recurring_ticket_id', 'form_data', 'approver_id', 'approval_decided_by', 'approval_decided_at', 'approval_comment',
])]
class Ticket extends Model
{
    use HasFactory;

    protected $attributes = [
        'status' => 'aberto',
        'priority' => 'media',
    ];

    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'priority' => TicketPriority::class,
            'due_at' => 'datetime',
            'first_response_due_at' => 'datetime',
            'first_response_at' => 'datetime',
            'sla_started_at' => 'datetime',
            'sla_paused_at' => 'datetime',
            'sla_paused_minutes' => 'integer',
            'sla_warned_at' => 'datetime',
            'sla_breached_at' => 'datetime',
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
            'rating' => 'integer',
            'rated_at' => 'datetime',
            'form_data' => 'array',
            'approval_decided_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Calcula o prazo (SLA) ao abrir o chamado, contando só o horário de expediente.
        static::creating(function (Ticket $ticket) {
            if ($ticket->status === TicketStatus::AguardandoAprovacao) {
                return; // o prazo só começa depois da aprovação
            }
            $ticket->sla_started_at ??= now();
            $calendar = BusinessCalendar::current();
            $ticket->due_at ??= $calendar->addMinutes($ticket->sla_started_at, $ticket->slaHours() * 60);
            $ticket->first_response_due_at ??= $calendar->addMinutes($ticket->sla_started_at, $ticket->priority->firstResponseMinutes());
        });
    }

    /** Horas úteis para resolver: o prazo próprio da categoria (se houver) ou o da prioridade. */
    public function slaHours(): int
    {
        $categoryHours = $this->category_id ? $this->category?->sla_hours : null;

        return $categoryHours ?: $this->priority->slaHours();
    }

    /** Primeira resposta da TI: null = ainda não houve; true/false = dentro/fora do prazo. */
    public function metFirstResponse(): ?bool
    {
        if ($this->first_response_at === null) {
            return null;
        }

        return $this->first_response_due_at === null || $this->first_response_at->lte($this->first_response_due_at);
    }

    /** Ainda sem resposta da TI e com o prazo de primeira resposta vencido. */
    public function isFirstResponseOverdue(): bool
    {
        return $this->first_response_at === null && $this->status->isActive() && (bool) $this->first_response_due_at?->isPast();
    }

    /** Ativos sem primeira resposta e com esse prazo vencido. */
    public function scopeAwaitingFirstResponse(Builder $query): Builder
    {
        return $query->active()->whereNull('first_response_at')->where('first_response_due_at', '<', now());
    }

    // ---- Relacionamentos -------------------------------------------------

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function replies(): HasMany
    {
        return $this->hasMany(TicketReply::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TicketAttachment::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(TicketEvent::class);
    }

    public function serviceItem(): BelongsTo
    {
        return $this->belongsTo(ServiceItem::class);
    }

    /** Equipamento (ativo do inventário) com defeito. */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    /** Chamado em que este foi mesclado (duplicado). */
    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'merged_into_id');
    }

    /** Duplicados que foram mesclados neste chamado. */
    public function mergedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'merged_into_id');
    }

    /** Problema (causa raiz) do qual este chamado faz parte. */
    public function problem(): BelongsTo
    {
        return $this->belongsTo(Problem::class);
    }

    /** Recorrência que gerou este chamado (se veio de uma). */
    public function recurringTicket(): BelongsTo
    {
        return $this->belongsTo(RecurringTicket::class);
    }

    /** Quem deve aprovar (null = qualquer administrador). */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    public function approvalDecidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approval_decided_by');
    }

    public function isAwaitingApproval(): bool
    {
        return $this->status === TicketStatus::AguardandoAprovacao;
    }

    /** Pode aprovar: o aprovador definido ou, se não houver, um administrador. */
    public function canBeApprovedBy(User $user): bool
    {
        return $this->isAwaitingApproval()
            && $user->id !== $this->requester_id
            && ($this->approver_id ? Delegation::canActAs($user, $this->approver_id) : $user->isAdmin());
    }

    /** Solicitações esperando a decisão desta pessoa. */
    public function scopeAwaitingApprovalBy(Builder $query, User $user): Builder
    {
        return $query->where('status', TicketStatus::AguardandoAprovacao)
            ->where('requester_id', '!=', $user->id)
            ->where(fn (Builder $q) => $user->isAdmin()
                ? $q->whereIn('approver_id', Delegation::actingFor($user))->orWhereNull('approver_id')
                : $q->whereIn('approver_id', Delegation::actingFor($user)));
    }

    /** Acompanhantes (CC): recebem as atualizações e podem responder. */
    public function watchers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'ticket_watchers')->orderBy('name');
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(TicketTimeEntry::class)->latest('worked_on')->latest('id');
    }

    // ---- Scopes ----------------------------------------------------------

    /** Quem não é da equipe vê os chamados que abriu e os que acompanha (CC). */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->isStaff() ? $query : $query->where(fn (Builder $q) => $q
            ->where('requester_id', $user->id)
            ->orWhereHas('watchers', fn (Builder $w) => $w->whereKey($user->id)));
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', array_map(fn ($s) => $s->value, TicketStatus::active()));
    }

    /** Atrasados: ativos, com o prazo vencido e sem pausa (aguardando usuário não conta). */
    public function scopeOverdue(Builder $query): Builder
    {
        return $query->active()->whereNull('sla_paused_at')->where('due_at', '<', now());
    }

    // ---- Helpers ---------------------------------------------------------

    /** Número amigável: #00042 */
    protected function number(): Attribute
    {
        return Attribute::get(fn () => '#'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT));
    }

    /**
     * Técnicos que participam do chamado: o responsável e quem já respondeu,
     * deixou nota interna ou alterou algo (status, prioridade...). Eles recebem
     * os avisos do chamado a partir da primeira participação.
     */
    public function participants(): Collection
    {
        return User::staff()
            ->where(fn ($q) => $q
                ->whereKey($this->assignee_id ?? 0)
                ->orWhereIn('id', $this->replies()->select('user_id'))
                ->orWhereIn('id', $this->events()->whereNotNull('user_id')->select('user_id')))
            ->get();
    }

    /** Resolvido dentro do prazo (SLA)? null enquanto não foi resolvido. */
    public function metSla(): ?bool
    {
        if ($this->resolved_at === null) {
            return null;
        }

        return $this->due_at === null || $this->resolved_at->lte($this->due_at);
    }

    /** Ativo, com prazo correndo e vencendo nos próximos $minutes minutos. */
    public function scopeAtRisk(Builder $query, int $minutes): Builder
    {
        return $query->active()->whereNull('sla_paused_at')->whereBetween('due_at', [now(), now()->addMinutes($minutes)]);
    }

    /** Acha um chamado pelo número digitado ("#00042", "42"...). */
    public static function findByNumber(?string $number): ?self
    {
        $id = (int) ltrim(trim((string) $number), '#0');

        return $id > 0 ? static::find($id) : null;
    }

    public function isOverdue(): bool
    {
        return $this->status->isActive() && ! $this->isSlaPaused() && (bool) $this->due_at?->isPast();
    }

    public function isSlaPaused(): bool
    {
        return $this->sla_paused_at !== null;
    }

    /**
     * Começa a contar o prazo agora (abertura ou aprovação de uma solicitação).
     */
    public function startSla(?CarbonInterface $at = null): void
    {
        $this->sla_started_at = $at ?? now();
        $this->sla_paused_minutes = 0;
        $this->recalculateDueDate();
    }

    /**
     * Prazo = início + horas do SLA da prioridade + tempo que ficou pausado, tudo em horário de expediente.
     * Se o novo prazo ainda não venceu, os avisos de "vai vencer"/"venceu" podem disparar de novo.
     */
    public function recalculateDueDate(?BusinessCalendar $calendar = null): void
    {
        $start = $this->sla_started_at ?? $this->created_at ?? now();
        $calendar ??= BusinessCalendar::current();
        $this->due_at = $calendar->addMinutes($start, $this->slaHours() * 60 + (int) $this->sla_paused_minutes);

        // Enquanto ninguém respondeu, o prazo de primeira resposta acompanha a prioridade atual.
        if ($this->first_response_at === null) {
            $this->first_response_due_at = $calendar->addMinutes($start, $this->priority->firstResponseMinutes());
        }

        if ($this->due_at->isFuture()) {
            $this->sla_warned_at = null;
            $this->sla_breached_at = null;
        }
    }

    public function logEvent(?User $user, string $description): TicketEvent
    {
        return $this->events()->create([
            'user_id' => $user?->id,
            'description' => $description,
        ]);
    }

    /** Atualiza o status cuidando das datas de resolução/fechamento. */
    public function transitionTo(TicketStatus $status): void
    {
        // Pausa o prazo enquanto espera o usuário; ao sair desse status, soma o tempo pausado.
        if ($status === TicketStatus::AguardandoUsuario && ! $this->isSlaPaused()) {
            $this->sla_paused_at = now();
        } elseif ($status !== TicketStatus::AguardandoUsuario && $this->isSlaPaused()) {
            $calendar = BusinessCalendar::current();
            $this->sla_paused_minutes = (int) $this->sla_paused_minutes + $calendar->minutesBetween($this->sla_paused_at, now());
            $this->sla_paused_at = null;
            $this->recalculateDueDate($calendar);
        }

        $this->status = $status;

        if ($status === TicketStatus::Resolvido) {
            $this->resolved_at ??= now();
        } elseif ($status !== TicketStatus::Fechado) {
            $this->resolved_at = null; // reaberto
        }

        $this->closed_at = $status === TicketStatus::Fechado ? now() : null;
    }
}
