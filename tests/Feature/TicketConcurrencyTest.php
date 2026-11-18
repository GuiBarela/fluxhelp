<?php

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Cliques simultâneos em "Assumir" / "Fechar" e envio dos avisos pela fila.
 */
class TicketConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_assign_is_refused_when_someone_else_took_the_ticket_meanwhile(): void
    {
        Notification::fake();
        $ana = User::factory()->tecnico()->create();
        $bruno = User::factory()->tecnico()->create();
        $ticket = Ticket::factory()->create(['assignee_id' => $ana->id]);

        // Bruno abriu a tela quando o chamado ainda estava sem responsável.
        $this->actingAs($bruno)
            ->post(route('tickets.assign', $ticket), ['expected_assignee' => ''])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame($ana->id, $ticket->fresh()->assignee_id);
        Notification::assertNothingSent();
    }

    public function test_assign_takes_over_when_the_assignee_is_the_one_shown_on_screen(): void
    {
        Notification::fake();
        $ana = User::factory()->tecnico()->create();
        $bruno = User::factory()->tecnico()->create();
        $ticket = Ticket::factory()->create(['assignee_id' => $ana->id]);

        $this->actingAs($bruno)
            ->post(route('tickets.assign', $ticket), ['expected_assignee' => $ana->id])
            ->assertSessionHas('status', 'Você assumiu este chamado.');

        $this->assertSame($bruno->id, $ticket->fresh()->assignee_id);
    }

    public function test_assign_is_refused_on_a_closed_ticket(): void
    {
        $bruno = User::factory()->tecnico()->create();
        $ticket = Ticket::factory()->status(TicketStatus::Fechado)->create(['assignee_id' => null]);

        $this->actingAs($bruno)
            ->post(route('tickets.assign', $ticket), ['expected_assignee' => ''])
            ->assertSessionHas('error');

        $this->assertNull($ticket->fresh()->assignee_id);
    }

    public function test_closing_twice_closes_once(): void
    {
        $user = User::factory()->create();
        $ticket = Ticket::factory()->status(TicketStatus::Resolvido)->create(['requester_id' => $user->id]);

        $this->actingAs($user)->post(route('tickets.close', $ticket))->assertRedirect();
        $this->actingAs($user)->post(route('tickets.close', $ticket))->assertRedirect();

        $this->assertSame(TicketStatus::Fechado, $ticket->fresh()->status);
        $this->assertSame(1, $ticket->events()->where('description', 'like', 'Solicitante confirmou%')->count());
    }

    public function test_ticket_emails_go_through_the_queue(): void
    {
        Queue::fake();
        $ana = User::factory()->tecnico()->create();
        $bruno = User::factory()->tecnico()->create();
        $ticket = Ticket::factory()->create(['assignee_id' => $ana->id]);

        $this->actingAs($bruno)->post(route('tickets.assign', $ticket))->assertRedirect();

        Queue::assertPushed(SendQueuedNotifications::class, fn ($job) => $job->notification instanceof TicketNotification);
    }
}
