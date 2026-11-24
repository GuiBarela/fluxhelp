<?php

namespace App\Http\Controllers;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TicketUpdater;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Ações em lote na lista de chamados: atribuir, mudar status, prioridade ou categoria de vários
 * de uma vez. Cada chamado passa pelas mesmas regras da tela do chamado (histórico, prazo e avisos).
 */
class TicketBulkController extends Controller
{
    public function __invoke(Request $request, TicketUpdater $updater): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isStaff(), 403);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer'],
            'assignee' => ['nullable', Rule::in(['nenhum', 'eu', ...User::staff()->pluck('id')->map(fn ($id) => (string) $id)->all()])],
            'status' => ['nullable', Rule::enum(TicketStatus::class)->only(TicketStatus::manageable())],
            'priority' => ['nullable', Rule::enum(TicketPriority::class)],
            'category_id' => ['nullable', 'exists:categories,id'],
        ], ['ids.required' => 'Marque pelo menos um chamado.']);

        $changes = array_filter([
            'assignee_id' => match ($data['assignee'] ?? null) {
                null => false,                 // não mexe
                'nenhum' => null,
                'eu' => $user->id,
                default => (int) $data['assignee'],
            },
            'status' => isset($data['status']) ? TicketStatus::from($data['status']) : false,
            'priority' => isset($data['priority']) ? TicketPriority::from($data['priority']) : false,
            'category_id' => isset($data['category_id']) ? (int) $data['category_id'] : false,
        ], fn ($v) => $v !== false);

        if ($changes === []) {
            return back()->with('error', 'Escolha o que mudar nos chamados marcados.');
        }

        $changed = $skipped = 0;
        foreach (Ticket::query()->whereKey($data['ids'])->get() as $ticket) {
            // Mesma regra da tela: chamado aguardando aprovação a TI não mexe.
            if ($user->cannot('manage', $ticket)) {
                $skipped++;

                continue;
            }
            $changed += $updater->apply($ticket, $user, $changes) ? 1 : 0;
        }

        return back()->with('status', "{$changed} chamado(s) atualizado(s).".($skipped ? " {$skipped} ignorado(s) (aguardando aprovação)." : ''));
    }
}
