<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\ActionItem;
use App\Models\Meeting;
use App\Models\User;
use App\Notifications\ActionItemNotification;
use App\Notifications\MeetingMinutesNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\View\View;

/**
 * Reuniões e decisões. Quem tem "reunioes" registra e vê tudo; quem participou ou recebeu tarefa
 * vê as suas e marca as próprias tarefas como concluídas.
 */
class MeetingController extends Controller
{
    private function manages(Request $request): bool
    {
        return $request->user()->hasPermission(Permission::Meetings);
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $manages = $this->manages($request);
        $tab = $request->input('aba') === 'tarefas' ? 'tarefas' : 'reunioes';

        $meetings = Meeting::visibleTo($user)
            ->withCount(['tasks', 'tasks as open_tasks_count' => fn ($q) => $q->pending(), 'tasks as overdue_tasks_count' => fn ($q) => $q->overdue()])
            ->when($request->input('q'), fn ($q, $t) => $q->where(fn ($w) => $w->whereContains('title', $t)->orWhereContains('decisions', $t)->orWhereContains('minutes', $t)))
            ->latest('held_at')->paginate(20, ['*'], 'pagina')->withQueryString();

        $tasks = ActionItem::query()->with(['responsible:id,name', 'meeting:id,title,held_at'])
            ->when(! $manages || $request->input('de') === 'mim', fn ($q) => $q->where('responsible_id', $user->id))
            ->when($request->integer('responsavel') && $manages, fn ($q) => $q->where('responsible_id', $request->integer('responsavel')))
            ->when($request->input('situacao', 'pendentes') === 'pendentes', fn ($q) => $q->pending())
            ->when($request->input('situacao') === 'atrasadas', fn ($q) => $q->overdue())
            ->when($request->input('situacao') === 'concluidas', fn ($q) => $q->where('status', 'concluida'))
            ->orderByRaw("CASE WHEN status = 'pendente' THEN 0 ELSE 1 END")
            ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')->orderBy('due_date')
            ->limit(200)->get();

        return view('meetings.index', [
            'tab' => $tab,
            'meetings' => $meetings,
            'tasks' => $tasks,
            'manages' => $manages,
            'people' => $manages ? User::where('active', true)->orderBy('name')->get(['id', 'name']) : collect(),
            'myOpen' => ActionItem::pending()->where('responsible_id', $user->id)->count(),
            'overdueAll' => $manages ? ActionItem::overdue()->count() : null,
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($this->manages($request), 403);

        return $this->form(new Meeting(['held_at' => now()->setMinute(0)->setSecond(0)]));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->manages($request), 403);
        [$data, $participants, $tasks] = $this->validated($request);

        $meeting = DB::transaction(function () use ($data, $participants, $tasks, $request) {
            $meeting = Meeting::create($data + ['created_by' => $request->user()->id]);
            $meeting->participants()->sync($participants);
            $this->syncTasks($meeting, $tasks, $request->user());

            return $meeting;
        });

        $this->afterSave($meeting, $request);

        return redirect()->route('meetings.show', $meeting)->with('status', 'Reunião registrada.'.($meeting->tasks()->count() ? ' Os responsáveis pelas tarefas foram avisados.' : ''));
    }

    public function show(Request $request, Meeting $meeting): View
    {
        abort_unless(Meeting::visibleTo($request->user())->whereKey($meeting->id)->exists(), 403);

        return view('meetings.show', [
            'meeting' => $meeting->load(['participants:id,name', 'tasks.responsible:id,name', 'creator:id,name']),
            'manages' => $this->manages($request),
        ]);
    }

    public function edit(Request $request, Meeting $meeting): View
    {
        abort_unless($this->manages($request), 403);

        return $this->form($meeting->load(['participants:id', 'tasks']));
    }

    public function update(Request $request, Meeting $meeting): RedirectResponse
    {
        abort_unless($this->manages($request), 403);
        [$data, $participants, $tasks] = $this->validated($request);

        DB::transaction(function () use ($meeting, $data, $participants, $tasks, $request) {
            $meeting->update($data);
            $meeting->participants()->sync($participants);
            $this->syncTasks($meeting, $tasks, $request->user());
        });

        $this->afterSave($meeting, $request);

        return redirect()->route('meetings.show', $meeting)->with('status', 'Reunião atualizada.');
    }

    public function destroy(Request $request, Meeting $meeting): RedirectResponse
    {
        abort_unless($this->manages($request), 403);
        $meeting->delete();

        return redirect()->route('meetings.index')->with('status', "Reunião “{$meeting->title}” excluída (com as tarefas dela).");
    }

    /** Responsável (ou quem cuida das reuniões) conclui, cancela ou reabre uma tarefa. */
    public function updateTask(Request $request, ActionItem $task): RedirectResponse
    {
        $user = $request->user();
        abort_unless($task->canBeUpdatedBy($user), 403);
        $data = $request->validate([
            'status' => ['required', 'in:concluida,pendente,cancelada'],
            'done_note' => ['nullable', 'string', 'max:2000'],
        ]);
        abort_if($data['status'] === 'cancelada' && ! $user->hasPermission(Permission::Meetings), 403);

        $task->update([
            'status' => $data['status'],
            'done_at' => $data['status'] === 'pendente' ? null : now(),
            'done_note' => $data['status'] === 'pendente' ? null : ($data['done_note'] ?? null),
        ]);

        // Quem registrou a reunião fica sabendo da conclusão.
        $owner = $task->creator ?? $task->meeting?->creator;
        if ($data['status'] === 'concluida' && $owner && $owner->active && $owner->id !== $user->id) {
            $owner->notify(new ActionItemNotification(collect([$task->load('meeting')]), 'concluida', $user->name));
        }

        return back()->with('status', match ($data['status']) {
            'concluida' => "Tarefa “{$task->title}” concluída.",
            'cancelada' => "Tarefa “{$task->title}” cancelada.",
            default => "Tarefa “{$task->title}” reaberta.",
        });
    }

    // ---- Auxiliares ---------------------------------------------------------

    private function form(Meeting $meeting): View
    {
        return view('meetings.form', [
            'meeting' => $meeting,
            'people' => User::where('active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** @return array{0: array<string, mixed>, 1: list<int>, 2: list<array<string, mixed>>} */
    private function validated(Request $request): array
    {
        $request->merge(['tasks' => collect($request->input('tasks', []))
            ->filter(fn ($t) => is_array($t) && filled($t['title'] ?? null))->values()->all()]);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'held_at' => ['required', 'date'],
            'location' => ['nullable', 'string', 'max:255'],
            'agenda' => ['nullable', 'string', 'max:20000'],
            'minutes' => ['nullable', 'string', 'max:50000'],
            'decisions' => ['nullable', 'string', 'max:20000'],
            'participants' => ['nullable', 'array'],
            'participants.*' => ['integer', 'exists:users,id'],
            'tasks' => ['nullable', 'array', 'max:50'],
            'tasks.*.id' => ['nullable', 'integer'],
            'tasks.*.title' => ['required', 'string', 'max:255'],
            'tasks.*.responsible_id' => ['nullable', 'integer', 'exists:users,id'],
            'tasks.*.due_date' => ['nullable', 'date_format:Y-m-d'],
            'tasks.*.details' => ['nullable', 'string', 'max:5000'],
            'send_minutes' => ['nullable', 'boolean'],
        ], [], [
            'title' => 'assunto', 'held_at' => 'data', 'tasks.*.title' => 'tarefa', 'tasks.*.responsible_id' => 'responsável', 'tasks.*.due_date' => 'prazo',
        ]);

        $participants = array_values(array_unique(array_map('intval', $data['participants'] ?? [])));
        $tasks = $data['tasks'] ?? [];
        unset($data['participants'], $data['tasks'], $data['send_minutes']);

        return [$data, $participants, $tasks];
    }

    /**
     * Grava as tarefas da tela (as que sumiram da lista são excluídas) e guarda quem ganhou tarefa nova.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function syncTasks(Meeting $meeting, array $rows, User $user): void
    {
        $existing = $meeting->tasks()->get()->keyBy('id');
        $keep = [];
        $this->assigned = [];

        foreach ($rows as $row) {
            $attrs = [
                'title' => trim($row['title']),
                'responsible_id' => $row['responsible_id'] ?? null,
                'due_date' => $row['due_date'] ?? null,
                'details' => $row['details'] ?? null,
            ];
            $task = isset($row['id']) ? $existing->get((int) $row['id']) : null;

            if ($task) {
                $changedOwner = (int) $task->responsible_id !== (int) $attrs['responsible_id'];
                $task->update($attrs);
                if ($changedOwner && $task->isPending()) {
                    $this->assigned[] = $task;
                }
            } else {
                $task = $meeting->tasks()->create($attrs + ['created_by' => $user->id]);
                $this->assigned[] = $task;
            }
            $keep[] = $task->id;
        }

        $meeting->tasks()->whereNotIn('id', $keep)->delete();
    }

    /** @var list<ActionItem> tarefas que ganharam responsável nesta gravação */
    private array $assigned = [];

    private function afterSave(Meeting $meeting, Request $request): void
    {
        $actor = $request->user();

        collect($this->assigned)->filter(fn (ActionItem $t) => $t->responsible_id && $t->responsible_id !== $actor->id)
            ->groupBy('responsible_id')
            ->each(function ($items) use ($actor) {
                $responsible = User::find($items->first()->responsible_id);
                if ($responsible?->active) {
                    $responsible->notify(new ActionItemNotification($items->values(), 'nova', $actor->name));
                }
            });

        if ($request->boolean('send_minutes')) {
            $to = $meeting->participants()->where('active', true)->where('users.id', '!=', $actor->id)->get();
            if ($to->isNotEmpty()) {
                Notification::send($to, new MeetingMinutesNotification($meeting));
            }
        }
    }
}
