<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\Employee;
use App\Models\OneOnOne;
use App\Models\OneOnOneItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Conversas individuais (1:1). O gestor vê as dele; a diretoria vê todas. */
class OneOnOneController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $team = OneOnOne::teamOf($user);
        abort_if($team->isEmpty() && ! $user->hasPermission(Permission::Executive), 403);

        $last = OneOnOne::where('manager_id', $user->id)->selectRaw('employee_id, max(held_on) as last_on, max(next_on) as next_on')
            ->groupBy('employee_id')->get()->keyBy('employee_id');
        $open = OneOnOneItem::whereNull('done_at')->whereHas('conversation', fn ($q) => $q->where('manager_id', $user->id))
            ->with('conversation:id,employee_id')->get()->groupBy(fn ($i) => $i->conversation->employee_id);

        return view('one-on-ones.index', [
            'team' => $team,
            'last' => $last,
            'open' => $open,
            'recent' => OneOnOne::visibleTo($user)->with(['employee:id,name', 'manager:id,name'])->latest('held_on')->limit(15)->get(),
            'seesAll' => $user->hasPermission(Permission::Executive),
        ]);
    }

    /** Histórico com uma pessoa + formulário de nova conversa. */
    public function person(Request $request, Employee $employee): View
    {
        $user = $request->user();
        $inTeam = OneOnOne::teamOf($user)->contains('id', $employee->id);
        abort_unless($inTeam || $user->hasPermission(Permission::Executive), 403);

        return view('one-on-ones.person', [
            'employee' => $employee->load('sector:id,name'),
            'conversations' => OneOnOne::visibleTo($user)->where('employee_id', $employee->id)->with(['items', 'manager:id,name'])->latest('held_on')->get(),
            'canRecord' => $inTeam,
        ]);
    }

    public function store(Request $request, Employee $employee): RedirectResponse
    {
        $user = $request->user();
        abort_unless(OneOnOne::teamOf($user)->contains('id', $employee->id), 403);

        $request->merge(['items' => collect($request->input('items', []))->filter(fn ($i) => filled($i['title'] ?? null))->values()->all()]);
        $data = $request->validate([
            'held_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:20000'],
            'next_on' => ['nullable', 'date_format:Y-m-d', 'after:held_on'],
            'items' => ['nullable', 'array', 'max:20'],
            'items.*.title' => ['required', 'string', 'max:255'],
            'items.*.owner' => ['required', 'in:gestor,colaborador'],
            'items.*.due_date' => ['nullable', 'date_format:Y-m-d'],
        ], [], ['held_on' => 'data', 'next_on' => 'próxima conversa', 'items.*.title' => 'combinado']);

        DB::transaction(function () use ($data, $employee, $user) {
            $conversation = OneOnOne::create([
                'manager_id' => $user->id, 'employee_id' => $employee->id,
                'held_on' => $data['held_on'], 'notes' => $data['notes'] ?? null, 'next_on' => $data['next_on'] ?? null,
            ]);
            foreach ($data['items'] ?? [] as $item) {
                $conversation->items()->create($item);
            }
        });

        return redirect()->route('one-on-ones.person', $employee)->with('status', 'Conversa registrada.');
    }

    public function toggleItem(Request $request, OneOnOneItem $item): RedirectResponse
    {
        abort_unless($item->conversation->manager_id === $request->user()->id, 403);
        $item->update(['done_at' => $item->done_at ? null : now()]);

        return back();
    }
}
