<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\Announcement;
use App\Models\Sector;
use App\Notifications\AnnouncementNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Comunicados: quem tem "comunicados" publica para todos ou para setores e acompanha quem leu;
 * cada pessoa vê os seus e confirma ("Li e estou ciente").
 */
class AnnouncementController extends Controller
{
    private function manages(Request $request): bool
    {
        return $request->user()->hasPermission(Permission::Announcements);
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $manages = $this->manages($request);

        $items = Announcement::query()
            ->when(! $manages, fn ($q) => $q->for($user))
            ->with(['sectors:id,name', 'creator:id,name'])
            ->withExists(['readers as read_by_me' => fn ($q) => $q->whereKey($user->id)])
            ->withCount('readers')
            ->latest('published_at')->latest('id')
            ->paginate(20);

        return view('announcements.index', ['items' => $items, 'manages' => $manages]);
    }

    public function create(Request $request): View
    {
        abort_unless($this->manages($request), 403);

        return $this->form(new Announcement);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->manages($request), 403);
        [$data, $sectors] = $this->validated($request);

        $announcement = Announcement::create($data + ['published_at' => now(), 'created_by' => $request->user()->id]);
        $announcement->sectors()->sync($data['audience'] === 'setores' ? $sectors : []);

        $to = $announcement->audienceQuery()->where('id', '!=', $request->user()->id)->get();
        if ($to->isNotEmpty()) {
            Notification::send($to, new AnnouncementNotification($announcement));
        }
        $announcement->markReadBy($request->user()); // quem publicou já leu

        return redirect()->route('announcements.show', $announcement)->with('status', "Comunicado publicado para {$to->count()} pessoa(s).");
    }

    public function show(Request $request, Announcement $announcement): View
    {
        $user = $request->user();
        $manages = $this->manages($request);
        abort_unless($manages || Announcement::for($user)->whereKey($announcement->id)->exists(), 403);

        $stats = null;
        if ($manages) {
            $audience = $announcement->audienceQuery()->with('sector:id,name')->orderBy('name')->get(['id', 'name', 'sector_id']);
            $reads = $announcement->readers()->pluck('announcement_reads.read_at', 'users.id');
            $stats = [
                'read' => $audience->filter(fn ($u) => $reads->has($u->id))->map(fn ($u) => [$u, $reads[$u->id]])->values(),
                'unread' => $audience->reject(fn ($u) => $reads->has($u->id))->values(),
                'total' => $audience->count(),
            ];
        }

        return view('announcements.show', [
            'announcement' => $announcement->load(['sectors:id,name', 'creator:id,name']),
            'readByMe' => $announcement->isReadBy($user),
            'manages' => $manages,
            'stats' => $stats,
        ]);
    }

    public function edit(Request $request, Announcement $announcement): View
    {
        abort_unless($this->manages($request), 403);

        return $this->form($announcement->load('sectors:id'));
    }

    /** Corrigir texto ou público (não avisa de novo; para isso há "Lembrar quem não leu"). */
    public function update(Request $request, Announcement $announcement): RedirectResponse
    {
        abort_unless($this->manages($request), 403);
        [$data, $sectors] = $this->validated($request);

        $announcement->update($data);
        $announcement->sectors()->sync($data['audience'] === 'setores' ? $sectors : []);

        return redirect()->route('announcements.show', $announcement)->with('status', 'Comunicado atualizado.');
    }

    public function destroy(Request $request, Announcement $announcement): RedirectResponse
    {
        abort_unless($this->manages($request), 403);
        $announcement->delete();

        return redirect()->route('announcements.index')->with('status', 'Comunicado excluído.');
    }

    public function acknowledge(Request $request, Announcement $announcement): RedirectResponse
    {
        abort_unless(Announcement::for($request->user())->whereKey($announcement->id)->exists() || $this->manages($request), 403);
        $announcement->markReadBy($request->user());

        return back()->with('status', 'Leitura confirmada. Obrigado!');
    }

    /** Avisa de novo só quem ainda não confirmou. */
    public function remind(Request $request, Announcement $announcement): RedirectResponse
    {
        abort_unless($this->manages($request), 403);

        $pending = $announcement->audienceQuery()
            ->whereNotIn('id', $announcement->readers()->pluck('users.id'))
            ->get();
        if ($pending->isNotEmpty()) {
            Notification::send($pending, new AnnouncementNotification($announcement, reminder: true));
        }

        return back()->with('status', $pending->isEmpty() ? 'Todos já leram.' : "Lembrete enviado para {$pending->count()} pessoa(s).");
    }

    private function form(Announcement $announcement): View
    {
        return view('announcements.form', ['announcement' => $announcement, 'sectors' => Sector::orderBy('name')->get(['id', 'name'])]);
    }

    /** @return array{0: array<string, mixed>, 1: list<int>} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:20000'],
            'audience' => ['required', Rule::in(['todos', 'setores'])],
            'sectors' => ['nullable', 'array', 'required_if:audience,setores'],
            'sectors.*' => ['integer', 'exists:sectors,id'],
            'requires_ack' => ['nullable', 'boolean'],
        ], ['sectors.required_if' => 'Escolha pelo menos um setor.'], ['title' => 'título', 'body' => 'texto', 'sectors' => 'setores']);

        $sectors = array_map('intval', $data['sectors'] ?? []);
        unset($data['sectors']);
        $data['requires_ack'] = $request->boolean('requires_ack');

        return [$data, $sectors];
    }
}
