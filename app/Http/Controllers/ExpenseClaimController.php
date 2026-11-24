<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\ExpenseAttachment;
use App\Models\ExpenseClaim;
use App\Models\Sector;
use App\Models\User;
use App\Notifications\ExpenseClaimNotification;
use App\Support\Delegation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Reembolso de despesas: pessoa lança → gestor aprova → Financeiro paga. */
class ExpenseClaimController extends Controller
{
    private const FILE_RULE = ['file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,heic,webp'];

    public function index(Request $request): View
    {
        $user = $request->user();
        $tab = $request->input('ver', 'meus');

        $claims = ExpenseClaim::visibleTo($user)->with(['requester:id,name', 'sector:id,name', 'approver:id,name'])
            ->when($tab === 'meus', fn ($q) => $q->where('requester_id', $user->id))
            ->when($tab === 'aprovar', fn ($q) => $q->awaitingDecisionBy($user))
            ->when($tab === 'pagar', fn ($q) => $q->where('status', 'aprovado'))
            ->when(isset(ExpenseClaim::STATUSES[$request->input('situacao')]), fn ($q) => $q->where('status', $request->input('situacao')))
            ->latest('id')->paginate(25)->withQueryString();

        return view('expenses.index', [
            'claims' => $claims,
            'tab' => $tab,
            'toDecide' => ExpenseClaim::awaitingDecisionBy($user)->count(),
            'toPay' => $user->hasPermission(Permission::Reimbursements) ? ExpenseClaim::where('status', 'aprovado')->count() : null,
            'toPayAmount' => $user->hasPermission(Permission::Reimbursements) ? (float) ExpenseClaim::where('status', 'aprovado')->sum('total') : null,
            'seesAll' => ExpenseClaim::seesAll($user),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form(new ExpenseClaim(['sector_id' => $request->user()->sector_id]));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        [$data, $items] = $this->validated($request, requireFiles: true);

        $claim = DB::transaction(function () use ($data, $items, $user, $request) {
            $sector = isset($data['sector_id']) ? Sector::with(['manager', 'purchaseApprover'])->find($data['sector_id']) : null;
            $claim = ExpenseClaim::create($data + ['requester_id' => $user->id, 'approver_id' => ExpenseClaim::approverFor($sector, $user), 'status' => 'enviado']);
            $this->syncItems($claim, $items);
            $this->storeFiles($claim, $request->file('files', []), $user);

            return $claim;
        });

        $this->notify($claim->approvers(), $claim, 'novo', null, $user);

        return redirect()->route('expenses.show', $claim)->with('status', "Reembolso {$claim->number} enviado para aprovação de ".($claim->approver?->name ?? 'quem aprova').'.');
    }

    public function show(Request $request, ExpenseClaim $expense): View
    {
        abort_unless($expense->canBeSeenBy($request->user()), 403);

        return view('expenses.show', ['claim' => $expense->load(['requester:id,name,email', 'sector:id,name', 'approver:id,name', 'decider:id,name', 'payer:id,name', 'items', 'attachments'])]);
    }

    public function edit(Request $request, ExpenseClaim $expense): View
    {
        abort_unless($expense->canEdit($request->user()), 403);

        return $this->form($expense->load('items', 'attachments'));
    }

    public function update(Request $request, ExpenseClaim $expense): RedirectResponse
    {
        $user = $request->user();
        abort_unless($expense->canEdit($user), 403);
        [$data, $items] = $this->validated($request, requireFiles: false);
        $resubmit = $expense->status === 'devolvido';

        DB::transaction(function () use ($expense, $data, $items, $user, $request) {
            $sector = isset($data['sector_id']) ? Sector::with(['manager', 'purchaseApprover'])->find($data['sector_id']) : null;
            $expense->update($data + ['approver_id' => ExpenseClaim::approverFor($sector, $user), 'status' => 'enviado']);
            $this->syncItems($expense, $items);
            $this->storeFiles($expense, $request->file('files', []), $user);
        });

        if ($resubmit) {
            $this->notify($expense->fresh()->approvers(), $expense, 'reenviado', null, $user);
        }

        return redirect()->route('expenses.show', $expense)->with('status', $resubmit ? 'Ajustado e reenviado para aprovação.' : 'Reembolso atualizado.');
    }

    public function decide(Request $request, ExpenseClaim $expense): RedirectResponse
    {
        $user = $request->user();
        abort_unless($expense->canDecide($user), 403);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['aprovado', 'devolvido', 'reprovado'])],
            'note' => ['nullable', 'required_unless:decision,aprovado', 'string', 'max:2000'],
        ], ['note.required_unless' => 'Escreva o motivo para a pessoa saber o que fazer.'], ['note' => 'motivo']);

        $sub = Delegation::note($user, $expense->approver);
        $expense->update(['status' => $data['decision'], 'decided_by' => $user->id, 'decided_at' => now(),
            'decision_note' => trim(($data['note'] ?? '').($sub ? " ({$sub})" : '')) ?: null]);

        $this->notify(collect([$expense->requester]), $expense, $data['decision'], $data['note'] ?? null, $user);
        if ($data['decision'] === 'aprovado') {
            $this->notify(User::withAnyPermission([Permission::Reimbursements])->get(), $expense, 'para_pagar', null, $user);
        }

        return back()->with('status', "{$expense->number}: ".mb_strtolower($expense->statusLabel()).'.');
    }

    public function pay(Request $request, ExpenseClaim $expense): RedirectResponse
    {
        $user = $request->user();
        abort_unless($expense->canPay($user), 403);
        $data = $request->validate([
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'payment_note' => ['nullable', 'string', 'max:255'],
        ], [], ['paid_on' => 'data do pagamento', 'payment_note' => 'observação']);

        $expense->update($data + ['status' => 'pago', 'paid_by' => $user->id]);
        $this->notify(collect([$expense->requester]), $expense, 'pago', $data['payment_note'] ?? null, $user);

        return back()->with('status', "{$expense->number} marcado como pago.");
    }

    public function cancel(Request $request, ExpenseClaim $expense): RedirectResponse
    {
        abort_unless($expense->canEdit($request->user()), 403);
        $expense->update(['status' => 'cancelado']);

        return back()->with('status', "{$expense->number} cancelado.");
    }

    public function download(Request $request, ExpenseClaim $expense, ExpenseAttachment $attachment): StreamedResponse
    {
        abort_unless($attachment->expense_claim_id === $expense->id && $expense->canBeSeenBy($request->user()), 404);
        abort_unless(Storage::disk(ExpenseClaim::DISK)->exists($attachment->path), 404);

        return Storage::disk(ExpenseClaim::DISK)->download($attachment->path, $attachment->name);
    }

    // ---- Auxiliares ---------------------------------------------------------

    private function form(ExpenseClaim $claim): View
    {
        return view('expenses.form', ['claim' => $claim, 'sectors' => Sector::orderBy('name')->get(['id', 'name'])]);
    }

    /** @return array{0: array<string, mixed>, 1: list<array<string, mixed>>} */
    private function validated(Request $request, bool $requireFiles): array
    {
        $request->merge(['items' => collect($request->input('items', []))
            ->filter(fn ($i) => is_array($i) && (filled($i['description'] ?? null) || filled($i['amount'] ?? null)))->values()->all()]);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'sector_id' => ['nullable', 'exists:sectors,id'],
            'pix_key' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.spent_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'items.*.category' => ['required', Rule::in(array_keys(ExpenseClaim::CATEGORIES))],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.amount' => ['required', 'numeric', 'min:0.01', 'max:999999'],
            'files' => [$requireFiles ? 'required' : 'nullable', 'array', 'max:10'],
            'files.*' => self::FILE_RULE,
        ], ['files.required' => 'Anexe pelo menos um comprovante (foto ou PDF da nota/recibo).', 'items.required' => 'Lance pelo menos um gasto.'], [
            'title' => 'motivo', 'items.*.spent_on' => 'data do gasto', 'items.*.description' => 'descrição', 'items.*.amount' => 'valor', 'files.*' => 'comprovante',
        ]);

        $items = $data['items'];
        unset($data['items'], $data['files']);

        return [$data, $items];
    }

    /** @param  list<array<string, mixed>>  $items */
    private function syncItems(ExpenseClaim $claim, array $items): void
    {
        $claim->items()->delete();
        foreach ($items as $item) {
            $claim->items()->create([
                'spent_on' => $item['spent_on'], 'category' => $item['category'], 'description' => trim($item['description']), 'amount' => $item['amount'],
            ]);
        }
        $claim->update(['total' => round(collect($items)->sum(fn ($i) => (float) $i['amount']), 2)]);
    }

    private function storeFiles(ExpenseClaim $claim, $files, User $user): void
    {
        foreach (array_filter((array) $files) as $file) {
            $claim->attachments()->create([
                'user_id' => $user->id, 'path' => $file->store("reembolsos/{$claim->id}", ExpenseClaim::DISK),
                'name' => mb_substr($file->getClientOriginalName(), 0, 250), 'size' => (int) $file->getSize(), 'created_at' => now(),
            ]);
        }
    }

    private function notify(Collection $users, ExpenseClaim $claim, string $event, ?string $note, User $actor): void
    {
        $users = $users->filter(fn ($u) => $u instanceof User && $u->active && $u->id !== $actor->id)->unique('id');
        if ($users->isNotEmpty()) {
            Notification::send($users, new ExpenseClaimNotification($claim, $event, $note, $actor->name));
        }
    }
}
