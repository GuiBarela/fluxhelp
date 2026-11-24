<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\Goal;
use App\Models\GoalValue;
use App\Models\Sector;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Metas por setor: a diretoria ("diretoria") cadastra as metas e vê todas; o responsável
 * de cada meta lança o realizado do mês.
 */
class GoalController extends Controller
{
    private function manages(Request $request): bool
    {
        return $request->user()->hasPermission(Permission::Executive);
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $manages = $this->manages($request);
        abort_unless($manages || Goal::where('responsible_id', $user->id)->exists(), 403);

        $month = $this->month($request);
        $history = collect(range(5, 0))->map(fn ($i) => $month->copy()->subMonthsNoOverflow($i));

        $goals = Goal::visibleTo($user)->active()
            ->with(['sector:id,name', 'responsible:id,name', 'values' => fn ($q) => $q->whereDate('month', '>=', $history->first()->toDateString())->whereDate('month', '<=', $month->toDateString())])
            ->orderBy('sector_id')->orderBy('name')->get();

        $situations = $goals->map(fn (Goal $g) => $g->situationFor($month))->countBy();

        return view('goals.index', [
            'month' => $month,
            'history' => $history,
            'goals' => $goals->groupBy(fn (Goal $g) => $g->sector?->name ?? 'Empresa toda'),
            'situations' => $situations,
            'total' => $goals->count(),
            'manages' => $manages,
            'inactive' => $manages ? Goal::where('active', false)->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    /** values[goal_id][actual|target|note] do mês. */
    public function saveValues(Request $request): RedirectResponse
    {
        $user = $request->user();
        $month = $this->month($request);
        $data = $request->validate([
            'values' => ['array'],
            'values.*.actual' => ['nullable', 'numeric', 'min:-9999999999', 'max:9999999999'],
            'values.*.target' => ['nullable', 'numeric', 'min:-9999999999', 'max:9999999999'],
            'values.*.note' => ['nullable', 'string', 'max:500'],
        ], [], ['values.*.actual' => 'realizado', 'values.*.target' => 'meta']);

        $goals = Goal::whereIn('id', array_keys($data['values'] ?? []))->get()->keyBy('id');
        $saved = 0;
        foreach ($data['values'] ?? [] as $goalId => $row) {
            $goal = $goals->get($goalId);
            if (! $goal || ! $goal->canRecord($user)) {
                continue;
            }

            $value = GoalValue::where('goal_id', $goal->id)->whereDate('month', $month->toDateString())->first()
                ?? new GoalValue(['goal_id' => $goal->id, 'month' => $month->toDateString()]);
            $attrs = ['actual' => $row['actual'] ?? null, 'note' => $row['note'] ?? null];
            if ($this->manages($request)) {
                $attrs['target'] = $row['target'] ?? null; // só a diretoria ajusta a meta do mês
            }
            $value->fill($attrs);
            $empty = collect($attrs)->every(fn ($v) => $v === null || $v === '');

            if ($value->exists ? $value->isDirty() : ! $empty) {
                $value->updated_by = $user->id;
                $value->save();
                $saved++;
            }
        }

        return redirect()->route('goals.index', ['mes' => $month->format('Y-m')])
            ->with('status', $saved ? "Valores de {$month->translatedFormat('F/Y')} salvos ({$saved} meta(s))." : 'Nenhuma alteração para salvar.');
    }

    public function create(Request $request): View
    {
        abort_unless($this->manages($request), 403);

        return $this->form(new Goal);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->manages($request), 403);
        $goal = Goal::create($this->validated($request) + ['created_by' => $request->user()->id]);

        return redirect()->route('goals.index')->with('status', "Meta “{$goal->name}” criada.");
    }

    public function edit(Request $request, Goal $goal): View
    {
        abort_unless($this->manages($request), 403);

        return $this->form($goal);
    }

    public function update(Request $request, Goal $goal): RedirectResponse
    {
        abort_unless($this->manages($request), 403);
        $goal->update($this->validated($request) + ['active' => $request->boolean('active')]);

        return redirect()->route('goals.index')->with('status', "Meta “{$goal->name}” atualizada.");
    }

    public function destroy(Request $request, Goal $goal): RedirectResponse
    {
        abort_unless($this->manages($request), 403);
        $goal->delete();

        return redirect()->route('goals.index')->with('status', "Meta “{$goal->name}” excluída com o histórico.");
    }

    private function form(Goal $goal): View
    {
        return view('goals.form', [
            'goal' => $goal,
            'sectors' => Sector::orderBy('name')->get(['id', 'name']),
            'people' => User::where('active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sector_id' => ['nullable', 'exists:sectors,id'],
            'unit' => ['required', Rule::in(array_keys(Goal::UNITS))],
            'direction' => ['required', Rule::in(array_keys(Goal::DIRECTIONS))],
            'target' => ['nullable', 'numeric', 'min:-9999999999', 'max:9999999999'],
            'responsible_id' => ['nullable', 'exists:users,id'],
        ], [], ['name' => 'nome', 'unit' => 'unidade', 'direction' => 'sentido', 'target' => 'meta mensal', 'responsible_id' => 'responsável']);
    }

    private function month(Request $request): Carbon
    {
        $month = now()->startOfMonth();
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $request->input('mes'))) {
            $chosen = Carbon::createFromFormat('Y-m-d', $request->input('mes').'-01')->startOfDay();
            if ($chosen->lte($month->copy()->addYear()) && $chosen->year >= 2020) {
                $month = $chosen;
            }
        }

        return $month;
    }
}
