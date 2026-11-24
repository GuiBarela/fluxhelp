<?php

namespace App\Http\Controllers;

use App\Models\ChangeRequest;
use App\Models\ItService;
use App\Models\Problem;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Mudanças planejadas (ITSM): registrar antes de mexer, com risco, impacto e plano de volta;
 * um administrador aprova; a TI executa e registra o resultado. Pode publicar um aviso de
 * manutenção no topo do painel para a janela marcada.
 */
class ChangeRequestController extends Controller
{
    public function index(): View
    {
        return view('changes.index', [
            'pending' => ChangeRequest::pending()->with(['assignee', 'approvedBy'])->orderBy('scheduled_start')->get(),
            'finished' => ChangeRequest::query()->whereNotIn('status', ['planejada', 'aprovada', 'em_execucao'])
                ->with('assignee')->latest('scheduled_start')->limit(30)->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $start = now()->addDay()->setTime(8, 0);

        return $this->form(new ChangeRequest([
            'problem_id' => Problem::find($request->integer('problema'))?->id,
            'scheduled_start' => $start,
            'scheduled_end' => $start->copy()->addHours(2),
            'assignee_id' => $request->user()->id,
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $change = ChangeRequest::create($this->validated($request) + ['created_by' => $request->user()->id]);
        $change->services()->sync($this->serviceIds($request));

        return redirect()->route('changes.show', $change)
            ->with('status', "Mudança {$change->number} registrada. Agora ela precisa da aprovação de um administrador.");
    }

    public function show(ChangeRequest $change): View
    {
        $change->load(['assignee', 'creator', 'approvedBy', 'problem', 'notices', 'services']);

        return view('changes.show', compact('change'));
    }

    public function edit(ChangeRequest $change): View|RedirectResponse
    {
        if ($change->isFinished()) {
            return redirect()->route('changes.show', $change)->with('error', 'Mudança encerrada não pode ser editada.');
        }

        return $this->form($change);
    }

    public function update(Request $request, ChangeRequest $change): RedirectResponse
    {
        abort_if($change->isFinished(), 403);

        $data = $this->validated($request);
        $change->fill($data);

        // Mexeu no que foi aprovado (janela, risco, descrição...): volta para aprovação.
        $reapprove = $change->status === 'aprovada' && $change->isDirty(['scheduled_start', 'scheduled_end', 'risk', 'description', 'rollback_plan']);
        if ($reapprove) {
            $change->forceFill(['status' => 'planejada', 'approved_by' => null, 'approved_at' => null]);
        }
        $change->save();
        $change->services()->sync($this->serviceIds($request));

        return redirect()->route('changes.show', $change)->with('status', $reapprove
            ? 'Mudança atualizada. Como a janela ou o plano mudaram, ela voltou para aprovação.'
            : 'Mudança atualizada.');
    }

    /** Botões de andamento: aprovar (só administrador), iniciar, concluir, falhou, cancelar. */
    public function transition(Request $request, ChangeRequest $change): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(ChangeRequest::STATUSES))],
            'result_notes' => ['nullable', 'string', 'max:5000'],
        ]);
        $user = $request->user();
        $to = $data['status'];

        if (! $change->canMoveTo($to)) {
            return back()->with('error', "Não dá para passar de “{$change->statusLabel()}” para “".ChangeRequest::STATUSES[$to].'”.');
        }
        abort_if($to === 'aprovada' && ! $user->isAdmin(), 403, 'Só um administrador aprova mudanças.');

        $change->status = $to;
        if ($to === 'aprovada') {
            $change->approved_by = $user->id;
            $change->approved_at = now();
        }
        if (in_array($to, ['concluida', 'falhou', 'cancelada'], true)) {
            $change->finished_at = now();
            $change->result_notes = $data['result_notes'] ?? $change->result_notes;
            // Encerrou: tira do ar o aviso de manutenção dela.
            $change->notices()->whereNull('resolved_at')->update(['resolved_at' => now()]);
        }
        $change->save();

        return back()->with('status', "Mudança {$change->number}: {$change->statusLabel()}.");
    }

    /** Publica (ou atualiza) o aviso de manutenção no topo do painel para a janela da mudança. */
    public function announce(Request $request, ChangeRequest $change): RedirectResponse
    {
        abort_if($change->isFinished(), 403);

        $services = $change->services()->pluck('name');

        $change->notices()->updateOrCreate(['resolved_at' => null], [
            'title' => "Manutenção programada: {$change->title}",
            'message' => trim(($services->isNotEmpty() ? 'Afeta: '.$services->join(', ').'. ' : '')
                .($change->impact ?: 'Alguns serviços podem ficar indisponíveis durante a janela.')),
            'level' => 'manutencao',
            // Aparece um dia antes para todo mundo se programar, e some no fim da janela.
            'starts_at' => $change->scheduled_start->copy()->subDay(),
            'ends_at' => $change->scheduled_end,
            'created_by' => $request->user()->id,
        ]);

        return back()->with('status', 'Aviso de manutenção publicado: aparece no topo do painel a partir de 24 horas antes da janela.');
    }

    private function form(ChangeRequest $change): View
    {
        return view('changes.form', [
            'change' => $change,
            'staff' => User::staff()->orderBy('name')->get(['id', 'name']),
            'problems' => Problem::query()->where(fn ($q) => $q->open()->orWhereKey($change->problem_id ?? 0))->orderByDesc('id')->get(['id', 'title']),
            'services' => ItService::orderBy('name')->get(['id', 'name']),
            'selectedServices' => $change->exists ? $change->services()->pluck('it_services.id')->all() : [],
        ]);
    }

    /** Serviços afetados marcados no formulário. @return list<int> */
    private function serviceIds(Request $request): array
    {
        $request->validate(['services' => ['nullable', 'array'], 'services.*' => ['integer', 'exists:it_services,id']]);

        return array_map('intval', (array) $request->input('services', []));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:10000'],
            'risk' => ['required', Rule::in(array_keys(ChangeRequest::RISKS))],
            'impact' => ['nullable', 'string', 'max:5000'],
            'rollback_plan' => ['nullable', 'string', 'max:5000', 'required_if:risk,alto'],
            'scheduled_start' => ['required', 'date'],
            'scheduled_end' => ['nullable', 'date', 'after:scheduled_start'],
            'assignee_id' => ['nullable', Rule::in(User::staff()->pluck('id')->all())],
            'problem_id' => ['nullable', 'exists:problems,id'],
        ], [
            'rollback_plan.required_if' => 'Mudança de risco alto precisa de um plano para desfazer.',
            'scheduled_end.after' => 'O fim precisa ser depois do início.',
        ]);
    }
}
