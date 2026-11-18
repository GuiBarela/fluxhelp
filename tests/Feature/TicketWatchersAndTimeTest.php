<?php

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\TicketTimeEntry;
use App\Models\User;
use App\Notifications\TicketNotification;
use App\Services\InboundEmail\InboundEmailProcessor;
use App\Services\InboundEmail\InboundMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class TicketWatchersAndTimeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    // ---- Acompanhantes (CC) -----------------------------------------------

    public function test_requester_can_add_watchers_when_opening_and_they_get_updates(): void
    {
        $requester = User::factory()->create();
        $boss = User::factory()->create();
        $tech = User::factory()->tecnico()->create();

        $this->actingAs($requester)->post('/chamados', [
            'title' => 'Notebook novo', 'description' => 'Preciso de um notebook', 'priority' => 'media',
            'category_id' => Category::factory()->create()->id, 'watchers' => [$boss->id, $requester->id],
        ])->assertRedirect();

        $ticket = Ticket::firstOrFail();
        $this->assertSame([$boss->id], $ticket->watchers->pluck('id')->all()); // quem abriu não vira acompanhante
        Notification::assertSentTo($boss, TicketNotification::class, fn ($n) => $n->kind === 'acompanhante');

        // Acompanhante vê o chamado e recebe a resposta da TI
        $this->actingAs($boss)->get(route('tickets.show', $ticket))->assertOk();
        $this->actingAs($boss)->get('/chamados')->assertSee('Notebook novo');

        $this->actingAs($tech)->post(route('tickets.replies.store', $ticket), ['body' => 'Separando o equipamento.']);
        Notification::assertSentTo($boss, TicketNotification::class, fn ($n) => $n->kind === 'resposta');
        Notification::assertSentTo($requester, TicketNotification::class, fn ($n) => $n->kind === 'resposta');
    }

    public function test_watcher_reply_reaches_the_team_and_the_requester(): void
    {
        $requester = User::factory()->create();
        $watcher = User::factory()->create();
        $tech = User::factory()->tecnico()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $requester->id, 'assignee_id' => $tech->id]);
        $ticket->watchers()->attach($watcher);

        $this->actingAs($watcher)->post(route('tickets.replies.store', $ticket), ['body' => 'Também acontece comigo.'])->assertRedirect();

        Notification::assertSentTo($tech, TicketNotification::class);
        Notification::assertSentTo($requester, TicketNotification::class);
        Notification::assertNotSentTo($watcher, TicketNotification::class);
    }

    public function test_watchers_can_be_added_and_removed_on_the_ticket_page(): void
    {
        $requester = User::factory()->create();
        $colleague = User::factory()->create();
        $stranger = User::factory()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $requester->id]);

        $this->actingAs($stranger)->post(route('tickets.watchers.store', $ticket), ['user_id' => $stranger->id])->assertForbidden();
        $this->actingAs($requester)->post(route('tickets.watchers.store', $ticket), ['user_id' => $requester->id])
            ->assertSessionHasErrors(['user_id' => 'Quem abriu o chamado já recebe as atualizações.']);

        $this->actingAs($requester)->post(route('tickets.watchers.store', $ticket), ['user_id' => $colleague->id])->assertRedirect();
        $this->assertTrue($ticket->watchers()->whereKey($colleague->id)->exists());

        // O próprio acompanhante pode sair
        $this->actingAs($colleague)->delete(route('tickets.watchers.destroy', [$ticket, $colleague]))->assertRedirect(route('tickets.index'));
        $this->assertFalse($ticket->watchers()->exists());
    }

    public function test_watcher_can_reply_by_email(): void
    {
        $watcher = User::factory()->create(['email' => 'gestor@empresa.test']);
        $ticket = Ticket::factory()->create();
        $ticket->watchers()->attach($watcher);

        $result = app(InboundEmailProcessor::class)->process(new InboundMessage(
            messageId: 'cc-1@mail.test', fromEmail: 'gestor@empresa.test', fromName: null,
            subject: "RE: [Chamado {$ticket->number}]", text: 'Aprovo a compra.',
        ));

        $this->assertSame('registrado', $result['status']);
    }

    // ---- Apontamento de horas ---------------------------------------------

    #[TestWith(['1h30', 90])]
    #[TestWith(['1:30', 90])]
    #[TestWith(['45min', 45])]
    #[TestWith(['45', 45])]
    #[TestWith(['2h', 120])]
    #[TestWith(['1,5h', 90])]
    #[TestWith(['abc', null])]
    #[TestWith(['0', null])]
    public function test_duration_input_is_understood(string $input, ?int $minutes): void
    {
        $this->assertSame($minutes, TicketTimeEntry::parse($input));
    }

    public function test_staff_logs_time_and_only_owner_or_admin_removes_it(): void
    {
        $tech = User::factory()->tecnico()->create();
        $other = User::factory()->tecnico()->create();
        $ticket = Ticket::factory()->create();

        $this->actingAs($tech)->post(route('tickets.time.store', $ticket), [
            'duration' => '1h30', 'worked_on' => today()->toDateString(), 'description' => 'Troca de HD',
        ])->assertSessionHas('status', 'Tempo apontado: 1h30.');

        $entry = $ticket->timeEntries()->firstOrFail();
        $this->assertSame(90, $entry->minutes);

        $this->actingAs($tech)->post(route('tickets.time.store', $ticket), ['duration' => 'muito', 'worked_on' => today()->toDateString()])
            ->assertSessionHasErrors('duration');
        $this->actingAs($tech)->post(route('tickets.time.store', $ticket), ['duration' => '1h', 'worked_on' => today()->addDay()->toDateString()])
            ->assertSessionHasErrors(['worked_on' => 'A data não pode ser no futuro.']);

        $this->actingAs($other)->delete(route('tickets.time.destroy', [$ticket, $entry]))->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->delete(route('tickets.time.destroy', [$ticket, $entry]))->assertRedirect();
        $this->assertModelMissing($entry);
    }

    public function test_requesters_cannot_log_time_or_see_it(): void
    {
        $requester = User::factory()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $requester->id]);

        $this->actingAs($requester)->post(route('tickets.time.store', $ticket), ['duration' => '1h', 'worked_on' => today()->toDateString()])->assertForbidden();
        $this->actingAs($requester)->get(route('tickets.show', $ticket))->assertOk()->assertDontSee('Apontar tempo');
    }

    public function test_time_can_be_logged_together_with_a_reply_and_shows_in_report(): void
    {
        $tech = User::factory()->tecnico()->create(['name' => 'Ana Técnica']);
        $ticket = Ticket::factory()->create();

        $this->actingAs($tech)->post(route('tickets.replies.store', $ticket), ['body' => 'Feito', 'time_spent' => '30min', 'status' => TicketStatus::Resolvido->value]);

        $this->assertSame(30, $ticket->timeEntries()->sum('minutes'));
        $this->actingAs(User::factory()->admin()->create())->get(route('admin.reports.index'))
            ->assertOk()->assertSee('Horas apontadas no período')->assertSee('Ana Técnica');
    }
}
