<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Room;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BookingController extends Controller
{
    /** Janela exibida na linha do tempo do dia. */
    public const DAY_START = 7;

    public const DAY_END = 21;

    public function index(Request $request): View
    {
        $date = rescue(fn () => Carbon::parse($request->input('data', 'today'))->startOfDay(), today(), false);

        $rooms = Room::active()
            ->with(['bookings' => fn ($q) => $q
                ->where('starts_at', '<', $date->copy()->endOfDay())
                ->where('ends_at', '>', $date)
                ->with(['user.sector', 'user.employee.sector'])
                ->orderBy('starts_at')])
            ->orderBy('kind')->orderBy('name')
            ->get();

        // Cada reserva já "conhece" sua sala (usado no resumo do pop-up sem nova consulta).
        $rooms->each(fn (Room $room) => $room->bookings->each->setRelation('room', $room));

        $myBookings = Booking::with(['room', 'user.sector', 'user.employee.sector'])
            ->where('user_id', $request->user()->id)
            ->where('ends_at', '>=', now())
            ->orderBy('starts_at')
            ->limit(10)
            ->get();

        return view('rooms.index', [
            'date' => $date,
            'rooms' => $rooms,
            'myBookings' => $myBookings,
            'dayStart' => self::DAY_START,
            'dayEnd' => self::DAY_END,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'room_id' => ['required', 'exists:rooms,id'],
            'title' => ['required', 'string', 'max:150'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'start' => ['required', 'date_format:H:i'],
            'end' => ['required', 'date_format:H:i', 'after:start'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'end.after' => 'O horário de término deve ser depois do início.',
            'date.after_or_equal' => 'Não é possível reservar em datas passadas.',
        ]);

        $room = Room::active()->find($data['room_id']);
        if (! $room) {
            throw ValidationException::withMessages(['room_id' => 'Esta sala não está disponível para reservas.']);
        }

        $start = Carbon::parse("{$data['date']} {$data['start']}");
        $end = Carbon::parse("{$data['date']} {$data['end']}");

        if ($start->isPast()) {
            throw ValidationException::withMessages(['start' => 'Esse horário já passou.']);
        }

        DB::transaction(function () use ($room, $start, $end, $data, $request) {
            // Trava a sala: duas pessoas reservando o mesmo horário ao mesmo tempo
            // não conseguem passar pela checagem de conflito juntas.
            Room::whereKey($room->id)->lockForUpdate()->first();

            $conflict = Booking::overlapping($room->id, $start, $end)->with('user')->first();
            if ($conflict) {
                throw ValidationException::withMessages([
                    'start' => sprintf(
                        'A sala %s já está reservada das %s às %s (%s – %s).',
                        $room->name, $conflict->starts_at->format('H:i'), $conflict->ends_at->format('H:i'),
                        $conflict->title, $conflict->user->name,
                    ),
                ]);
            }

            Booking::create([
                'room_id' => $room->id,
                'user_id' => $request->user()->id,
                'title' => $data['title'],
                'starts_at' => $start,
                'ends_at' => $end,
                'notes' => $data['notes'] ?? null,
            ]);
        });

        return redirect()->route('rooms.index', ['data' => $start->toDateString()])
            ->with('status', "Sala {$room->name} reservada para {$start->format('d/m')} das {$start->format('H:i')} às {$end->format('H:i')}.");
    }

    /** Quem reservou ou um admin pode cancelar. */
    public function destroy(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($booking->canBeCancelledBy($request->user()), 403);

        $booking->delete();

        return back()->with('status', 'Reserva cancelada.');
    }
}
