<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

#[Fillable(['room_id', 'user_id', 'title', 'starts_at', 'ends_at', 'notes'])]
class Booking extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Quem reservou ou um admin; reserva que já terminou fica no histórico. */
    public function canBeCancelledBy(User $user): bool
    {
        return ($this->user_id === $user->id || $user->isAdmin()) && $this->ends_at->isFuture();
    }

    /** Duração legível: "45 min", "1h", "1h30". */
    public function durationLabel(): string
    {
        $min = (int) $this->starts_at->diffInMinutes($this->ends_at);
        [$h, $m] = [intdiv($min, 60), $min % 60];

        return $h === 0 ? "{$m} min" : ($m === 0 ? "{$h}h" : sprintf('%dh%02d', $h, $m));
    }

    /** Dados do pop-up de resumo da reserva (tela de salas). */
    public function summary(User $viewer): array
    {
        $owner = $this->user;
        $employee = $owner->employee;
        $room = $this->room;

        return [
            'title' => $this->title,
            'room' => $room->name,
            'roomInfo' => collect([
                $room->kindLabel(),
                $room->capacity ? "{$room->capacity} lugares" : null,
                $room->location,
            ])->filter()->join(' · '),
            'resources' => $room->resources,
            'date' => ucfirst($this->starts_at->translatedFormat('l, d \d\e F \d\e Y')),
            'time' => $this->starts_at->format('H:i').' – '.$this->ends_at->format('H:i'),
            'duration' => $this->durationLabel(),
            'state' => match (true) {
                $this->ends_at->isPast() => 'Encerrada',
                $this->starts_at->isPast() => 'Acontecendo agora',
                default => 'Agendada',
            },
            'by' => $owner->name,
            'dept' => $employee?->department ?? $owner->department,
            'extension' => $employee?->extension,
            'phone' => $employee?->phone,
            'email' => $owner->email,
            'notes' => $this->notes,
            'mine' => $this->user_id === $viewer->id,
            'canCancel' => $this->canBeCancelledBy($viewer),
            'cancelUrl' => route('bookings.destroy', $this),
            'day' => $this->starts_at->toDateString(),
            'dayUrl' => route('rooms.index', ['data' => $this->starts_at->toDateString()]),
            'createdAt' => $this->created_at?->format('d/m/Y \à\s H:i'),
        ];
    }

    /**
     * Reservas que se sobrepõem ao intervalo [início, fim).
     * Duas reuniões "encostadas" (uma termina 10h, outra começa 10h) NÃO conflitam.
     */
    public function scopeOverlapping(Builder $query, int $roomId, Carbon $start, Carbon $end): Builder
    {
        return $query->where('room_id', $roomId)
            ->where('starts_at', '<', $end)
            ->where('ends_at', '>', $start);
    }
}
