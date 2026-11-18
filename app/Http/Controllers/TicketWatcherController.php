<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Acompanhantes (CC) de um chamado: recebem as atualizações e podem responder.
 */
class TicketWatcherController extends Controller
{
    public function store(Request $request, Ticket $ticket): RedirectResponse
    {
        Gate::authorize('manageWatchers', $ticket);

        $data = $request->validate([
            'user_id' => ['required', Rule::exists('users', 'id')->where('active', true), Rule::notIn([$ticket->requester_id])],
        ], ['user_id.not_in' => 'Quem abriu o chamado já recebe as atualizações.'], ['user_id' => 'acompanhante']);

        $watcher = User::findOrFail($data['user_id']);
        $ticket->watchers()->syncWithoutDetaching([$watcher->id]);
        $ticket->logEvent($request->user(), "{$watcher->name} incluído(a) como acompanhante");

        rescue(fn () => $watcher->notify(new TicketNotification(
            ticket: $ticket,
            kind: 'acompanhante',
            title: "Você acompanha o chamado {$ticket->number}",
            intro: "{$request->user()->name} incluiu você como acompanhante. Você receberá as atualizações deste chamado.",
            message: $ticket->description,
            messageAuthor: $ticket->requester->name,
        )), report: true);

        return back()->with('status', "{$watcher->name} agora acompanha o chamado.");
    }

    public function destroy(Request $request, Ticket $ticket, User $user): RedirectResponse
    {
        // Quem acompanha pode sair sozinho; incluir/remover outros segue a regra normal.
        if (! $user->is($request->user())) {
            Gate::authorize('manageWatchers', $ticket);
        }

        $ticket->watchers()->detach($user->id);
        $ticket->logEvent($request->user(), "{$user->name} deixou de acompanhar o chamado");

        return $user->is($request->user()) && ! $request->user()->can('view', $ticket)
            ? redirect()->route('tickets.index')->with('status', 'Você deixou de acompanhar o chamado.')
            : back()->with('status', "{$user->name} removido(a) dos acompanhantes.");
    }
}
