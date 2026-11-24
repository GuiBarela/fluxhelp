<?php

namespace App\Http\Controllers;

use App\Models\PurchaseRequest;
use App\Models\User;
use App\Support\PurchaseWorkflow;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Decidir uma compra pelo link do e-mail, sem entrar no painel.
 * O link é assinado, vale 7 dias e só serve para a pessoa a quem o e-mail foi enviado.
 * Abrir o link NÃO decide nada (filtros de e-mail visitam links sozinhos): só o botão grava.
 */
class PurchaseEmailDecisionController extends Controller
{
    public static function link(PurchaseRequest $purchase, User $user): string
    {
        return URL::temporarySignedRoute('purchases.email-decision', now()->addDays(7), ['purchase' => $purchase->id, 'user' => $user->id]);
    }

    public function show(PurchaseRequest $purchase, User $user): View
    {
        return $this->page($purchase, $user);
    }

    public function store(Request $request, PurchaseRequest $purchase, User $user): View
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['aprovada', 'ajuste', 'reprovada'])],
            'note' => ['nullable', 'required_unless:decision,aprovada', 'string', 'max:5000'],
        ], ['note.required_unless' => 'Escreva o motivo para quem pediu saber o que fazer.'], ['note' => 'motivo']);

        if (! $user->active) {
            return $this->page($purchase, $user);
        }

        $done = PurchaseWorkflow::decide($purchase, $user, $data['decision'], $data['note'] ?? null, 'pelo e-mail');

        return $this->page($purchase->refresh(), $user, $done ? $data['decision'] : null);
    }

    private function page(PurchaseRequest $purchase, User $user, ?string $decided = null): View
    {
        $purchase->load(['requester:id,name', 'sector:id,name', 'items']);
        $canDecide = $user->active && $purchase->canDecide($user);
        $budget = $canDecide && $purchase->sector_id ? PurchaseWorkflow::budgetUsage($purchase->sector_id, now()->year) : null;

        return view('purchases.email-decision', [
            'purchase' => $purchase,
            'user' => $user,
            'decided' => $decided,
            'canDecide' => $canDecide,
            'budget' => $budget && $budget['budget'] ? $budget : null,
            'action' => $canDecide ? URL::temporarySignedRoute('purchases.email-decide', now()->addHour(), ['purchase' => $purchase->id, 'user' => $user->id]) : null,
        ]);
    }
}
