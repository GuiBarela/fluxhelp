<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Employee;
use App\Models\Room;
use App\Models\Sector;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoomBookingTest extends TestCase
{
    use RefreshDatabase;

    private function book(User $user, Room $room, string $start, string $end, ?string $date = null)
    {
        return $this->actingAs($user)->post('/salas/reservas', [
            'room_id' => $room->id,
            'title' => 'Reunião',
            'date' => $date ?? today()->addDay()->toDateString(),
            'start' => $start,
            'end' => $end,
        ]);
    }

    public function test_any_user_can_book_and_view_rooms(): void
    {
        $user = User::factory()->create();
        $room = Room::factory()->create(['name' => 'Sala Azul']);

        $this->book($user, $room, '09:00', '10:00')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, Booking::count());

        $this->actingAs($user)->get('/salas?data='.today()->addDay()->toDateString())
            ->assertOk()->assertSee('Sala Azul')->assertSee('Reunião');
    }

    public function test_overlapping_bookings_are_rejected_but_back_to_back_are_allowed(): void
    {
        $room = Room::factory()->create();
        $a = User::factory()->create();
        $b = User::factory()->create();

        $this->book($a, $room, '09:00', '10:00')->assertSessionHasNoErrors();

        $this->book($b, $room, '09:30', '10:30')->assertSessionHasErrors('start');
        $this->book($b, $room, '08:00', '11:00')->assertSessionHasErrors('start');
        $this->book($b, $room, '10:00', '11:00')->assertSessionHasNoErrors(); // encostada: ok

        // Outra sala no mesmo horário: ok
        $this->book($b, Room::factory()->create(), '09:00', '10:00')->assertSessionHasNoErrors();

        $this->assertSame(3, Booking::count());
    }

    public function test_invalid_times_are_rejected(): void
    {
        $room = Room::factory()->create();
        $user = User::factory()->create();

        $this->book($user, $room, '10:00', '09:00')->assertSessionHasErrors('end');
        $this->book($user, $room, '09:00', '10:00', today()->subDay()->toDateString())->assertSessionHasErrors('date');
        $this->book($user, Room::factory()->create(['active' => false]), '09:00', '10:00')->assertSessionHasErrors('room_id');
    }

    public function test_only_owner_or_admin_can_cancel(): void
    {
        $owner = User::factory()->create();
        $booking = Booking::factory()->create(['user_id' => $owner->id]);

        $this->actingAs(User::factory()->create())->delete("/salas/reservas/{$booking->id}")->assertForbidden();
        $this->actingAs(User::factory()->tecnico()->create())->delete("/salas/reservas/{$booking->id}")->assertForbidden();

        $this->actingAs($owner)->delete("/salas/reservas/{$booking->id}")->assertRedirect();
        $this->assertModelMissing($booking);

        $other = Booking::factory()->create();
        $this->actingAs(User::factory()->admin()->create())->delete("/salas/reservas/{$other->id}")->assertRedirect();
        $this->assertModelMissing($other);
    }

    public function test_only_admin_manages_rooms(): void
    {
        $this->actingAs(User::factory()->tecnico()->create())->get('/admin/salas')->assertForbidden();
        $this->actingAs(User::factory()->tecnico()->create())->put('/admin/salas', ['rooms' => []])->assertForbidden();

        $this->actingAs(User::factory()->admin()->create())
            ->put('/admin/salas', ['rooms' => ['new_1' => ['name' => 'Auditório', 'kind' => 'treinamento', 'capacity' => 40, 'active' => 1]]])
            ->assertRedirect('/admin/salas');

        $this->assertSame('treinamento', Room::firstOrFail()->kind);
    }

    private function roomRow(Room $room, array $changes = []): array
    {
        return $changes + [
            'name' => $room->name, 'kind' => $room->kind, 'capacity' => $room->capacity,
            'location' => $room->location, 'resources' => $room->resources, 'active' => $room->active ? 1 : 0,
        ];
    }

    public function test_admin_saves_all_rooms_at_once(): void
    {
        $admin = User::factory()->admin()->create();
        $azul = Room::factory()->create(['name' => 'Sala Azul', 'capacity' => 8]);
        $verde = Room::factory()->create(['name' => 'Sala Verde', 'capacity' => 4]);
        $velha = Room::factory()->create(['name' => 'Sala Velha']);
        Booking::factory()->create(['room_id' => $velha->id, 'starts_at' => now()->subDays(3), 'ends_at' => now()->subDays(3)->addHour()]); // só histórico

        $this->actingAs($admin)->put('/admin/salas', ['rooms' => [
            $azul->id => $this->roomRow($azul, ['capacity' => 10]),
            $verde->id => $this->roomRow($verde, ['name' => 'Sala Verde (2º andar)', 'active' => 0]),
            $velha->id => $this->roomRow($velha, ['_delete' => 1]),
            'new_1' => ['name' => 'Auditório', 'kind' => 'treinamento', 'capacity' => 40, 'active' => 1],
        ]])->assertRedirect('/admin/salas')
            ->assertSessionHas('status', 'Salas salvas: 1 criada, 2 atualizadas, 1 excluída.');

        $this->assertSame(10, $azul->fresh()->capacity);
        $this->assertSame('Sala Verde (2º andar)', $verde->fresh()->name);
        $this->assertFalse($verde->fresh()->active);
        $this->assertModelMissing($velha);
        $this->assertSame(0, Booking::count()); // histórico da sala excluída vai junto
        $this->assertTrue(Room::where('name', 'Auditório')->exists());
    }

    public function test_room_with_future_bookings_cannot_be_deleted_and_nothing_is_saved(): void
    {
        $admin = User::factory()->admin()->create();
        $ocupada = Room::factory()->create(['name' => 'Ocupada']);
        $outra = Room::factory()->create(['name' => 'Outra', 'capacity' => 5]);
        Booking::factory()->create(['room_id' => $ocupada->id]); // amanhã

        $this->actingAs($admin)->put('/admin/salas', ['rooms' => [
            $ocupada->id => $this->roomRow($ocupada, ['_delete' => 1]),
            $outra->id => $this->roomRow($outra, ['capacity' => 99]),
        ]])->assertSessionHasErrors("rooms.{$ocupada->id}._delete");

        $this->assertModelExists($ocupada);
        $this->assertSame(5, $outra->fresh()->capacity); // tudo ou nada
    }

    public function test_bulk_save_validates_every_room(): void
    {
        $admin = User::factory()->admin()->create();
        $a = Room::factory()->create(['name' => 'A']);
        $b = Room::factory()->create(['name' => 'B']);

        $this->actingAs($admin)->put('/admin/salas', ['rooms' => [
            $a->id => $this->roomRow($a, ['name' => 'Igual']),
            $b->id => $this->roomRow($b, ['name' => 'igual']),
            'new_1' => ['name' => '', 'kind' => 'reuniao'],
        ]])->assertSessionHasErrors(["rooms.{$a->id}.name", "rooms.{$b->id}.name", 'rooms.new_1.name']);

        $this->assertSame(['A', 'B'], Room::orderBy('name')->pluck('name')->all());
    }

    public function test_admin_rooms_page_renders(): void
    {
        Room::factory()->create(['name' => 'Sala Azul']);

        $this->actingAs(User::factory()->admin()->create())->get('/admin/salas')->assertOk()
            ->assertSee('Salvar alterações')->assertSee('Sala Azul');
    }

    public function test_booking_summary_for_popup(): void
    {
        $financeiro = Sector::factory()->create(['name' => 'Financeiro']);
        $owner = User::factory()->create(['name' => 'Carla Souza', 'sector_id' => $financeiro->id]);
        Employee::factory()->create(['user_id' => $owner->id, 'extension' => '245', 'sector_id' => $financeiro->id]);
        $room = Room::factory()->create(['name' => 'Sala Azul', 'capacity' => 8, 'resources' => 'TV']);
        $start = now()->addDay()->setTime(9, 0);
        $booking = Booking::factory()->create([
            'room_id' => $room->id, 'user_id' => $owner->id, 'title' => 'Alinhamento',
            'starts_at' => $start, 'ends_at' => $start->copy()->addMinutes(90), 'notes' => 'Trazer o relatório',
        ]);

        $forOwner = $booking->fresh(['room', 'user.employee'])->summary($owner);
        $this->assertSame('Sala Azul', $forOwner['room']);
        $this->assertSame('09:00 – 10:30', $forOwner['time']);
        $this->assertSame('1h30', $forOwner['duration']);
        $this->assertSame('245', $forOwner['extension']);
        $this->assertSame('Agendada', $forOwner['state']);
        $this->assertTrue($forOwner['mine']);
        $this->assertTrue($forOwner['canCancel']);

        $forOther = $booking->summary(User::factory()->create());
        $this->assertFalse($forOther['mine']);
        $this->assertFalse($forOther['canCancel']);
        $this->assertTrue($booking->summary(User::factory()->admin()->create())['canCancel']);
    }

    public function test_room_page_renders_clickable_bookings_with_summary(): void
    {
        $user = User::factory()->create();
        $booking = Booking::factory()->create(['title' => 'Treinamento <ERP>', 'notes' => 'Observação & detalhe']);

        $html = $this->actingAs($user)->get('/salas?data='.$booking->starts_at->toDateString())->assertOk()->getContent();

        $this->assertStringContainsString('@click="show(JSON.parse(', $html);
        $this->assertStringContainsString('role="dialog"', $html);
        $this->assertStringNotContainsString('<ERP>', $html); // título escapado
    }

    public function test_finished_bookings_cannot_be_cancelled(): void
    {
        $owner = User::factory()->create();
        $past = Booking::factory()->create([
            'user_id' => $owner->id,
            'starts_at' => now()->subHours(3), 'ends_at' => now()->subHours(2),
        ]);

        $this->assertSame('Encerrada', $past->summary($owner)['state']);
        $this->actingAs($owner)->delete("/salas/reservas/{$past->id}")->assertForbidden();
        $this->assertModelExists($past);
    }
}
