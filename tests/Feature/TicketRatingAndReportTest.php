<?php

namespace Tests\Feature;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketRatingAndReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_requester_can_rate_when_closing(): void
    {
        $user = User::factory()->create();
        $ticket = Ticket::factory()->status(TicketStatus::Resolvido)->create(['requester_id' => $user->id]);

        $this->actingAs($user)
            ->post(route('tickets.close', $ticket), ['rating' => 4, 'rating_comment' => '  Rápido e educado. '])
            ->assertSessionHasNoErrors();

        $ticket->refresh();
        $this->assertSame(TicketStatus::Fechado, $ticket->status);
        $this->assertSame(4, $ticket->rating);
        $this->assertSame('Rápido e educado.', $ticket->rating_comment);
        $this->assertNotNull($ticket->rated_at);
        $this->assertTrue($ticket->events()->where('description', 'like', '%avaliação: 4/5%')->exists());
    }

    public function test_rating_is_optional_and_comment_without_rating_is_ignored(): void
    {
        $user = User::factory()->create();
        $ticket = Ticket::factory()->status(TicketStatus::Resolvido)->create(['requester_id' => $user->id]);

        $this->actingAs($user)->post(route('tickets.close', $ticket), ['rating_comment' => 'sem nota'])->assertSessionHasNoErrors();

        $ticket->refresh();
        $this->assertSame(TicketStatus::Fechado, $ticket->status);
        $this->assertNull($ticket->rating);
        $this->assertNull($ticket->rating_comment);
    }

    public function test_rating_must_be_between_one_and_five(): void
    {
        $user = User::factory()->create();
        $ticket = Ticket::factory()->status(TicketStatus::Resolvido)->create(['requester_id' => $user->id]);

        $this->actingAs($user)->post(route('tickets.close', $ticket), ['rating' => 6])->assertSessionHasErrors('rating');

        $this->assertSame(TicketStatus::Resolvido, $ticket->fresh()->status);
    }

    public function test_report_shows_sla_time_and_rating_per_technician(): void
    {
        $this->travelTo('2026-11-18 12:00');
        $admin = User::factory()->admin()->create();
        $ana = User::factory()->tecnico()->create(['name' => 'Ana Técnica']);
        $category = Category::factory()->create(['name' => 'Impressoras']);

        // Dentro do prazo (4h de SLA, resolvido em 2h), nota 5.
        Ticket::factory()->create([
            'assignee_id' => $ana->id, 'category_id' => $category->id, 'priority' => TicketPriority::Urgente,
            'created_at' => '2026-11-10 08:00', 'due_at' => '2026-11-10 12:00', 'resolved_at' => '2026-11-10 10:00',
            'status' => TicketStatus::Fechado, 'rating' => 5, 'rating_comment' => 'Excelente!', 'rated_at' => '2026-11-10 11:00',
        ]);
        // Fora do prazo (resolvido em 6h), nota 3.
        Ticket::factory()->create([
            'assignee_id' => $ana->id, 'category_id' => $category->id, 'priority' => TicketPriority::Urgente,
            'created_at' => '2026-11-11 08:00', 'due_at' => '2026-11-11 12:00', 'resolved_at' => '2026-11-11 14:00',
            'status' => TicketStatus::Resolvido, 'rating' => 3, 'rated_at' => '2026-11-11 15:00',
        ]);
        // Resolvido fora do período filtrado: não entra.
        Ticket::factory()->create([
            'assignee_id' => $ana->id, 'created_at' => '2026-10-01 08:00', 'resolved_at' => '2026-10-01 09:00', 'status' => TicketStatus::Fechado,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.reports.index', ['de' => '2026-11-01', 'ate' => '2026-11-18']))->assertOk();

        $byTechnician = $response->viewData('byTechnician');
        $this->assertSame(['resolved' => 2, 'slaRate' => 50.0, 'avgHours' => 4.0, 'avgRating' => 4.0, 'ratings' => 2], $byTechnician['Ana Técnica']);
        $this->assertSame(2, $response->viewData('byCategory')['Impressoras']['resolved']);
        $response->assertSee('Excelente!');
    }

    public function test_report_is_admin_only(): void
    {
        $tech = User::factory()->tecnico()->create();

        $this->actingAs($tech)->get(route('admin.reports.index'))->assertForbidden();
    }
}
