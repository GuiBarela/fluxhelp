<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestAttachment;
use App\Models\Sector;
use App\Models\Supplier;
use App\Models\SupplierRating;
use App\Models\SupplyItem;
use App\Models\User;
use App\Support\PurchaseWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Solicitações de compra. Qualquer pessoa pede; o diretor do setor (Admin → Setores) aprova,
 * devolve para ajuste ou reprova; o setor de Compras (rotina "compras") informa cada etapa até a entrega.
 * Quem tem "compras", "compras.aprovar" ou "diretoria" vê todas; os demais, as suas e as dos setores que aprovam.
 */
class PurchaseRequestController extends Controller
{
    private const FILE_RULE = ['file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx,csv,txt,zip'];

    public function index(Request $request): View
    {
        $user = $request->user();
        $visible = fn () => PurchaseRequest::query()->visibleTo($user);

        // Resumo das abertas: em que etapa estão paradas e por qual setor foram pedidas.
        $open = $visible()->open()->with('sector:id,name')->get(['id', 'status', 'status_since', 'created_at', 'sector_id', 'expected_delivery', 'estimated_total', 'final_total']);
        $stages = collect(PurchaseRequest::STAGES)->map(function ($info, $stage) use ($open) {
            $here = $open->filter(fn (PurchaseRequest $p) => $p->stage() === $stage);

            return [
                'label' => $info[0],
                'limit' => $info[1],
                'count' => $here->count(),
                'stalled' => $here->filter->isStalled()->count(),
                'oldest' => $here->max(fn (PurchaseRequest $p) => $p->daysInStatus()),
                'amount' => $here->sum(fn (PurchaseRequest $p) => $p->amount()),
            ];
        });
        $bySector = $open->groupBy(fn (PurchaseRequest $p) => $p->sector?->name ?? 'Sem setor')
            ->map(fn (Collection $items) => collect(PurchaseRequest::STAGES)->map(fn ($i, $stage) => $items->filter(fn ($p) => $p->stage() === $stage)->count())->all() + ['total' => $items->count()])
            ->sortByDesc('total');

        $stage = $request->input('etapa');
        $requests = $visible()
            ->with(['requester:id,name', 'sector:id,name', 'approver:id,name', 'purchaser:id,name'])
            ->withCount('items')
            ->when($request->input('q'), function ($q, $term) {
                $id = (int) ltrim(preg_replace('/\D/', '', $term), '0');
                $q->where(fn ($w) => $w->whereContains('title', $term)->orWhereContains('supplier', $term)
                    ->orWhereContains('order_number', $term)->when($id > 0, fn ($w) => $w->orWhere('id', $id)));
            })
            ->when(isset(PurchaseRequest::STAGES[$stage]), fn ($q) => $q->whereIn('status', PurchaseRequest::statusesOfStage($stage)))
            ->when(isset(PurchaseRequest::STATUSES[$request->input('situacao')]), fn ($q) => $q->where('status', $request->input('situacao')))
            ->when($request->integer('setor'), fn ($q, $id) => $q->where('sector_id', $id))
            ->when($request->input('ver') === 'minhas', fn ($q) => $q->where('requester_id', $user->id))
            ->when($request->input('ver') === 'decidir', fn ($q) => $q->awaitingDecisionBy($user))
            ->when(! $request->boolean('encerradas') && ! $request->filled('situacao'), fn ($q) => $q->open())
            // Abertas primeiro, as paradas há mais tempo no topo; encerradas por último.
            ->orderByRaw('CASE WHEN status IN ('.implode(',', array_fill(0, count(PurchaseRequest::openStatuses()), '?')).') THEN 0 ELSE 1 END', PurchaseRequest::openStatuses())
            ->orderBy('status_since')
            ->paginate(30)->withQueryString();

        return view('purchases.index', [
            'requests' => $requests,
            'stages' => $stages,
            'bySector' => $bySector,
            'sectors' => Sector::orderBy('name')->get(['id', 'name']),
            'toDecide' => PurchaseRequest::awaitingDecisionBy($user)->count(),
            'seesAll' => PurchaseRequest::seesAll($user),
        ]);
    }

    public function create(Request $request): View
    {
        $purchase = new PurchaseRequest(['sector_id' => $request->user()->sector_id, 'urgency' => 'normal']);
        $prefill = [];

        // Vindo do estoque de um setor ("Pedir compra"): já traz os itens em falta.
        $ids = array_filter(array_map('intval', (array) $request->input('estoque', [])));
        if ($ids) {
            $low = SupplyItem::manageableBy($request->user())->whereIn('id', $ids)->with('sector:id,name')->get();
            if ($low->isNotEmpty()) {
                $purchase->fill([
                    'title' => 'Reposição de estoque — '.$low->first()->sector->name,
                    'justification' => 'Itens no estoque mínimo: '.$low->map(fn ($i) => $i->name.' ('.SupplyItem::fmt($i->quantity).' '.$i->unit.')')->join(', ').'.',
                    'sector_id' => $low->first()->sector_id,
                ]);
                $prefill = $low->map(fn (SupplyItem $i) => [
                    'description' => $i->name, 'quantity' => (string) $i->suggestedRestock(), 'unit' => $i->unit, 'unit_price' => '', 'link' => '',
                ])->values()->all();
            }
        }

        return $this->form($purchase, $prefill);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        [$data, $items] = $this->validated($request);

        $purchase = DB::transaction(function () use ($data, $items, $user, $request) {
            $purchase = PurchaseRequest::create($data + [
                'requester_id' => $user->id,
                'approver_id' => $this->approverFor($data['sector_id'] ?? null, $user),
                'status' => 'aguardando_aprovacao',
                'status_since' => now(),
                'last_update_at' => now(),
            ]);
            $this->syncItems($purchase, $items);
            $this->storeFiles($purchase, $request->file('files', []), $user);
            $purchase->events()->create(['user_id' => $user->id, 'to_status' => 'aguardando_aprovacao', 'note' => 'Solicitação criada.', 'created_at' => now()]);

            return $purchase;
        });

        $this->notify($purchase->approvers(), $purchase, 'nova', null, $user);

        $who = $purchase->approver?->name ?? 'a diretoria';

        return redirect()->route('purchases.show', $purchase)->with('status', "Solicitação {$purchase->number} enviada. Agora ela aguarda a aprovação de {$who}.");
    }

    public function show(Request $request, PurchaseRequest $purchase): View
    {
        abort_unless($purchase->canBeSeenBy($request->user()), 403);

        $purchase->load(['requester:id,name,email', 'sector:id,name', 'approver:id,name', 'decider:id,name', 'purchaser:id,name', 'items', 'events.user:id,name', 'attachments.user:id,name']);

        // Orçamento do setor: para quem decide e para quem vê tudo.
        $user = $request->user();
        $budget = $purchase->sector_id && ($purchase->canDecide($user) || PurchaseRequest::seesAll($user))
            ? PurchaseWorkflow::budgetUsage($purchase->sector_id, ($purchase->decided_at ?? now())->year)
            : null;

        return view('purchases.show', [
            'purchase' => $purchase,
            'budget' => $budget && $budget['budget'] ? $budget : null,
            'suppliers' => $purchase->canBeHandledBy($user)
                ? Supplier::active()->withAvg('ratings', 'delivery')->withAvg('ratings', 'quality')->orderBy('name')->get()
                : collect(),
        ]);
    }

    public function edit(Request $request, PurchaseRequest $purchase): View
    {
        abort_unless($purchase->canEdit($request->user()), 403);

        return $this->form($purchase->load('items'));
    }

    /** O solicitante corrige; se estava "para ajuste", volta para a aprovação. */
    public function update(Request $request, PurchaseRequest $purchase): RedirectResponse
    {
        $user = $request->user();
        abort_unless($purchase->canEdit($user), 403);
        [$data, $items] = $this->validated($request);
        $resubmit = $purchase->status === 'ajuste';

        DB::transaction(function () use ($purchase, $data, $items, $user, $request, $resubmit) {
            $purchase->update($data + ['approver_id' => $this->approverFor($data['sector_id'] ?? null, $purchase->requester ?? $user)]);
            $this->syncItems($purchase, $items);
            $this->storeFiles($purchase, $request->file('files', []), $user);
            $purchase->moveTo('aguardando_aprovacao', $user, $resubmit ? ($request->input('resubmit_note') ?: 'Ajustada e reenviada para aprovação.') : 'Solicitação editada.');
        });

        if ($resubmit) {
            $this->notify($purchase->fresh()->approvers(), $purchase, 'reenviada', $request->input('resubmit_note'), $user);
        }

        return redirect()->route('purchases.show', $purchase)
            ->with('status', $resubmit ? 'Ajustes salvos e solicitação reenviada para aprovação.' : 'Solicitação atualizada.');
    }

    /** Diretor: aprovar, devolver para ajuste ou reprovar. */
    public function decide(Request $request, PurchaseRequest $purchase): RedirectResponse
    {
        $user = $request->user();
        abort_unless($purchase->canDecide($user), 403);

        $data = $request->validate([
            'decision' => ['required', Rule::in(['aprovada', 'ajuste', 'reprovada'])],
            'note' => ['nullable', 'required_unless:decision,aprovada', 'string', 'max:5000'],
        ], ['note.required_unless' => 'Escreva o motivo para quem pediu saber o que fazer.'], ['note' => 'motivo']);

        if (! PurchaseWorkflow::decide($purchase, $user, $data['decision'], $data['note'] ?? null)) {
            return back()->with('status', 'Esta solicitação já tinha sido decidida.');
        }

        return back()->with('status', match ($data['decision']) {
            'aprovada' => "{$purchase->number} aprovada e enviada para Compras.",
            'ajuste' => "{$purchase->number} devolvida para {$purchase->requester?->name} ajustar.",
            'reprovada' => "{$purchase->number} reprovada.",
        });
    }

    /** Compras informa a situação (obrigatório escrever o que aconteceu). */
    public function progress(Request $request, PurchaseRequest $purchase): RedirectResponse
    {
        $user = $request->user();
        abort_unless($purchase->canBeHandledBy($user), 403);

        $data = $request->validate([
            'status' => ['required', Rule::in($purchase->purchasingOptions())],
            'note' => ['required', 'string', 'max:5000'],
            'supplier' => ['nullable', 'string', 'max:255'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'rating_delivery' => ['nullable', 'integer', 'between:1,5'],
            'rating_quality' => ['nullable', 'integer', 'between:1,5', 'required_with:rating_delivery'],
            'rating_comment' => ['nullable', 'string', 'max:1000'],
            'final_total' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'order_number' => ['nullable', 'string', 'max:100'],
            'expected_delivery' => ['nullable', 'date_format:Y-m-d', Rule::requiredIf($request->input('status') === 'aguardando_entrega' && ! $purchase->expected_delivery)],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => self::FILE_RULE,
        ], [
            'note.required' => 'Conte em poucas palavras a situação (ex.: "pedido feito no fornecedor X, aguardando boleto").',
            'expected_delivery.required' => 'Informe a previsão de entrega.',
        ], ['note' => 'situação', 'supplier' => 'fornecedor', 'final_total' => 'valor final', 'order_number' => 'nº do pedido / NF', 'expected_delivery' => 'previsão de entrega', 'files.*' => 'arquivo']);

        // Fornecedor do cadastro: o nome acompanha.
        if (! empty($data['supplier_id'])) {
            $data['supplier'] = Supplier::whereKey($data['supplier_id'])->value('name');
        }

        $extra = array_filter([
            'supplier_id' => $data['supplier_id'] ?? null,
            'supplier' => $data['supplier'] ?? null,
            'final_total' => $data['final_total'] ?? null,
            'order_number' => $data['order_number'] ?? null,
            'expected_delivery' => $data['expected_delivery'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');
        $extra['purchaser_id'] = $user->id;
        if ($data['status'] === 'entregue') {
            $extra['delivered_at'] = now();
        }

        $statusChanged = $purchase->status !== $data['status'];
        $purchase->moveTo($data['status'], $user, $data['note'], $extra);
        $this->storeFiles($purchase, $request->file('files', []), $user);

        // Entregue: avaliação do fornecedor (prazo e qualidade).
        if ($data['status'] === 'entregue' && $purchase->supplier_id && ! empty($data['rating_delivery'])) {
            SupplierRating::create([
                'supplier_id' => $purchase->supplier_id, 'purchase_request_id' => $purchase->id, 'user_id' => $user->id,
                'delivery' => $data['rating_delivery'], 'quality' => $data['rating_quality'], 'comment' => $data['rating_comment'] ?? null, 'created_at' => now(),
            ]);
        }

        $this->notify(collect([$purchase->requester]), $purchase, 'andamento', $data['note'], $user);

        return back()->with('status', $statusChanged ? "{$purchase->number}: agora está “{$purchase->statusLabel()}”." : 'Andamento registrado.');
    }

    public function cancel(Request $request, PurchaseRequest $purchase): RedirectResponse
    {
        $user = $request->user();
        abort_unless($purchase->canCancel($user), 403);
        $data = $request->validate(['note' => ['required', 'string', 'max:5000']], [], ['note' => 'motivo']);

        $wasWith = $purchase->stage();
        $purchase->moveTo('cancelada', $user, $data['note']);

        $toWarn = match ($wasWith) {
            'diretoria' => $purchase->approvers(),
            'compras' => User::withAnyPermission([Permission::Purchasing])->get(),
            default => collect(),
        };
        $this->notify($toWarn, $purchase, 'cancelada', $data['note'], $user);

        return back()->with('status', "{$purchase->number} cancelada.");
    }

    /** Observação de qualquer um que acompanha (não muda a situação). */
    public function comment(Request $request, PurchaseRequest $purchase): RedirectResponse
    {
        $user = $request->user();
        abort_unless($purchase->canBeSeenBy($user), 403);
        $data = $request->validate([
            'note' => ['required_without:files', 'nullable', 'string', 'max:5000'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => self::FILE_RULE,
        ], [], ['note' => 'observação', 'files.*' => 'arquivo']);

        $names = $this->storeFiles($purchase, $request->file('files', []), $user);
        $note = trim(($data['note'] ?? '').($names ? "\n📎 ".implode(', ', $names) : ''));
        $purchase->events()->create(['user_id' => $user->id, 'note' => $note, 'created_at' => now()]);
        $purchase->update(['last_update_at' => now()]);

        return back()->with('status', 'Observação registrada.');
    }

    public function download(Request $request, PurchaseRequest $purchase, PurchaseRequestAttachment $attachment): StreamedResponse
    {
        abort_unless($attachment->purchase_request_id === $purchase->id && $purchase->canBeSeenBy($request->user()), 404);
        abort_unless(Storage::disk(PurchaseRequest::DISK)->exists($attachment->path), 404);

        return Storage::disk(PurchaseRequest::DISK)->download($attachment->path, $attachment->name);
    }

    // ---- Auxiliares ---------------------------------------------------------

    private function form(PurchaseRequest $purchase, array $prefill = []): View
    {
        return view('purchases.form', [
            'purchase' => $purchase,
            'prefillItems' => $prefill,
            'sectors' => Sector::with('purchaseApprover:id,name,active')->orderBy('name')->get(['id', 'name', 'purchase_approver_id']),
        ]);
    }

    /** Diretor indicado no setor (ativo e que não seja quem pediu); sem ele, fica com quem aprova qualquer compra. */
    private function approverFor(?int $sectorId, User $requester): ?int
    {
        $approver = $sectorId ? Sector::find($sectorId)?->purchaseApprover : null;

        return $approver && $approver->active && $approver->id !== $requester->id ? $approver->id : null;
    }

    /** @return array{0: array<string, mixed>, 1: list<array<string, mixed>>} */
    private function validated(Request $request): array
    {
        // Linhas de item totalmente vazias (o formulário sempre manda uma a mais) são ignoradas.
        $request->merge(['items' => collect($request->input('items', []))
            ->filter(fn ($i) => is_array($i) && (filled($i['description'] ?? null) || filled($i['unit_price'] ?? null) || filled($i['link'] ?? null)))
            ->values()->all()]);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'justification' => ['required', 'string', 'max:5000'],
            'sector_id' => ['nullable', 'exists:sectors,id'],
            'urgency' => ['required', Rule::in(array_keys(PurchaseRequest::URGENCIES))],
            'needed_by' => ['nullable', 'date_format:Y-m-d'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'items.*.unit' => ['nullable', 'string', 'max:20'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'items.*.link' => ['nullable', 'url', 'max:500'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => self::FILE_RULE,
        ], ['items.required' => 'Informe pelo menos um item.'], [
            'title' => 'o que comprar', 'justification' => 'justificativa', 'urgency' => 'urgência', 'needed_by' => 'precisa até',
            'items.*.description' => 'descrição do item', 'items.*.quantity' => 'quantidade', 'items.*.unit_price' => 'valor unitário',
            'items.*.link' => 'link', 'files.*' => 'arquivo',
        ]);

        $items = $data['items'];
        unset($data['items'], $data['files']);

        return [$data, $items];
    }

    /** @param  list<array<string, mixed>>  $items */
    private function syncItems(PurchaseRequest $purchase, array $items): void
    {
        $purchase->items()->delete();
        foreach (array_values($items) as $i => $item) {
            $purchase->items()->create([
                'description' => trim($item['description']),
                'quantity' => $item['quantity'],
                'unit' => filled($item['unit'] ?? null) ? trim($item['unit']) : 'un',
                'unit_price' => filled($item['unit_price'] ?? null) ? $item['unit_price'] : null,
                'link' => $item['link'] ?? null,
                'position' => $i,
            ]);
        }
        $purchase->recalculateTotal();
    }

    /**
     * @param  array<int, UploadedFile>|UploadedFile|null  $files
     * @return list<string> nomes dos arquivos guardados
     */
    private function storeFiles(PurchaseRequest $purchase, $files, User $user): array
    {
        $names = [];
        foreach (array_filter((array) $files) as $file) {
            $name = mb_substr($file->getClientOriginalName(), 0, 250);
            $purchase->attachments()->create([
                'user_id' => $user->id,
                'path' => $file->store("compras/{$purchase->id}", PurchaseRequest::DISK),
                'name' => $name,
                'size' => (int) $file->getSize(),
                'created_at' => now(),
            ]);
            $names[] = $name;
        }

        return $names;
    }

    private function notify(Collection $users, PurchaseRequest $purchase, string $event, ?string $note, User $actor): void
    {
        PurchaseWorkflow::notify($users, $purchase, $event, $note, $actor);
    }
}
