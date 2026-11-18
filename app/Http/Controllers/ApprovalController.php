<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Services\ServiceRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Aprovações: solicitações do catálogo esperando a decisão de quem está logado.
 */
class ApprovalController extends Controller
{
    public function __construct(private ServiceRequestService $requests) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        return view('approvals.index', [
            'pending' => Ticket::awaitingApprovalBy($user)->with(['requester.sector', 'serviceItem'])->oldest()->get(),
            'decided' => Ticket::where('approval_decided_by', $user->id)->with(['requester', 'serviceItem'])
                ->latest('approval_decided_at')->limit(10)->get(),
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
        $this->requests->decide($ticket, $request->user(), $approved, $data['comment'] ?? null);

        return redirect()->route('approvals.index')
            ->with('status', $approved ? "Solicitação {$ticket->number} aprovada e enviada para a TI." : "Solicitação {$ticket->number} recusada.");
    }
}
