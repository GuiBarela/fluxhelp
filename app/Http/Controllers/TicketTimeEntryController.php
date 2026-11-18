<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\TicketTimeEntry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Apontamento de horas: quanto tempo a equipe gastou em cada chamado.
 */
class TicketTimeEntryController extends Controller
{
    public function store(Request $request, Ticket $ticket): RedirectResponse
    {
        Gate::authorize('logTime', $ticket);

        $data = $request->validate([
            'duration' => ['required', 'string', 'max:20', function (string $attribute, mixed $value, \Closure $fail) {
                $minutes = TicketTimeEntry::parse((string) $value);
                if ($minutes === null || $minutes > 24 * 60) {
                    $fail('Informe o tempo como 45min, 1h30, 1:30 ou 2h (máximo 24h por apontamento).');
                }
            }],
            'worked_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'description' => ['nullable', 'string', 'max:255'],
        ], ['worked_on.before_or_equal' => 'A data não pode ser no futuro.'], ['duration' => 'tempo', 'worked_on' => 'data']);

        $minutes = TicketTimeEntry::parse($data['duration']);

        $ticket->timeEntries()->create([
            'user_id' => $request->user()->id,
            'minutes' => $minutes,
            'worked_on' => $data['worked_on'],
            'description' => $data['description'] ?? null,
        ]);

        return back()->with('status', 'Tempo apontado: '.TicketTimeEntry::format($minutes).'.');
    }

    /** Cada pessoa apaga só os próprios apontamentos (o admin pode apagar qualquer um). */
    public function destroy(Request $request, Ticket $ticket, TicketTimeEntry $timeEntry): RedirectResponse
    {
        abort_unless($timeEntry->user_id === $request->user()->id || $request->user()->isAdmin(), 403);

        $timeEntry->delete();

        return back()->with('status', 'Apontamento removido.');
    }
}
