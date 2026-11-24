<?php

namespace App\Http\Controllers;

use App\Models\ApprovalDelegation;
use App\Models\ExpenseClaim;
use App\Models\PurchaseRequest;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\DelegationNotification;
use App\Services\ServiceRequestService;
use App\Support\Delegation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Caixa única de aprovações: compras, reembolsos e solicitações do catálogo de TI que esperam
 * a decisão de quem está logado (ou de quem ele substitui). Também é onde cada um indica o substituto.
 */
class ApprovalController extends Controller
{
    public function __construct(private ServiceRequestService $requests) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        return view('approvals.index', [
            'pending' => Ticket::awaitingApprovalBy($user)->with(['requester.sector', 'serviceItem'])->oldest()->get(),
            'purchases' => PurchaseRequest::awaitingDecisionBy($user)->with(['requester:id,name', 'sector:id,name', 'approver:id,name'])->withCount('items')->orderBy('status_since')->get(),
            'expenses' => ExpenseClaim::awaitingDecisionBy($user)->with(['requester:id,name', 'sector:id,name', 'approver:id,name'])->withCount('items')->oldest()->get(),
            'decided' => Ticket::where('approval_decided_by', $user->id)->with(['requester', 'serviceItem'])
                ->latest('approval_decided_at')->limit(10)->get(),
            'myDelegations' => ApprovalDelegation::where('user_id', $user->id)->whereDate('ends_on', '>=', today())->with('delegate:id,name')->orderBy('starts_on')->get(),
            'actingFor' => ApprovalDelegation::activeOn()->where('delegate_id', $user->id)->with('user:id,name')->get(),
            'people' => User::where('active', true)->where('id', '!=', $user->id)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function decide(Request $request, Ticket $ticket): RedirectResponse
    {
        Gate::authorize('approve', $ticket);

        $data = $request->validate([
            'decision' => ['required', Rule::in(['aprovar', 'recusar'])],
            'comment' => ['nullable', 'required_if:decision,recusar', 'string', 'max:2000'],
        ], ['comment.required_if' => 'Explique o motivo da recusa para quem pediu.'], ['comment' => 'comentário']);

        $approved = $data['decision'] === 'aprovar';
        $sub = Delegation::note($request->user(), $ticket->approver);
        $comment = trim(($data['comment'] ?? '').($sub ? " ({$sub})" : '')) ?: null;
        $this->requests->decide($ticket, $request->user(), $approved, $comment);

        return redirect()->route('approvals.index')
            ->with('status', $approved ? "Solicitação {$ticket->number} aprovada e enviada para a TI." : "Solicitação {$ticket->number} recusada.");
    }

    /** "Enquanto eu estiver fora, Fulano aprova por mim." */
    public function storeDelegation(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'delegate_id' => ['required', Rule::exists('users', 'id')->where('active', true), Rule::notIn([$user->id])],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['delegate_id.not_in' => 'Escolha outra pessoa.', 'starts_on.after_or_equal' => 'O início não pode ser no passado.'], [
            'delegate_id' => 'substituto', 'starts_on' => 'início', 'ends_on' => 'fim',
        ]);

        $delegation = ApprovalDelegation::create($data + ['user_id' => $user->id]);
        $delegation->delegate->notify(new DelegationNotification($delegation->load('user')));

        return back()->with('status', "{$delegation->delegate->name} vai aprovar por você de {$delegation->starts_on->format('d/m')} a {$delegation->ends_on->format('d/m')}. Avisamos por e-mail.");
    }

    public function destroyDelegation(Request $request, ApprovalDelegation $delegation): RedirectResponse
    {
        abort_unless($delegation->user_id === $request->user()->id, 403);
        $delegation->delete();

        return back()->with('status', 'Substituição cancelada.');
    }
}
