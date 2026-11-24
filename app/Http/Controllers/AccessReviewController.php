<?php

namespace App\Http\Controllers;

use App\Models\AccessReview;
use App\Services\AccessReviewStarter;
use App\Services\TicketOpener;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Revisão trimestral de acessos: o gestor confirma quem mantém o acesso; quem deve perder
 * vira um chamado para a TI. Administradores veem todas e o histórico (evidência para auditoria).
 */
class AccessReviewController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || AccessReview::assignedTo($user)->exists(), 403);

        return view('access-reviews.index', [
            'pending' => AccessReview::pending()->with(['sector', 'reviewer'])->withCount('items')
                ->when(! $user->isAdmin(), fn ($q) => $q->assignedTo($user))
                ->orderBy('due_at')->get(),
            'done' => AccessReview::whereNotNull('completed_at')->with(['sector', 'completedBy', 'ticket'])
                ->withCount(['items', 'items as removed_count' => fn ($q) => $q->where('decision', 'remover')])
                ->when(! $user->isAdmin(), fn ($q) => $q->assignedTo($user))
                ->latest('completed_at')->limit(40)->get(),
        ]);
    }

    public function show(Request $request, AccessReview $review): View
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $review->canBeDoneBy($user), 403);

        $review->load(['items.user.sector', 'sector', 'reviewer', 'completedBy', 'ticket']);

        return view('access-reviews.show', [
            'review' => $review,
            'canDecide' => $review->completed_at === null && $review->canBeDoneBy($user),
        ]);
    }

    /** Conclui a revisão. Quem foi marcado para remover vira chamado para a TI. */
    public function complete(Request $request, AccessReview $review, TicketOpener $opener): RedirectResponse
    {
        $user = $request->user();
        abort_unless($review->completed_at === null && $review->canBeDoneBy($user), 403);

        $review->load('items.user');
        $rules = ['notes' => ['nullable', 'string', 'max:5000']];
        foreach ($review->items as $item) {
            $rules["decision.{$item->id}"] = ['required', Rule::in(['manter', 'remover'])];
            $rules["comment.{$item->id}"] = ["required_if:decision.{$item->id},remover", 'nullable', 'string', 'max:255'];
        }
        $data = $request->validate($rules, [
            'decision.*.required' => 'Decida manter ou remover para cada pessoa.',
            'comment.*.required_if' => 'Diga o que remover (ex.: “saiu do setor”, “não usa mais os celulares”).',
        ]);

        $removals = DB::transaction(function () use ($review, $data, $user) {
            foreach ($review->items as $item) {
                $item->update(['decision' => $data['decision'][$item->id], 'comment' => $data['comment'][$item->id] ?? null]);
            }
            $review->update(['completed_at' => now(), 'completed_by' => $user->id, 'notes' => $data['notes'] ?? null]);

            return $review->items->where('decision', 'remover');
        });

        if ($removals->isNotEmpty()) {
            $ticket = $opener->open(
                requester: $user,
                attributes: [
                    'title' => "Revisão de acessos {$review->period} ({$review->groupName()}): remover acessos",
                    'description' => "Na revisão de acessos, {$user->name} pediu para remover:\n\n"
                        .$removals->map(fn ($i) => "- {$i->user->name} ({$i->user->email}): {$i->comment}")->join("\n")
                        ."\n\nDetalhes: ".route('access-reviews.show', $review),
                    'priority' => 'alta',
                ],
                event: 'Aberto pela revisão de acessos',
            );
            $review->update(['ticket_id' => $ticket->id]);
        }

        return redirect()->route('access-reviews.index')->with('status', $removals->isEmpty()
            ? 'Revisão concluída: todos mantidos. Obrigado!'
            : "Revisão concluída. A TI recebeu um chamado para remover o acesso de {$removals->count()} pessoa(s).");
    }

    /** Administrador abre a revisão do trimestre agora (sem esperar o agendador). */
    public function start(Request $request, AccessReviewStarter $starter): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $created = $starter->start();

        return back()->with('status', $created->isEmpty()
            ? 'As revisões deste trimestre já estão abertas.'
            : "{$created->count()} revisão(ões) aberta(s) e os responsáveis avisados por e-mail.");
    }
}
