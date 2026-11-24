<?php

namespace App\Http\Controllers;

use App\Enums\TicketStatus;
use App\Models\Problem;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TicketReplyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Problemas (ITSM): juntam vários chamados com a mesma causa, registram a causa raiz e a
 * solução de contorno e, ao resolver, podem responder e resolver todos os chamados vinculados.
 */
class ProblemController extends Controller
{
    public function __construct(private TicketReplyService $replies) {}

    public function index(Request $request): View
    {
        $status = $request->input('status', 'abertos');

        $problems = Problem::query()
            ->with('assignee')
            ->withCount(['tickets', 'tickets as active_tickets_count' => fn ($q) => $q->active()])
            ->when($status === 'abertos', fn ($q) => $q->open())
            ->when(array_key_exists($status, Problem::STATUSES), fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('problems.index', compact('problems', 'status'));
    }

    public function create(Request $request): View
    {
        $from = Ticket::find($request->integer('chamado'));

        return $this->form(new Problem([
            'title' => $from?->title,
            'description' => $from ? "Identificado a partir do chamado {$from->number}.\n\n{$from->description}" : null,
        ]), $from);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $user = $request->user();
        $from = Ticket::find($request->integer('from_ticket'));

        $problem = DB::transaction(function () use ($data, $user, $from) {
            $problem = Problem::create($data + ['created_by' => $user->id]);

            if ($from && $from->problem_id === null) {
                $from->update(['problem_id' => $problem->id]);
                $from->logEvent($user, "Vinculado ao problema {$problem->number}: {$problem->title}");
            }

            return $problem;
        });

        return redirect()->route('problems.show', $problem)->with('status', "Problema {$problem->number} registrado.");
    }

    public function show(Problem $problem): View
    {
        $problem->load(['assignee', 'creator', 'tickets.requester', 'tickets.assignee', 'changes']);

        return view('problems.show', compact('problem'));
    }

    public function edit(Problem $problem): View
    {
        return $this->form($problem);
    }

    /**
     * Salva. Se passou a "resolvido" e a caixa estiver marcada, responde e resolve os chamados
     * vinculados que ainda estão abertos (cada solicitante recebe a solução por e-mail).
     */
    public function update(Request $request, Problem $problem): RedirectResponse
    {
        $data = $this->validated($request);
        $user = $request->user();
        $resolving = $data['status'] === 'resolvido' && ! $problem->isResolved();

        $problem->fill($data);
        $problem->resolved_at = $data['status'] === 'resolvido' ? ($problem->resolved_at ?? now()) : null;
        $problem->save();

        $closed = 0;
        if ($resolving && $request->boolean('resolve_tickets')) {
            $message = "Este chamado fazia parte de um problema maior que já foi resolvido pela TI: {$problem->title}."
                .($problem->solution ? "\n\nO que foi feito: {$problem->solution}" : '')
                ."\n\nSe ainda estiver com o problema, é só responder.";

            foreach ($problem->tickets()->active()->get() as $ticket) {
                $this->replies->reply($ticket, $user, $message, newStatus: TicketStatus::Resolvido);
                $closed++;
            }
        }

        return redirect()->route('problems.show', $problem)->with('status', $closed
            ? "Problema resolvido e {$closed} chamado(s) vinculado(s) respondido(s) como resolvidos."
            : 'Problema atualizado.');
    }

    /** Vincula um chamado pelo número. */
    public function attachTicket(Request $request, Problem $problem): RedirectResponse
    {
        $request->validate(['ticket' => ['required', 'string', 'max:20']], [], ['ticket' => 'chamado']);
        $ticket = Ticket::findByNumber($request->input('ticket'));

        if (! $ticket) {
            return back()->withErrors(['ticket' => 'Chamado não encontrado.'])->withInput();
        }

        if ($ticket->problem_id !== $problem->id) {
            $ticket->update(['problem_id' => $problem->id]);
            $ticket->logEvent($request->user(), "Vinculado ao problema {$problem->number}: {$problem->title}");
        }

        return back()->with('status', "Chamado {$ticket->number} vinculado.");
    }

    public function detachTicket(Request $request, Problem $problem, Ticket $ticket): RedirectResponse
    {
        abort_unless($ticket->problem_id === $problem->id, 404);

        $ticket->update(['problem_id' => null]);
        $ticket->logEvent($request->user(), "Desvinculado do problema {$problem->number}");

        return back()->with('status', "Chamado {$ticket->number} desvinculado.");
    }

    private function form(Problem $problem, ?Ticket $from = null): View
    {
        return view('problems.form', [
            'problem' => $problem,
            'from' => $from,
            'staff' => User::staff()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:10000'],
            'status' => ['required', Rule::in(array_keys(Problem::STATUSES))],
            'root_cause' => ['nullable', 'string', 'max:10000'],
            'workaround' => ['nullable', 'string', 'max:10000'],
            'solution' => ['nullable', 'string', 'max:10000', 'required_if:status,resolvido'],
            'assignee_id' => ['nullable', Rule::in(User::staff()->pluck('id')->all())],
        ], ['solution.required_if' => 'Descreva a solução para marcar como resolvido.']);
    }
}
