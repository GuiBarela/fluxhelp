<?php

namespace App\Http\Controllers;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\CannedReply;
use App\Models\Category;
use App\Models\ServiceItem;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TicketNotifier;
use App\Services\TicketOpener;
use App\Support\AttachmentRules;
use App\Support\Spreadsheet\SpreadsheetExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketController extends Controller
{
    public function __construct(
        private TicketNotifier $notifier,
        private TicketOpener $opener,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        [$filters, $status] = $this->listFilters($request);

        $tickets = $this->listQuery($user, $filters, $status)
            ->with(['requester', 'assignee', 'category'])
            ->paginate(15)
            ->withQueryString();

        return view('tickets.index', [
            'tickets' => $tickets,
            'filters' => ['status' => $status] + $filters,
            'categories' => Category::orderBy('name')->get(),
            'staff' => $user->isStaff() ? User::staff()->orderBy('name')->get() : collect(),
        ]);
    }

    /** Baixa a listagem (com os mesmos filtros da tela) como planilha. */
    public function export(Request $request, string $format): StreamedResponse
    {
        $user = $request->user();
        [$filters, $status] = $this->listFilters($request);

        $rows = $this->listQuery($user, $filters, $status)
            ->with(['requester', 'assignee', 'category'])
            ->lazy()
            ->map(fn (Ticket $t) => [
                $t->number, $t->title, $t->status->label(), $t->priority->label(), $t->category?->name,
                $t->requester->name, $t->assignee?->name,
                $t->created_at->format('d/m/Y H:i'), $t->due_at?->format('d/m/Y H:i'),
                $t->resolved_at?->format('d/m/Y H:i'), $t->closed_at?->format('d/m/Y H:i'),
                match ($t->metSla()) {
                    true => 'Sim', false => 'Não', null => ''
                },
                $t->rating,
            ]);

        return SpreadsheetExport::download('chamados-'.now()->format('Y-m-d'), [
            'Número', 'Título', 'Status', 'Prioridade', 'Categoria', 'Solicitante', 'Responsável',
            'Aberto em', 'Prazo (SLA)', 'Resolvido em', 'Fechado em', 'SLA cumprido', 'Avaliação',
        ], $rows, $format);
    }

    /**
     * @return array{0: array<string, mixed>, 1: string}
     */
    private function listFilters(Request $request): array
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string'],
            'priority' => ['nullable', Rule::enum(TicketPriority::class)],
            'category' => ['nullable', 'integer'],
            'assignee' => ['nullable', 'string'],
            'sort' => ['nullable', Rule::in(['recentes', 'prioridade', 'prazo'])],
        ]);

        return [$filters, $filters['status'] ?? 'ativos'];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function listQuery(User $user, array $filters, string $status): Builder
    {
        return Ticket::query()
            ->visibleTo($user)
            ->when($status === 'ativos', fn ($q) => $user->isStaff() ? $q->active() : $q->whereIn('status', TicketStatus::pending()))
            ->when($status === 'atrasados', fn ($q) => $q->overdue())
            ->when(TicketStatus::tryFrom($status), fn ($q, $s) => $q->where('status', $s))
            ->when($filters['priority'] ?? null, fn ($q, $p) => $q->where('priority', $p))
            ->when($filters['category'] ?? null, fn ($q, $c) => $q->where('category_id', $c))
            ->when($user->isStaff() ? ($filters['assignee'] ?? null) : null, function ($q, $a) use ($user) {
                match ($a) {
                    'meus' => $q->where('assignee_id', $user->id),
                    'nenhum' => $q->whereNull('assignee_id'),
                    default => $q->where('assignee_id', (int) $a),
                };
            })
            ->when($filters['q'] ?? null, function ($q, $term) {
                $q->where(function ($q) use ($term) {
                    $q->whereContains('title', $term);
                    $id = (int) ltrim($term, '#0');
                    if ($id > 0) {
                        $q->orWhere('id', $id);
                    }
                });
            })
            ->when($filters['sort'] ?? 'recentes', function ($q, $sort) {
                match ($sort) {
                    'prioridade' => $q->orderByRaw("CASE priority WHEN 'urgente' THEN 4 WHEN 'alta' THEN 3 WHEN 'media' THEN 2 ELSE 1 END DESC")->orderBy('due_at'),
                    'prazo' => $q->orderByRaw('due_at IS NULL')->orderBy('due_at'),
                    default => $q->latest('updated_at'),
                };
            });
    }

    public function create(): View
    {
        return view('tickets.create', [
            'categories' => Category::active()->orderBy('name')->get(),
            'people' => User::where('active', true)->whereKeyNot(request()->user()->id)->orderBy('name')->get(['id', 'name']),
            'services' => ServiceItem::active()->orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:10000'],
            'category_id' => ['required', Rule::exists('categories', 'id')->where('active', true)],
            'priority' => ['required', Rule::enum(TicketPriority::class)],
            'watchers' => ['nullable', 'array', 'max:10'],
            'watchers.*' => [Rule::exists('users', 'id')->where('active', true)],
        ] + AttachmentRules::rules(), [], ['watchers' => 'acompanhantes', 'watchers.*' => 'acompanhante']);

        $ticket = $this->opener->open(
            requester: $request->user(),
            attributes: [
                'title' => $data['title'],
                'description' => $data['description'],
                'category_id' => $data['category_id'],
                'priority' => $data['priority'],
            ],
            files: $request->file('attachments'),
            watcherIds: array_map('intval', $data['watchers'] ?? []),
        );

        return redirect()->route('tickets.show', $ticket)
            ->with('status', "Chamado {$ticket->number} aberto com sucesso!");
    }

    public function show(Request $request, Ticket $ticket): View
    {
        Gate::authorize('view', $ticket);

        $user = $request->user();

        $ticket->load([
            'requester', 'assignee', 'category', 'watchers', 'timeEntries.user', 'approver', 'approvalDecidedBy',
            'attachments' => fn ($q) => $q->whereNull('ticket_reply_id'),
        ]);

        $replies = $ticket->replies()
            ->with(['user', 'attachments'])
            ->when(! $user->isStaff(), fn ($q) => $q->where('is_internal', false))
            ->get();

        $events = $ticket->events()->with('user')->get();

        // Linha do tempo única: respostas + eventos em ordem cronológica.
        $timeline = $replies->map(fn ($r) => ['type' => 'reply', 'at' => $r->created_at, 'item' => $r])
            ->concat($events->map(fn ($e) => ['type' => 'event', 'at' => $e->created_at, 'item' => $e]))
            ->sortBy('at')
            ->values();

        return view('tickets.show', [
            'ticket' => $ticket,
            'timeline' => $timeline,
            'categories' => Category::orderBy('name')->get(),
            'staff' => $user->isStaff() ? User::staff()->orderBy('name')->get() : collect(),
            'cannedReplies' => $user->isStaff() ? CannedReply::orderBy('title')->get(['id', 'title', 'body']) : collect(),
            // Pessoas que podem ser incluídas como acompanhantes
            'people' => $user->can('manageWatchers', $ticket) ? User::where('active', true)->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    /** Equipe altera status, prioridade, categoria e responsável. */
    public function update(Request $request, Ticket $ticket): RedirectResponse
    {
        Gate::authorize('manage', $ticket);

        $data = $request->validate([
            'status' => ['required', Rule::enum(TicketStatus::class)->only(TicketStatus::manageable())],
            'priority' => ['required', Rule::enum(TicketPriority::class)],
            'category_id' => ['nullable', 'exists:categories,id'],
            'assignee_id' => ['nullable', Rule::in(User::staff()->pluck('id')->all())],
        ]);

        $user = $request->user();
        $status = TicketStatus::from($data['status']);
        $priority = TicketPriority::from($data['priority']);

        $statusChanged = $status !== $ticket->status;
        $assigneeChanged = (int) ($data['assignee_id'] ?? 0) !== (int) $ticket->assignee_id;
        $previousAssigneeId = $ticket->assignee_id;

        DB::transaction(function () use ($ticket, $data, $user, $status, $priority, $statusChanged, $assigneeChanged) {
            if ($statusChanged) {
                $ticket->logEvent($user, "Status alterado de “{$ticket->status->label()}” para “{$status->label()}”");
                $ticket->transitionTo($status);
            }

            if ($priority !== $ticket->priority) {
                $ticket->logEvent($user, "Prioridade alterada de {$ticket->priority->label()} para {$priority->label()}");
                $ticket->priority = $priority;
                // Recalcula o prazo (horário de expediente) com o SLA da nova prioridade.
                $ticket->recalculateDueDate();
            }

            $categoryId = $data['category_id'] ?? null;
            if ((int) $categoryId !== (int) $ticket->category_id) {
                $ticket->category_id = $categoryId;
                $ticket->logEvent($user, 'Categoria alterada para '.(Category::find($categoryId)?->name ?? '—'));
            }

            if ($assigneeChanged) {
                $assigneeId = $data['assignee_id'] ?? null;
                $ticket->assignee_id = $assigneeId;
                $ticket->logEvent($user, $assigneeId
                    ? 'Responsável definido: '.User::find($assigneeId)->name
                    : 'Responsável removido');
            }

            $ticket->save();
        });

        $ticket->refresh();

        if ($statusChanged) {
            $this->notifier->statusChanged($ticket, $user);
        }
        if ($assigneeChanged) {
            $this->notifier->assigned($ticket, $user, $previousAssigneeId);
        }

        return back()->with('status', 'Chamado atualizado.');
    }

    /**
     * Botão "Assumir": o técnico pega o chamado para si.
     *
     * A tela envia quem era o responsável quando foi aberta ("expected_assignee"). Com a linha
     * travada, se outro técnico assumiu nesse meio-tempo, o clique é recusado em vez de
     * sobrescrever a atribuição dele em silêncio.
     */
    public function assign(Request $request, Ticket $ticket): RedirectResponse
    {
        Gate::authorize('manage', $ticket);

        $user = $request->user();
        $checksExpected = $request->has('expected_assignee');
        $expectedAssigneeId = $request->integer('expected_assignee') ?: null;

        $result = DB::transaction(function () use ($ticket, $user, $checksExpected, $expectedAssigneeId) {
            $locked = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);

            if ($locked->assignee_id === $user->id) {
                return ['ok' => true, 'previous' => $user->id];
            }

            if (! $locked->status->isActive()) {
                return ['ok' => false, 'message' => 'Este chamado já foi encerrado.'];
            }

            if ($checksExpected && $locked->assignee_id !== $expectedAssigneeId) {
                $name = $locked->assignee?->name ?? 'outra pessoa';

                return ['ok' => false, 'message' => "{$name} assumiu este chamado agora há pouco. Confira antes de assumir."];
            }

            $previousAssigneeId = $locked->assignee_id;
            $locked->assignee_id = $user->id;
            if ($locked->status === TicketStatus::Aberto) {
                $locked->transitionTo(TicketStatus::EmAndamento);
            }
            $locked->save();
            $locked->logEvent($user, "{$user->name} assumiu o chamado");

            return ['ok' => true, 'previous' => $previousAssigneeId];
        });

        if (! $result['ok']) {
            return back()->with('error', $result['message']);
        }

        // Avisa quem era o responsável e os demais técnicos que participam.
        if ($result['previous'] !== $user->id) {
            $this->notifier->assigned($ticket->refresh(), $user, $result['previous']);
        }

        return back()->with('status', 'Você assumiu este chamado.');
    }

    /**
     * O solicitante confirma que o problema foi resolvido e encerra o chamado,
     * podendo avaliar o atendimento (nota de 1 a 5 e comentário, ambos opcionais).
     */
    public function close(Request $request, Ticket $ticket): RedirectResponse
    {
        $user = $request->user();

        abort_unless($ticket->requester_id === $user->id, 403);

        $data = $request->validate([
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'rating_comment' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($ticket, $user, $data) {
            $locked = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);

            if ($locked->status === TicketStatus::Fechado) {
                return; // clique duplo: já foi fechado pela primeira requisição
            }

            abort_unless($locked->status === TicketStatus::Resolvido, 403);

            $locked->transitionTo(TicketStatus::Fechado);

            $description = 'Solicitante confirmou a solução e fechou o chamado';
            if (filled($data['rating'] ?? null)) {
                $locked->rating = (int) $data['rating'];
                $locked->rating_comment = filled($data['rating_comment'] ?? null) ? trim($data['rating_comment']) : null;
                $locked->rated_at = now();
                $description .= " (avaliação: {$locked->rating}/5)";
            }

            $locked->save();
            $locked->logEvent($user, $description);
        });

        return back()->with('status', 'Obrigado! Chamado fechado.');
    }
}
