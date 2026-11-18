<?php

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\TicketReply;
use App\Models\User;
use App\Notifications\TicketNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TicketTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');

        // Quarta-feira às 10h: dentro do expediente, para o prazo (SLA) ser previsível.
        $this->travelTo(Carbon::parse('2026-11-18 10:00:00'));
    }

    public function test_user_can_open_ticket_with_attachment_and_staff_is_notified(): void
    {
        $user = User::factory()->create();
        $tech = User::factory()->tecnico()->create();
        $category = Category::factory()->create();

        $response = $this->actingAs($user)->post('/chamados', [
            'title' => 'Impressora não imprime',
            'description' => 'Fica com a luz piscando.',
            'category_id' => $category->id,
            'priority' => 'alta',
            'attachments' => [UploadedFile::fake()->image('foto.jpg')],
        ]);

        $ticket = Ticket::firstOrFail();
        $response->assertRedirect(route('tickets.show', $ticket));

        $this->assertSame($user->id, $ticket->requester_id);
        $this->assertSame(TicketStatus::Aberto, $ticket->status);
        $this->assertEqualsWithDelta(now()->addHours(8)->timestamp, $ticket->due_at->timestamp, 5);
        $this->assertCount(1, $ticket->attachments);
        Storage::disk('local')->assertExists($ticket->attachments->first()->path);
        Notification::assertSentTo($tech, TicketNotification::class);
    }

    public function test_user_only_sees_own_tickets(): void
    {
        $user = User::factory()->create();
        $mine = Ticket::factory()->create(['requester_id' => $user->id, 'title' => 'Meu chamado']);
        $other = Ticket::factory()->create(['title' => 'Chamado de outra pessoa']);

        $this->actingAs($user)->get('/chamados')
            ->assertOk()
            ->assertSee('Meu chamado')
            ->assertDontSee('Chamado de outra pessoa');

        $this->actingAs($user)->get(route('tickets.show', $mine))->assertOk();
        $this->actingAs($user)->get(route('tickets.show', $other))->assertForbidden();
    }

    public function test_staff_sees_all_tickets(): void
    {
        $tech = User::factory()->tecnico()->create();
        $ticket = Ticket::factory()->create(['title' => 'Chamado qualquer']);

        $this->actingAs($tech)->get('/chamados')->assertOk()->assertSee('Chamado qualquer');
        $this->actingAs($tech)->get(route('tickets.show', $ticket))->assertOk();
    }

    public function test_internal_note_is_hidden_from_requester(): void
    {
        $user = User::factory()->create();
        $tech = User::factory()->tecnico()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $user->id]);

        $this->actingAs($tech)->post(route('tickets.replies.store', $ticket), [
            'body' => 'Segredo da equipe',
            'is_internal' => '1',
        ])->assertRedirect();

        $this->assertTrue(TicketReply::first()->is_internal);
        Notification::assertNotSentTo($user, TicketNotification::class);

        $this->actingAs($user)->get(route('tickets.show', $ticket))->assertDontSee('Segredo da equipe');
        $this->actingAs($tech)->get(route('tickets.show', $ticket))->assertSee('Segredo da equipe');
    }

    public function test_user_cannot_create_internal_notes_or_change_status(): void
    {
        $user = User::factory()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $user->id]);

        $this->actingAs($user)->post(route('tickets.replies.store', $ticket), [
            'body' => 'Oi',
            'is_internal' => '1',
            'status' => 'fechado',
        ]);

        $this->assertFalse(TicketReply::first()->is_internal);
        $this->assertSame(TicketStatus::Aberto, $ticket->fresh()->status);
    }

    public function test_first_staff_reply_assigns_and_starts_ticket(): void
    {
        $tech = User::factory()->tecnico()->create();
        $ticket = Ticket::factory()->create();

        $this->actingAs($tech)->post(route('tickets.replies.store', $ticket), ['body' => 'Verificando']);

        $ticket->refresh();
        $this->assertSame($tech->id, $ticket->assignee_id);
        $this->assertSame(TicketStatus::EmAndamento, $ticket->status);
        Notification::assertSentTo($ticket->requester, TicketNotification::class);
    }

    public function test_requester_reply_reopens_waiting_ticket(): void
    {
        $user = User::factory()->create();
        $tech = User::factory()->tecnico()->create();
        $ticket = Ticket::factory()->status(TicketStatus::AguardandoUsuario)->create([
            'requester_id' => $user->id,
            'assignee_id' => $tech->id,
        ]);

        $this->actingAs($user)->post(route('tickets.replies.store', $ticket), ['body' => 'Segue a informação']);

        $this->assertSame(TicketStatus::EmAndamento, $ticket->fresh()->status);
        Notification::assertSentTo($tech, TicketNotification::class);
    }

    public function test_closed_ticket_cannot_receive_replies(): void
    {
        $user = User::factory()->create();
        $ticket = Ticket::factory()->status(TicketStatus::Fechado)->create(['requester_id' => $user->id]);

        $this->actingAs($user)->post(route('tickets.replies.store', $ticket), ['body' => 'Oi'])->assertForbidden();
    }

    public function test_requester_can_close_resolved_ticket(): void
    {
        $user = User::factory()->create();
        $ticket = Ticket::factory()->status(TicketStatus::Resolvido)->create(['requester_id' => $user->id]);

        $this->actingAs($user)->post(route('tickets.close', $ticket))->assertRedirect();

        $this->assertSame(TicketStatus::Fechado, $ticket->fresh()->status);
        $this->assertNotNull($ticket->fresh()->closed_at);
    }

    public function test_only_staff_can_manage_ticket(): void
    {
        $user = User::factory()->create();
        $tech = User::factory()->tecnico()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $user->id, 'priority' => 'baixa']);

        $payload = ['status' => 'resolvido', 'priority' => 'urgente', 'category_id' => $ticket->category_id, 'assignee_id' => $tech->id];

        $this->actingAs($user)->patch(route('tickets.update', $ticket), $payload)->assertForbidden();
        $this->actingAs($user)->post(route('tickets.assign', $ticket))->assertForbidden();

        $this->actingAs($tech)->patch(route('tickets.update', $ticket), $payload)->assertRedirect();

        $ticket->refresh();
        $this->assertSame(TicketStatus::Resolvido, $ticket->status);
        $this->assertNotNull($ticket->resolved_at);
        $this->assertSame($tech->id, $ticket->assignee_id);
        $this->assertSame(4, (int) round($ticket->created_at->diffInHours($ticket->due_at)));
        $this->assertGreaterThanOrEqual(3, $ticket->events()->count());
        Notification::assertSentTo($user, TicketNotification::class);
    }

    public function test_cannot_assign_ticket_to_regular_user(): void
    {
        $tech = User::factory()->tecnico()->create();
        $user = User::factory()->create();
        $ticket = Ticket::factory()->create();

        $this->actingAs($tech)->patch(route('tickets.update', $ticket), [
            'status' => 'aberto', 'priority' => 'media', 'assignee_id' => $user->id,
        ])->assertSessionHasErrors('assignee_id');
    }

    public function test_attachment_download_is_protected(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $owner->id]);

        $this->actingAs($owner)->post(route('tickets.replies.store', $ticket), [
            'body' => 'Print do erro',
            'attachments' => [UploadedFile::fake()->create('erro.pdf', 100, 'application/pdf')],
        ]);

        $attachment = $ticket->attachments()->firstOrFail();
        $url = route('attachments.download', [$ticket, $attachment]);

        $this->actingAs($owner)->get($url)->assertOk()->assertDownload('erro.pdf');
        $this->actingAs($stranger)->get($url)->assertForbidden();

        // Anexo de outro chamado na URL deste: 404 pelo scopeBindings.
        $otherTicket = Ticket::factory()->create(['requester_id' => $owner->id]);
        $this->actingAs($owner)->get(route('attachments.download', [$otherTicket, $attachment]))->assertNotFound();
    }

    public function test_attachment_rejects_dangerous_files(): void
    {
        $user = User::factory()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $user->id]);

        $this->actingAs($user)->post(route('tickets.replies.store', $ticket), [
            'body' => 'x',
            'attachments' => [UploadedFile::fake()->create('shell.php', 1, 'application/x-php')],
        ])->assertSessionHasErrors('attachments.0');
    }

    public function test_dashboard_renders_for_each_role(): void
    {
        Ticket::factory(3)->create();

        foreach ([User::factory()->create(), User::factory()->tecnico()->create(), User::factory()->admin()->create()] as $u) {
            $this->actingAs($u)->get('/painel')->assertOk();
        }
    }
}
