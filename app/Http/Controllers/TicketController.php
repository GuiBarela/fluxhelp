<?php

namespace App\Http\Controllers;

use App\Enums\AssetStatus;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Asset;
use App\Models\CannedReply;
use App\Models\Category;
use App\Models\Problem;
use App\Models\SavedView;
use App\Models\ServiceItem;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TicketNotifier;
use App\Services\TicketOpener;
use App\Services\TicketUpdater;
use App\Support\AttachmentRules;
use App\Support\PriorityMatrix;
use App\Support\Spreadsheet\SpreadsheetExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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
            'views' => $this->views($user),
            'filters' => ['status' => $status] + $filters,
            'categories' => Category::orderBy('name')->get(),
            'staff' => $user->isStaff() ? User::staff()->orderBy('name')->get() : collect(),
        ]);
    }

    /** Filtros que uma fila salva pode guardar. */
    private const VIEW_KEYS = ['q', 'status', 'priority', 'category', 'assignee', 'sort'];

    /**
     * Filas no topo da lista: as prontas (para a equipe) + as salvas pela pessoa, cada uma com a contagem.
     *
     * @return Collection<int, array{id: ?int, name: string, filters: array, count: int}>
     */
    private function views(User $user): Collection
    {
        $builtIn = $user->isStaff() ? [
            ['id' => null, 'name' => 'Meus em aberto', 'filters' => ['assignee' => 'meus']],
            ['id' => null, 'name' => 'Sem responsável', 'filters' => ['assignee' => 'nenhum']],
            ['id' => null, 'name' => 'Atrasados', 'filters' => ['status' => 'atrasados']],
        ] : [];

        return collect($builtIn)
            ->concat(SavedView::where('user_id', $user->id)->orderBy('sort')->orderBy('id')->get()
                ->map(fn (SavedView $v) => ['id' => $v->id, 'name' => $v->name, 'filters' => $v->filters]))
            ->map(fn (array $v) => $v + ['count' => $this->listQuery($user, $v['filters'], $v['filters']['status'] ?? 'ativos')->count()]);
    }

    /** Salva os filtros atuais da lista como uma fila com nome. */
    public function saveView(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'query' => ['nullable', 'string', 'max:1000'],
        ], [], ['name' => 'nome da fila']);

        $user = $request->user();
        if (SavedView::where('user_id', $user->id)->count() >= 15) {
            return back()->with('error', 'Você já tem 15 filas salvas. Apague alguma antes de criar outra.');
        }

        parse_str((string) ($data['query'] ?? ''), $query);
        $filters = array_filter(array_intersect_key($query, array_flip(self::VIEW_KEYS)), fn ($v) => is_string($v) && $v !== '');

        SavedView::create(['user_id' => $user->id, 'name' => trim($data['name']), 'filters' => $filters]);

        return redirect()->route('tickets.index', $filters)->with('status', "Fila “{$data['name']}” salva.");
    }

    public function destroyView(Request $request, SavedView $view): RedirectResponse
    {
        abort_unless($view->user_id === $request->user()->id, 403);
        $view->delete();

        return redirect()->route('tickets.index')->with('status', "Fila “{$view->name}” removida.");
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
            ->when($status === 'em_risco', fn ($q) => $q->atRisk(SlaBoardController::RISK_MINUTES))
            ->when($status === 'sem_resposta', fn ($q) => $q->awaitingFirstResponse())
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
            // Prioridade vem da matriz impacto × urgência (tela) ou direto (integrações antigas).
            'impact' => ['required_without:priority', 'nullable', Rule::in(array_keys(PriorityMatrix::IMPACTS))],
            'urgency' => ['required_without:priority', 'nullable', Rule::in(array_keys(PriorityMatrix::URGENCIES))],
            'priority' => ['required_without_all:impact,urgency', 'nullable', Rule::enum(TicketPriority::class)],
            'watchers' => ['nullable', 'array', 'max:10'],
            'watchers.*' => [Rule::exists('users', 'id')->where('active', true)],
        ] + AttachmentRules::rules(), [], ['watchers' => 'acompanhantes', 'watchers.*' => 'acompanhante']);

        $ticket = $this->opener->open(
            requester: $request->user(),
            attributes: [
                'title' => $data['title'],
                'description' => $data['description'],
                'category_id' => $data['category_id'],
                'priority' => filled($data['impact'] ?? null) && filled($data['urgency'] ?? null)
                    ? PriorityMatrix::priority($data['impact'], $data['urgency'])
                    : $data['priority'],
                'impact' => $data['impact'] ?? null,
                'urgency' => $data['urgency'] ?? null,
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

        // Abriu o chamado: os avisos dele no sininho contam como lidos.
        $user->unreadNotifications()->where('data->ticket_id', $ticket->id)->update(['read_at' => now()]);

        $ticket->load([
            'requester.employee', 'assignee', 'category', 'watchers', 'timeEntries.user', 'approver', 'approvalDecidedBy',
            'asset', 'mergedInto', 'mergedTickets', 'problem',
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
            // Equipamentos para vincular: os do solicitante aparecem primeiro.
            'assets' => $user->isStaff()
                ? Asset::query()->where(fn ($q) => $q->where('status', '!=', AssetStatus::Baixado)->orWhereKey($ticket->asset_id ?? 0))
                    ->with('employee:id,name')->orderBy('tag')->get(['id', 'tag', 'name', 'employee_id'])
                : collect(),
            'requesterEmployeeId' => $ticket->requester->employee?->id,
            'problems' => $user->isStaff()
                ? Problem::query()->where(fn ($q) => $q->open()->orWhereKey($ticket->problem_id ?? 0))->orderByDesc('id')->get(['id', 'title', 'status'])
                : collect(),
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
            'asset_id' => ['nullable', 'exists:assets,id'],
            'problem_id' => ['nullable', 'exists:problems,id'],
        ]);

        $changes = [
            'status' => TicketStatus::from($data['status']),
            'priority' => TicketPriority::from($data['priority']),
            'category_id' => isset($data['category_id']) ? (int) $data['category_id'] : null,
            'assignee_id' => isset($data['assignee_id']) ? (int) $data['assignee_id'] : null,
        ];
        // Campos opcionais: só mudam quando vêm no formulário.
        foreach (['asset_id', 'problem_id'] as $field) {
            if ($request->has($field)) {
                $changes[$field] = isset($data[$field]) ? (int) $data[$field] : null;
            }
        }

        app(TicketUpdater::class)->apply($ticket, $request->user(), $changes);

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
