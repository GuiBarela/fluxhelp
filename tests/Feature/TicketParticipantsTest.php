<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Avisos para técnicos: atribuição e acompanhamento dos chamados em que participam.
 */
class TicketParticipantsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function kinds(User $user): array
    {
        return Notification::sent($user, TicketNotification::class)->pluck('kind')->all();
    }

    public function test_technician_is_emailed_when_ticket_is_assigned_to_them(): void
    {
        $ana = User::factory()->tecnico()->create();
        $bruno = User::factory()->tecnico()->create();
        $ticket = Ticket::factory()->create(['assignee_id' => $ana->id, 'priority' => 'media']);

        $this->actingAs($ana)->patch(route('tickets.update', $ticket), [
            'status' => 'aberto', 'priority' => 'media', 'assignee_id' => $bruno->id,
        ]);

        $this->assertSame(['atribuido'], $this->kinds($bruno));
        $this->assertSame([], $this->kinds($ana)); // quem fez a ação não recebe
    }

    public function test_previous_assignee_is_told_when_someone_else_takes_over(): void
    {
        $ana = User::factory()->tecnico()->create();
        $bruno = User::factory()->tecnico()->create();
        $ticket = Ticket::factory()->create(['assignee_id' => $ana->id]);

        $this->actingAs($bruno)->post(route('tickets.assign', $ticket));

        Notification::assertSentTo($ana, TicketNotification::class, fn ($n) => $n->kind === 'reatribuido' && str_contains($n->title, 'assumiu'));
        $this->assertSame([], $this->kinds($bruno));
    }

    public function test_technician_who_replied_follows_the_ticket(): void
    {
        $requester = User::factory()->create();
        $ana = User::factory()->tecnico()->create();     // responsável
        $bruno = User::factory()->tecnico()->create();   // ajudou com uma resposta
        $carla = User::factory()->tecnico()->create();   // nunca participou
        $ticket = Ticket::factory()->create(['requester_id' => $requester->id, 'assignee_id' => $ana->id]);

        $this->actingAs($bruno)->post(route('tickets.replies.store', $ticket), ['body' => 'Testei o cabo, está ok.']);

        // Ana (participante) recebe cópia da resposta de Bruno
        Notification::assertSentTo($ana, TicketNotification::class, fn ($n) => $n->kind === 'acompanhamento' && $n->message === 'Testei o cabo, está ok.');
        Notification::fake();

        // Solicitante responde: Ana e Bruno são avisados, Carla não
        $this->actingAs($requester)->post(route('tickets.replies.store', $ticket), ['body' => 'Continua sem funcionar']);

        $this->assertSame(['resposta'], $this->kinds($ana));
        $this->assertSame(['resposta'], $this->kinds($bruno));
        $this->assertSame([], $this->kinds($carla));
    }

    public function test_participants_are_told_when_a_colleague_solves_the_ticket(): void
    {
        $requester = User::factory()->create();
        $ana = User::factory()->tecnico()->create();
        $bruno = User::factory()->tecnico()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $requester->id, 'assignee_id' => $ana->id]);

        $this->actingAs($bruno)->post(route('tickets.replies.store', $ticket), ['body' => 'Troquei a fonte.', 'status' => 'resolvido']);

        $this->assertSame(['resolvido'], $this->kinds($requester));
        Notification::assertSentTo($ana, TicketNotification::class, fn ($n) => $n->kind === 'resolvido_equipe' && str_contains($n->title, 'solucionou'));
        $this->assertSame([], $this->kinds($bruno));
    }

    public function test_status_change_reaches_participants(): void
    {
        $requester = User::factory()->create();
        $ana = User::factory()->tecnico()->create();
        $bruno = User::factory()->tecnico()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $requester->id, 'assignee_id' => $ana->id, 'priority' => 'media']);

        $this->actingAs($bruno)->patch(route('tickets.update', $ticket), ['status' => 'aguardando_usuario', 'priority' => 'media', 'assignee_id' => $ana->id]);

        $this->assertSame(['status'], $this->kinds($requester));
        $this->assertSame(['status'], $this->kinds($ana));
    }

    public function test_without_participants_requester_reply_goes_to_whole_team(): void
    {
        $requester = User::factory()->create();
        $ana = User::factory()->tecnico()->create();
        $bruno = User::factory()->tecnico()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $requester->id]);

        $this->actingAs($requester)->post(route('tickets.replies.store', $ticket), ['body' => 'Alguém pode ver?']);

        $this->assertSame(['resposta'], $this->kinds($ana));
        $this->assertSame(['resposta'], $this->kinds($bruno));
    }

    public function test_participants_list(): void
    {
        $requester = User::factory()->create();
        $ana = User::factory()->tecnico()->create();
        $bruno = User::factory()->tecnico()->create();
        User::factory()->tecnico()->create(); // não participa
        $ticket = Ticket::factory()->create(['requester_id' => $requester->id, 'assignee_id' => $ana->id]);
        $ticket->logEvent($bruno, 'Prioridade alterada');
        $ticket->logEvent($requester, 'Chamado aberto');

        $this->assertEqualsCanonicalizing([$ana->id, $bruno->id], $ticket->participants()->pluck('id')->all());
    }
}
