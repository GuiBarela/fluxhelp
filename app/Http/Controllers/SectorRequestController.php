<?php

namespace App\Http\Controllers;

use App\Models\RequestType;
use App\Models\Sector;
use App\Models\SectorRequest;
use App\Models\SectorRequestAttachment;
use App\Models\User;
use App\Notifications\SectorRequestNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pedidos aos setores (RH, Financeiro, Manutenção...). Qualquer pessoa pede; quem é do setor atende.
 * Um setor passa a receber pedidos quando tem pelo menos um tipo de pedido ativo (ver types()).
 */
class SectorRequestController extends Controller
{
    private const FILE_RULE = ['file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx,csv,txt,zip'];

    public function index(Request $request): View
    {
        $user = $request->user();
        $attends = $user->isAdmin() || ($user->sector_id && RequestType::where('sector_id', $user->sector_id)->exists());
        $tab = $request->input('aba') === 'fila' && $attends ? 'fila' : 'meus';

        $query = SectorRequest::query()->with(['sector:id,name', 'type:id,name', 'requester:id,name', 'assignee:id,name'])
            ->when($tab === 'meus', fn ($q) => $q->where('requester_id', $user->id))
            ->when($tab === 'fila' && ! $user->isAdmin(), fn ($q) => $q->where('sector_id', $user->sector_id))
            ->when($tab === 'fila' && $user->isAdmin() && $request->integer('setor'), fn ($q) => $q->where('sector_id', $request->integer('setor')))
            ->when($request->input('situacao', 'ativos') === 'ativos', fn ($q) => $q->active())
            ->when(isset(SectorRequest::STATUSES[$request->input('situacao')]), fn ($q) => $q->where('status', $request->input('situacao')))
            ->when($tab === 'fila' && $request->input('responsavel') === 'eu', fn ($q) => $q->where('assignee_id', $user->id))
            ->when($tab === 'fila' && $request->input('responsavel') === 'ninguem', fn ($q) => $q->whereNull('assignee_id'))
            ->when($request->input('q'), function ($q, $t) {
                $id = (int) ltrim(preg_replace('/\D/', '', $t), '0');
                $q->where(fn ($w) => $w->whereContains('title', $t)->when($id > 0, fn ($w) => $w->orWhere('id', $id)));
            })
            ->orderByRaw("CASE WHEN status IN ('aberto','em_andamento','aguardando') THEN 0 ELSE 1 END")
            ->orderByRaw('CASE WHEN due_at IS NULL THEN 1 ELSE 0 END')->orderBy('due_at')->latest('id');

        $queueBase = fn () => SectorRequest::active()->when(! $user->isAdmin(), fn ($q) => $q->where('sector_id', $user->sector_id));

        return view('sector-requests.index', [
            'tab' => $tab,
            'attends' => $attends,
            'requests' => $query->paginate(25)->withQueryString(),
            'queue' => $attends ? [
                'open' => $queueBase()->count(),
                'unassigned' => $queueBase()->whereNull('assignee_id')->count(),
                'overdue' => $queueBase()->whereNotNull('due_at')->where('due_at', '<', now())->count(),
            ] : null,
            'sectors' => $user->isAdmin() ? Sector::whereHas('requestTypes')->orderBy('name')->get(['id', 'name']) : collect(),
            'manages' => $user->isAdmin() || Sector::where('manager_id', $user->id)->exists(),
        ]);
    }

    public function create(Request $request): View
    {
        $sectors = Sector::query()->whereHas('requestTypes', fn ($q) => $q->active())
            ->with(['requestTypes' => fn ($q) => $q->active()->orderBy('name')])
            ->orderBy('name')->get(['id', 'name']);

        return view('sector-requests.create', ['sectors' => $sectors, 'selected' => $request->integer('setor') ?: null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'request_type_id' => ['required', Rule::exists('request_types', 'id')->where('active', true)],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:10000'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => self::FILE_RULE,
        ], [], ['request_type_id' => 'tipo de pedido', 'title' => 'assunto', 'description' => 'descrição', 'files.*' => 'arquivo']);

        $type = RequestType::with('sector')->findOrFail($data['request_type_id']);

        $sr = DB::transaction(function () use ($data, $type, $user, $request) {
            $sr = SectorRequest::create([
                'sector_id' => $type->sector_id,
                'request_type_id' => $type->id,
                'requester_id' => $user->id,
                'title' => $data['title'],
                'description' => $data['description'],
                'due_at' => $type->sla_hours ? now()->addHours($type->sla_hours) : null,
                'last_activity_at' => now(),
            ]);
            $this->storeFiles($sr, $request->file('files', []), $user);
            $sr->log($user, null, false, 'Pedido aberto');

            return $sr;
        });

        $this->notify($this->sectorMembers($sr), $sr, 'novo', null, $user);

        return redirect()->route('sector-requests.show', $sr)->with('status', "Pedido {$sr->number} enviado ao setor {$type->sector->name}.");
    }

    public function show(Request $request, SectorRequest $sectorRequest): View
    {
        $user = $request->user();
        abort_unless($sectorRequest->canBeSeenBy($user), 403);
        $attendant = $sectorRequest->isAttendant($user);

        $sectorRequest->load(['sector:id,name', 'type', 'requester:id,name,email,sector_id', 'requester.sector:id,name', 'assignee:id,name', 'attachments.user:id,name',
            'messages' => fn ($q) => $q->when(! $attendant, fn ($q) => $q->where('internal', false))->with('user:id,name')]);

        return view('sector-requests.show', [
            'sr' => $sectorRequest,
            'attendant' => $attendant,
            'members' => $attendant ? User::where('active', true)->where('sector_id', $sectorRequest->sector_id)->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    /** Resposta (de quem pediu ou de quem atende), com mudança de situação opcional para quem atende. */
    public function reply(Request $request, SectorRequest $sectorRequest): RedirectResponse
    {
        $user = $request->user();
        abort_unless($sectorRequest->canBeSeenBy($user), 403);
        abort_unless($sectorRequest->isActive() || $sectorRequest->isAttendant($user), 403);
        $attendant = $sectorRequest->isAttendant($user);

        $data = $request->validate([
            'body' => ['required_without:files', 'nullable', 'string', 'max:10000'],
            'internal' => ['nullable', 'boolean'],
            'status' => ['nullable', Rule::in($attendant ? ['em_andamento', 'aguardando', 'concluido'] : [])],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => self::FILE_RULE,
        ], [], ['body' => 'mensagem', 'files.*' => 'arquivo']);

        $internal = $attendant && $request->boolean('internal');
        $names = $this->storeFiles($sectorRequest, $request->file('files', []), $user);
        $body = trim(($data['body'] ?? '').($names ? "\n📎 ".implode(', ', $names) : ''));
        $sectorRequest->log($user, $body, $internal);

        $newStatus = $data['status'] ?? null;
        if (! $attendant && $sectorRequest->status === 'aguardando') {
            $newStatus = 'em_andamento'; // quem pediu respondeu: volta para o setor
        }
        if ($attendant && ! $internal && ! $sectorRequest->assignee_id) {
            $sectorRequest->assignee_id = $user->id; // quem responde primeiro assume
        }
        if ($attendant && ! $internal && $sectorRequest->status === 'aberto' && ! $newStatus) {
            $newStatus = 'em_andamento';
        }
        if ($newStatus) {
            $this->setStatus($sectorRequest, $newStatus, $user);
        }
        $sectorRequest->save();

        if (! $internal) {
            $to = $attendant ? collect([$sectorRequest->requester])
                : ($sectorRequest->assignee ? collect([$sectorRequest->assignee]) : $this->sectorMembers($sectorRequest));
            $this->notify($to, $sectorRequest, $newStatus === 'concluido' ? 'status' : 'resposta', $body ?: null, $user);
        }

        return back()->with('status', $internal ? 'Nota interna registrada.' : 'Resposta enviada.');
    }

    /** Assumir ou passar para outra pessoa do setor. */
    public function assign(Request $request, SectorRequest $sectorRequest): RedirectResponse
    {
        $user = $request->user();
        abort_unless($sectorRequest->isAttendant($user), 403);
        $data = $request->validate(['assignee_id' => ['nullable', Rule::exists('users', 'id')->where('active', true)->where('sector_id', $sectorRequest->sector_id)]]);

        $assignee = User::find($data['assignee_id'] ?? $user->id);
        $sectorRequest->assignee_id = $assignee?->id;
        if ($sectorRequest->status === 'aberto') {
            $sectorRequest->status = 'em_andamento';
        }
        $sectorRequest->save();
        $sectorRequest->log($user, null, false, $assignee?->id === $user->id ? "Assumido por {$user->name}" : "Passado para {$assignee?->name}");

        if ($assignee && $assignee->id !== $user->id) {
            $this->notify(collect([$assignee]), $sectorRequest, 'atribuido', null, $user);
        }

        return back()->with('status', $assignee?->id === $user->id ? 'Você assumiu o pedido.' : "Pedido passado para {$assignee?->name}.");
    }

    /** Concluir/reabrir (setor) ou cancelar/reabrir (quem pediu). */
    public function status(Request $request, SectorRequest $sectorRequest): RedirectResponse
    {
        $user = $request->user();
        abort_unless($sectorRequest->canBeSeenBy($user), 403);
        $attendant = $sectorRequest->isAttendant($user);
        $isRequester = $sectorRequest->requester_id === $user->id;

        $data = $request->validate(['status' => ['required', Rule::in(['concluido', 'cancelado', 'em_andamento'])], 'note' => ['nullable', 'string', 'max:5000']]);
        $allowed = match ($data['status']) {
            'concluido' => $attendant && $sectorRequest->isActive(),
            'cancelado' => ($isRequester || $attendant) && $sectorRequest->isActive(),
            'em_andamento' => ($isRequester || $attendant) && ! $sectorRequest->isActive() && $sectorRequest->updated_at->gt(now()->subDays(15)),
        };
        abort_unless($allowed, 403);

        $this->setStatus($sectorRequest, $data['status'], $user);
        $sectorRequest->save();
        if (filled($data['note'] ?? null)) {
            $sectorRequest->log($user, $data['note']);
        }

        $to = $isRequester && ! $attendant ? ($sectorRequest->assignee ? collect([$sectorRequest->assignee]) : $this->sectorMembers($sectorRequest)) : collect([$sectorRequest->requester]);
        $this->notify($to, $sectorRequest, 'status', $data['note'] ?? null, $user);

        return back()->with('status', "Pedido {$sectorRequest->number}: ".mb_strtolower($sectorRequest->statusLabel()).'.');
    }

    public function download(Request $request, SectorRequest $sectorRequest, SectorRequestAttachment $attachment): StreamedResponse
    {
        abort_unless($attachment->sector_request_id === $sectorRequest->id && $sectorRequest->canBeSeenBy($request->user()), 404);
        abort_unless(Storage::disk(SectorRequest::DISK)->exists($attachment->path), 404);

        return Storage::disk(SectorRequest::DISK)->download($attachment->path, $attachment->name);
    }

    // ---- Tipos de pedido (administrador ou gestor do setor) ----------------

    public function types(Request $request): View
    {
        $user = $request->user();
        $sectors = Sector::query()->when(! $user->isAdmin(), fn ($q) => $q->where('manager_id', $user->id))
            ->with(['requestTypes' => fn ($q) => $q->withCount('requests')->orderBy('name')])->orderBy('name')->get(['id', 'name', 'manager_id']);
        abort_if($sectors->isEmpty(), 403);

        return view('sector-requests.types', ['sectors' => $sectors]);
    }

    public function storeType(Request $request): RedirectResponse
    {
        $data = $this->validatedType($request);
        $this->authorizeSector($request, (int) $data['sector_id']);
        RequestType::create($data);

        return back()->with('status', "Tipo “{$data['name']}” criado.");
    }

    public function updateType(Request $request, RequestType $type): RedirectResponse
    {
        $this->authorizeSector($request, $type->sector_id);
        $data = $this->validatedType($request, $type);
        $type->update($data + ['active' => $request->boolean('active')]);

        return back()->with('status', "Tipo “{$type->name}” salvo.");
    }

    private function authorizeSector(Request $request, int $sectorId): void
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || Sector::whereKey($sectorId)->where('manager_id', $user->id)->exists(), 403);
    }

    /** @return array<string, mixed> */
    private function validatedType(Request $request, ?RequestType $type = null): array
    {
        $data = $request->validate([
            'sector_id' => [$type ? 'nullable' : 'required', 'exists:sectors,id'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:500'],
            'sla_hours' => ['nullable', 'integer', 'min:1', 'max:2000'],
        ], [], ['name' => 'nome', 'sla_hours' => 'prazo']);

        if ($type) {
            unset($data['sector_id']);
        }

        return $data;
    }

    // ---- Auxiliares ---------------------------------------------------------

    private function setStatus(SectorRequest $sr, string $status, User $user): void
    {
        if ($sr->status === $status) {
            return;
        }
        $sr->status = $status;
        $sr->resolved_at = in_array($status, ['concluido', 'cancelado'], true) ? now() : null;
        $sr->log($user, null, false, match ($status) {
            'concluido' => 'Concluído',
            'cancelado' => 'Cancelado',
            'aguardando' => 'Aguardando resposta de quem pediu',
            default => 'Em andamento',
        });
    }

    /** Pessoas ativas do setor que atende. */
    private function sectorMembers(SectorRequest $sr): Collection
    {
        return User::where('active', true)->where('sector_id', $sr->sector_id)->get();
    }

    private function notify(Collection $users, SectorRequest $sr, string $event, ?string $note, User $actor): void
    {
        $users = $users->filter(fn ($u) => $u instanceof User && $u->active && $u->id !== $actor->id)->unique('id');
        if ($users->isNotEmpty()) {
            Notification::send($users, new SectorRequestNotification($sr, $event, $note, $actor->name));
        }
    }

    /** @return list<string> */
    private function storeFiles(SectorRequest $sr, $files, User $user): array
    {
        $names = [];
        foreach (array_filter((array) $files) as $file) {
            $name = mb_substr($file->getClientOriginalName(), 0, 250);
            $sr->attachments()->create([
                'user_id' => $user->id, 'path' => $file->store("pedidos/{$sr->id}", SectorRequest::DISK),
                'name' => $name, 'size' => (int) $file->getSize(), 'created_at' => now(),
            ]);
            $names[] = $name;
        }

        return $names;
    }
}
