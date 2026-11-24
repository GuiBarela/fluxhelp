<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\Absence;
use App\Models\Employee;
use App\Models\Sector;
use App\Support\AbsenceCalendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Férias e ausências. Quem consulta funcionários vê o calendário (sem o motivo, salvo férias);
 * quem tem "ausencias" lança e edita; a diretoria vê tudo.
 */
class AbsenceController extends Controller
{
    private function manages(Request $request): bool
    {
        return $request->user()->hasPermission(Permission::Absences);
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->hasPermission(Permission::EmployeesView) || $user->hasPermission(Permission::Executive), 403);

        $month = now()->startOfMonth();
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $request->input('mes'))) {
            $month = Carbon::createFromFormat('Y-m-d', $request->input('mes').'-01')->startOfDay();
        }
        $from = $month->copy();
        $to = $month->copy()->endOfMonth()->startOfDay();

        $absences = Absence::between($from, $to)->with('employee.sector:id,name')
            ->when($request->integer('setor'), fn ($q, $id) => $q->whereHas('employee', fn ($e) => $e->where('sector_id', $id)))
            ->orderBy('starts_on')->get();

        $rows = $absences->groupBy('employee_id')->map(fn ($items) => ['employee' => $items->first()->employee, 'items' => $items])
            ->sortBy(fn ($r) => ($r['employee']->sector?->name ?? 'zzz').'|'.$r['employee']->name)
            ->groupBy(fn ($r) => $r['employee']->sector?->name ?? 'Sem setor');

        return view('absences.index', [
            'month' => $month,
            'days' => collect(range(0, $to->day - 1))->map(fn ($i) => $from->copy()->addDays($i)),
            'rows' => $rows,
            'today' => Absence::between(today(), today())->with('employee:id,name,sector_id', 'employee.sector:id,name')->get(),
            'conflicts' => AbsenceCalendar::conflicts($from, $to),
            'manages' => $this->manages($request),
            'sectors' => Sector::orderBy('name')->get(['id', 'name']),
            'list' => $this->manages($request) || Absence::seesReason($user) ? $absences : collect(),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($this->manages($request), 403);

        return $this->form(new Absence(['starts_on' => today(), 'ends_on' => today()->addDays(29), 'employee_id' => $request->integer('funcionario') ?: null]));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->manages($request), 403);
        $absence = Absence::create($this->validated($request) + ['created_by' => $request->user()->id]);

        return $this->saved($absence, 'Ausência registrada');
    }

    public function edit(Request $request, Absence $absence): View
    {
        abort_unless($this->manages($request), 403);

        return $this->form($absence);
    }

    public function update(Request $request, Absence $absence): RedirectResponse
    {
        abort_unless($this->manages($request), 403);
        $absence->update($this->validated($request));

        return $this->saved($absence, 'Ausência atualizada');
    }

    public function destroy(Request $request, Absence $absence): RedirectResponse
    {
        abort_unless($this->manages($request), 403);
        $absence->delete();

        return redirect()->route('absences.index', ['mes' => $absence->starts_on->format('Y-m')])->with('status', 'Ausência excluída.');
    }

    /** Salva e avisa (sem impedir) se o setor fica com muita gente fora ao mesmo tempo. */
    private function saved(Absence $absence, string $message): RedirectResponse
    {
        $absence->load('employee.sector');
        $conflicts = AbsenceCalendar::conflicts($absence->starts_on, $absence->ends_on, $absence->employee->sector_id);

        $redirect = redirect()->route('absences.index', ['mes' => $absence->starts_on->format('Y-m')])
            ->with('status', "{$message}: {$absence->employee->name}, {$absence->periodLabel()} ({$absence->days()} dia(s)).");

        if ($conflicts->isNotEmpty()) {
            $c = $conflicts->first();
            $redirect->with('warning', "Atenção: no setor {$c['sector']}, {$c['out']} de {$c['size']} pessoas estarão fora ao mesmo tempo ({$c['from']->format('d/m')} a {$c['to']->format('d/m')}): {$c['names']}.");
        }

        return $redirect;
    }

    private function form(Absence $absence): View
    {
        return view('absences.form', [
            'absence' => $absence,
            'employees' => Employee::active()->with('sector:id,name')->orderBy('name')->get(['id', 'name', 'sector_id']),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'employee_id' => ['required', 'exists:employees,id'],
            'type' => ['required', Rule::in(array_keys(Absence::TYPES))],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], ['ends_on.after_or_equal' => 'A volta precisa ser no mesmo dia ou depois da saída.'], [
            'employee_id' => 'funcionário', 'type' => 'tipo', 'starts_on' => 'início', 'ends_on' => 'fim', 'notes' => 'observação',
        ]);
    }
}
