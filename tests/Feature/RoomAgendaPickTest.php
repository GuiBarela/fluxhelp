<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Clicar/arrastar na agenda para escolher o horário (a interação em si é Alpine;
 * aqui garantimos o que o servidor entrega para ela).
 */
class RoomAgendaPickTest extends TestCase
{
    use RefreshDatabase;

    public function test_today_agenda_lets_people_pick_a_time_on_the_timeline(): void
    {
        Room::factory()->create();

        $this->actingAs(User::factory()->create())->get(route('rooms.index'))
            ->assertOk()
            ->assertSee('Clique ou arraste numa linha vazia para escolher o horário')
            ->assertSee('startPick($event', false)
            ->assertSee('\u0022canBook\u0022:true', false);
    }

    public function test_past_days_cannot_be_picked(): void
    {
        Room::factory()->create();

        $this->actingAs(User::factory()->create())->get(route('rooms.index', ['data' => today()->subDay()->toDateString()]))
            ->assertOk()
            ->assertDontSee('Clique ou arraste numa linha vazia')
            ->assertSee('\u0022canBook\u0022:false', false);
    }
}
