<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\Sector;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Projetos e iniciativas: quem tem "projetos" cria e vê todos; o responsável atualiza o seu. */
class ProjectController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(Project::seesAll($user) || Project::visibleTo($user)->exists(), 403);
        $projects = Project::visibleTo($user)->with(['owner:id,name', 'sector:id,name', 'milestones'])
            ->when($request->input('situacao', 'abertos') === 'abertos', fn ($q) => $q->open())
            ->when(isset(Project::STATUSES[$request->input('situacao')]), fn ($q) => $q->where('status', $request->input('situacao')))
            ->when($request->integer('setor'), fn ($q, $id) => $q->where('sector_id', $id))
            ->orderByRaw('CASE WHEN due_on IS NULL THEN 1 ELSE 0 END')->orderBy('due_on')->get();

        return view('projects.index', [
            'projects' => $projects,
            'health' => $projects->filter->isOpen()->countBy(fn (Project $p) => $p->effectiveHealth()),
            'manages' => $user->hasPermission(Permission::Projects),
            'sectors' => Sector::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->hasPermission(Permission::Projects), 403);

        return $this->form(new Project(['owner_id' => $request->user()->id, 'starts_on' => today()]));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasPermission(Permission::Projects), 403);
        [$data, $milestones] = $this->validated($request);

        $project = DB::transaction(function () use ($data, $milestones, $request) {
            $project = Project::create($data + ['created_by' => $request->user()->id]);
            $this->syncMilestones($project, $milestones);

            return $project;
        });

        return redirect()->route('projects.show', $project)->with('status', 'Projeto criado.');
    }

    public function show(Request $request, Project $project): View
    {
        abort_unless(Project::visibleTo($request->user())->whereKey($project->id)->exists(), 403);

        return view('projects.show', [
            'project' => $project->load(['owner:id,name', 'sector:id,name', 'milestones.responsible:id,name', 'updates.user:id,name']),
            'canEdit' => $project->canEdit($request->user()),
        ]);
    }

    public function edit(Request $request, Project $project): View
    {
        abort_unless($project->canEdit($request->user()), 403);

        return $this->form($project->load('milestones'));
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        abort_unless($project->canEdit($request->user()), 403);
        [$data, $milestones] = $this->validated($request);

        DB::transaction(function () use ($project, $data, $milestones) {
            $project->update($data);
            $this->syncMilestones($project, $milestones);
        });

        return redirect()->route('projects.show', $project)->with('status', 'Projeto atualizado.');
    }

    /** Atualização de andamento (e situação do momento). */
    public function progress(Request $request, Project $project): RedirectResponse
    {
        abort_unless($project->canEdit($request->user()), 403);
        $data = $request->validate([
            'note' => ['required', 'string', 'max:5000'],
            'health' => ['required', Rule::in(array_keys(Project::HEALTH))],
        ], [], ['note' => 'andamento', 'health' => 'situação']);

        $project->update(['health' => $data['health']]);
        $project->updates()->create($data + ['user_id' => $request->user()->id, 'created_at' => now()]);

        return back()->with('status', 'Andamento registrado.');
    }

    /** Marcar marco como feito / desfazer: responsável do marco ou do projeto. */
    public function toggleMilestone(Request $request, ProjectMilestone $milestone): RedirectResponse
    {
        $user = $request->user();
        abort_unless($milestone->responsible_id === $user->id || $milestone->project->canEdit($user), 403);
        $milestone->update(['done_at' => $milestone->done_at ? null : now()]);
        if ($milestone->done_at) {
            $milestone->project->updates()->create(['user_id' => $user->id, 'note' => "Marco concluído: {$milestone->title}", 'created_at' => now()]);
        }

        return back();
    }

    private function form(Project $project): View
    {
        return view('projects.form', [
            'project' => $project,
            'people' => User::where('active', true)->orderBy('name')->get(['id', 'name']),
            'sectors' => Sector::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** @return array{0: array<string, mixed>, 1: list<array<string, mixed>>} */
    private function validated(Request $request): array
    {
        $request->merge(['milestones' => collect($request->input('milestones', []))->filter(fn ($m) => filled($m['title'] ?? null))->values()->all()]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'owner_id' => ['nullable', 'exists:users,id'],
            'sector_id' => ['nullable', 'exists:sectors,id'],
            'status' => ['required', Rule::in(array_keys(Project::STATUSES))],
            'health' => ['required', Rule::in(array_keys(Project::HEALTH))],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
            'budget' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'milestones' => ['nullable', 'array', 'max:50'],
            'milestones.*.id' => ['nullable', 'integer'],
            'milestones.*.title' => ['required', 'string', 'max:255'],
            'milestones.*.responsible_id' => ['nullable', 'exists:users,id'],
            'milestones.*.due_on' => ['nullable', 'date_format:Y-m-d'],
        ], [], ['name' => 'nome', 'due_on' => 'prazo', 'milestones.*.title' => 'marco']);

        $milestones = $data['milestones'] ?? [];
        unset($data['milestones']);

        return [$data, $milestones];
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function syncMilestones(Project $project, array $rows): void
    {
        $existing = $project->milestones()->get()->keyBy('id');
        $keep = [];
        foreach (array_values($rows) as $i => $row) {
            $attrs = ['title' => trim($row['title']), 'responsible_id' => $row['responsible_id'] ?? null, 'due_on' => $row['due_on'] ?? null, 'position' => $i];
            $m = isset($row['id']) ? $existing->get((int) $row['id']) : null;
            if ($m) {
                $m->update($attrs);
            } else {
                $m = $project->milestones()->create($attrs);
            }
            $keep[] = $m->id;
        }
        $project->milestones()->whereNotIn('id', $keep)->delete();
    }
}
