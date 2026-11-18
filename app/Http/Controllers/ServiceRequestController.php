<?php

namespace App\Http\Controllers;

use App\Models\ServiceItem;
use App\Models\User;
use App\Services\ServiceRequestService;
use App\Support\AttachmentRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Pedido feito pelo catálogo de serviços (formulário próprio de cada serviço).
 */
class ServiceRequestController extends Controller
{
    public function __construct(private ServiceRequestService $requests) {}

    public function create(Request $request, ServiceItem $item): View
    {
        abort_unless($item->active, 404);

        return view('tickets.service-request', [
            'item' => $item,
            'approver' => $item->requires_approval ? $item->approverFor($request->user()) : null,
            'people' => User::where('active', true)->whereKeyNot($request->user()->id)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, ServiceItem $item): RedirectResponse
    {
        abort_unless($item->active, 404);

        $data = $request->validate(ServiceRequestService::rules($item) + [
            'details' => ['nullable', 'string', 'max:5000'],
            'watchers' => ['nullable', 'array', 'max:10'],
            'watchers.*' => [Rule::exists('users', 'id')->where('active', true)],
        ] + AttachmentRules::rules(), [], ServiceRequestService::attributes($item) + ['details' => 'observações']);

        $ticket = $this->requests->submit(
            item: $item,
            requester: $request->user(),
            answers: $data['answers'] ?? [],
            details: $data['details'] ?? null,
            files: $request->file('attachments'),
            watcherIds: array_map('intval', $data['watchers'] ?? []),
        );

        return redirect()->route('tickets.show', $ticket)->with('status', $ticket->isAwaitingApproval()
            ? "Solicitação {$ticket->number} enviada. Ela vai para a TI assim que for aprovada."
            : "Solicitação {$ticket->number} aberta com sucesso!");
    }
}
