<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Enums\TicketStatus;
use App\Models\Employee;
use App\Models\EmployeeProcess;
use App\Models\EmployeeProcessItem;
use App\Models\Sector;
use App\Services\EmployeeAnonymizer;
use App\Services\TicketOpener;
use App\Services\TicketReplyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Admissões e desligamentos: o RH (ou a TI) registra "entra fulano dia X" / "sai fulano dia Y";
 * o painel monta a checklist da TI e abre um chamado para a equipe acompanhar no prazo.
 */
class EmployeeProcessController extends Controller
{
    public function __construct(
        private TicketOpener $opener,
        private TicketReplyService $replies,
    ) {}

    /** RH (quem edita funcionários) e equipe de TI. */
    private function authorizeAccess(Request $request): void
    {
        $user = $request->user();
        abort_unless($user->isStaff() || $user->hasPermission(Permission::EmployeesManage), 403);
    }

    public function index(Request $request): View
    {
        $this->authorizeAccess($request);

        return view('employee-processes.index', [
            'open' => EmployeeProcess::open()->with(['items', 'sector', 'ticket'])->orderBy('effective_date')->get(),
            'closed' => EmployeeProcess::query()->where('status', '!=', 'aberto')->with(['items', 'sector'])->latest('updated_at')->limit(30)->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorizeAccess($request);
        $type = $request->input('tipo') === 'desligamento' ? 'desligamento' : 'admissao';

        return view('employee-processes.create', [
            'type' => $type,
            'employees' => Employee::active()->with('sector:id,name')->orderBy('name')->get(['id', 'name', 'sector_id', 'job_title']),
            'sectors' => Sector::orderBy('name')->get(['id', 'name']),
            'preselected' => $request->integer('funcionario') ?: null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeAccess($request);
        $user = $request->user();

        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(EmployeeProcess::TYPES))],
            'employee_id' => ['required_if:type,desligamento', 'nullable', 'exists:employees,id'],
            'person_name' => ['required_if:type,admissao', 'nullable', 'string', 'max:150'],
            'sector_id' => ['nullable', 'exists:sectors,id'],
            'job_title' => ['nullable', 'string', 'max:100'],
            'effective_date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], [
            'employee_id.required_if' => 'Escolha quem está saindo.',
            'person_name.required_if' => 'Informe o nome de quem está chegando.',
        ]);

        $employee = Employee::find($data['employee_id'] ?? null);
        if ($data['type'] === 'desligamento') {
            $data['person_name'] = $employee->name;
            $data['sector_id'] ??= $employee->sector_id;
            $data['job_title'] ??= $employee->job_title;
        }

        $process = DB::transaction(function () use ($data, $user) {
            $process = EmployeeProcess::create($data + ['created_by' => $user->id]);
            foreach ($process->defaultChecklist() as $i => $item) {
                $process->items()->create($item + ['sort' => $i]);
            }

            return $process;
        });

        // Chamado para a TI: entra na fila, conta no SLA e avisa a equipe.
        $date = $process->effective_date->format('d/m/Y');
        $ticket = $this->opener->open(
            requester: $user,
            attributes: [
                'title' => "{$process->typeLabel()}: {$process->person_name} ({$date})",
                'description' => ($process->isAdmission()
                    ? "{$process->person_name} começa em {$date}"
                    : "{$process->person_name} sai em {$date}")
                    .($process->sector ? " · setor {$process->sector->name}" : '')
                    .($process->job_title ? " · {$process->job_title}" : '')
                    .".\n\nChecklist da TI: ".route('employee-processes.show', $process)
                    ."\n\n".$process->items()->pluck('title')->map(fn ($t) => "- {$t}")->join("\n")
                    .($process->notes ? "\n\nObservações: {$process->notes}" : ''),
                'priority' => $process->effective_date->lte(today()->addDays(2)) ? 'alta' : 'media',
            ],
            event: "{$process->typeLabel()} registrada",
        );
        $process->update(['ticket_id' => $ticket->id]);

        return redirect()->route('employee-processes.show', $process)
            ->with('status', "{$process->typeLabel()} registrada. A TI recebeu o chamado {$ticket->number} com a checklist.");
    }

    public function show(Request $request, EmployeeProcess $process): View
    {
        $this->authorizeAccess($request);
        $process->load(['items.doneBy', 'employee.user', 'sector', 'ticket', 'creator', 'anonymizedBy']);

        return view('employee-processes.show', compact('process'));
    }

    /** Marca/desmarca um item. Com tudo marcado, conclui o processo e resolve o chamado. */
    public function toggle(Request $request, EmployeeProcess $process, EmployeeProcessItem $item): RedirectResponse
    {
        $this->authorizeAccess($request);
        abort_unless($item->employee_process_id === $process->id, 404);
        abort_if($process->status !== 'aberto', 403);

        $user = $request->user();
        $item->update($item->done_at ? ['done_at' => null, 'done_by' => null] : ['done_at' => now(), 'done_by' => $user->id]);

        if ($process->items()->whereNull('done_at')->doesntExist()) {
            $process->update(['status' => 'concluido', 'completed_at' => now()]);

            if ($process->ticket?->status->isActive() && $user->isStaff()) {
                $this->replies->reply($process->ticket, $user,
                    "Checklist de {$process->typeLabel()} de {$process->person_name} concluída.", newStatus: TicketStatus::Resolvido);
            }

            return back()->with('status', 'Checklist concluída! 🎉');
        }

        return back();
    }

    /** Acrescenta um item extra à checklist. */
    public function addItem(Request $request, EmployeeProcess $process): RedirectResponse
    {
        $this->authorizeAccess($request);
        abort_if($process->status !== 'aberto', 403);

        $data = $request->validate(['title' => ['required', 'string', 'max:255']]);
        $process->items()->create($data + ['sort' => (int) $process->items()->max('sort') + 1]);

        return back();
    }

    /** LGPD: anonimiza os dados pessoais de quem saiu (só administrador, depois de concluído). */
    public function anonymize(Request $request, EmployeeProcess $process, EmployeeAnonymizer $anonymizer): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        abort_unless($process->canBeAnonymized(), 403, 'Só desligamentos concluídos e ainda não anonimizados.');

        $request->validate(['confirmacao' => ['required', 'in:ANONIMIZAR']], ['confirmacao.*' => 'Digite ANONIMIZAR para confirmar.']);

        $anonymizer->anonymize($process, $request->user(), $request->boolean('conta'));

        return back()->with('status', 'Dados pessoais anonimizados. Os chamados e o histórico foram mantidos.');
    }

    public function cancel(Request $request, EmployeeProcess $process): RedirectResponse
    {
        $this->authorizeAccess($request);
        $process->update(['status' => 'cancelado', 'completed_at' => now()]);
        $process->ticket?->logEvent($request->user(), "{$process->typeLabel()} cancelada");

        return redirect()->route('employee-processes.index')->with('status', "{$process->typeLabel()} de {$process->person_name} cancelada.");
    }
}
