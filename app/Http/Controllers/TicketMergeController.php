<?php

namespace App\Http\Controllers;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Services\TicketNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Mescla um chamado duplicado em outro (ex.: três pessoas abriram "internet caiu").
 * O duplicado é fechado e aponta para o principal; quem o abriu (e seus acompanhantes)
 * passa a acompanhar o principal; o texto dele vira nota interna no principal.
 */
class TicketMergeController extends Controller
{
    public function __construct(private TicketNotifier $notifier) {}

    public function store(Request $request, Ticket $ticket): RedirectResponse
    {
        Gate::authorize('manage', $ticket);

        $request->validate(['target' => ['required', 'string', 'max:20']], [], ['target' => 'chamado']);
        $target = Ticket::findByNumber($request->input('target'));

        $error = match (true) {
            $target === null => 'Chamado não encontrado. Informe o número (ex.: 42 ou #00042).',
            $target->id === $ticket->id => 'Informe outro chamado: não dá para mesclar o chamado nele mesmo.',
            $ticket->status->isFinal() => 'Este chamado já está encerrado.',
            $target->status->isFinal() => "O chamado {$target->number} está encerrado. Escolha um chamado em aberto.",
            $target->isAwaitingApproval() => "O chamado {$target->number} ainda aguarda aprovação.",
            $target->merged_into_id !== null => "O chamado {$target->number} já foi mesclado em outro.",
            default => null,
        };

        if ($error) {
            return back()->withErrors(['target' => $error])->withInput();
        }

        $user = $request->user();

        $merged = DB::transaction(function () use ($ticket, $target, $user) {
            $source = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            if ($source->status->isFinal()) {
                return false; // clique duplo
            }

            $source->merged_into_id = $target->id;
            $source->transitionTo(TicketStatus::Fechado);
            $source->save();
            $source->logEvent($user, "Mesclado no chamado {$target->number} (mesmo assunto)");

            // Quem abriu o duplicado e os acompanhantes dele passam a acompanhar o principal.
            $people = $source->watchers()->pluck('users.id')->push($source->requester_id)
                ->reject(fn (int $id) => $id === $target->requester_id)
                ->unique()->values();
            $target->watchers()->syncWithoutDetaching($people->all());

            $source->loadMissing('requester');
            $target->replies()->create([
                'user_id' => $user->id,
                'body' => "Chamado {$source->number} mesclado aqui. {$source->requester->name} escreveu:\n\n{$source->title}\n{$source->description}",
                'is_internal' => true,
                'via' => 'web',
            ]);
            $target->logEvent($user, "Chamado {$source->number} ({$source->requester->name}) mesclado aqui");
            $target->touch();

            return true;
        });

        if ($merged) {
            $this->notifier->merged($ticket->refresh(), $target->refresh(), $user);
        }

        return redirect()->route('tickets.show', $target)
            ->with('status', "Chamado {$ticket->number} mesclado neste. Quem abriu passou a acompanhar.");
    }
}
