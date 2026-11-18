<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Holiday;
use App\Models\RecurringTicket;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RecurringTicketTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo('2026-11-18 10:00'); // quarta-feira
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function rules(): array
    {
        return [
            'diário, hoje já passou → amanhã' => [['frequency' => 'diaria', 'time' => '08:00'], '2026-11-19 08:00'],
            'diário, ainda dá hoje' => [['frequency' => 'diaria', 'time' => '14:30'], '2026-11-18 14:30'],
            'diário útil na sexta pula o fim de semana' => [['frequency' => 'diaria', 'time' => '08:00', 'from' => '2026-11-20 09:00'], '2026-11-23 08:00'],
            'diário com fim de semana' => [['frequency' => 'diaria', 'time' => '08:00', 'business_days_only' => false, 'from' => '2026-11-20 09:00'], '2026-11-21 08:00'],
            'semanal toda segunda' => [['frequency' => 'semanal', 'weekday' => 1], '2026-11-23 08:00'],
            'semanal no sábado, dias úteis → segunda' => [['frequency' => 'semanal', 'weekday' => 6], '2026-11-23 08:00'],
            'mensal dia 5 → mês que vem' => [['frequency' => 'mensal', 'day_of_month' => 5], '2026-12-07 08:00'], // 05/12 é sábado
            'mensal dia 31 em novembro → dia 30' => [['frequency' => 'mensal', 'day_of_month' => 31, 'business_days_only' => false], '2026-11-30 08:00'],
        ];
    }

    #[DataProvider('rules')]
    public function test_next_run_follows_the_rule(array $rule, string $expected): void
    {
        $from = Carbon::parse($rule['from'] ?? now());
        unset($rule['from']);

        $recurring = new RecurringTicket($rule + ['business_days_only' => true, 'time' => '08:00']);

        $this->assertSame($expected, $recurring->nextRunAfter($from)->format('Y-m-d H:i'));
    }

    public function test_holidays_are_skipped_on_business_days_only(): void
    {
        Holiday::create(['date' => '2026-11-19', 'name' => 'Feriado municipal']);
        $recurring = new RecurringTicket(['frequency' => 'diaria', 'time' => '08:00', 'business_days_only' => true]);

        $this->assertSame('2026-11-20 08:00', $recurring->nextRunAfter(now())->format('Y-m-d H:i'));
    }

    public function test_command_opens_due_tickets_once_and_schedules_the_next(): void
    {
        $tech = User::factory()->tecnico()->create();
        $requester = User::factory()->create();
        $recurring = RecurringTicket::factory()->weekly(1)->create([
            'title' => 'Conferir backup', 'requester_id' => $requester->id, 'assignee_id' => $tech->id,
            'category_id' => Category::factory()->create()->id,
        ]);
        $this->assertSame('2026-11-23 08:00', $recurring->next_run_at->format('Y-m-d H:i'));

        // Antes da hora: nada.
        $this->artisan('chamados:recorrentes')->assertSuccessful();
        $this->assertDatabaseCount('tickets', 0);

        // Na hora: abre um chamado; rodar de novo não duplica.
        $this->travelTo('2026-11-23 08:02');
        $this->artisan('chamados:recorrentes')->assertSuccessful();
        $this->artisan('chamados:recorrentes')->assertSuccessful();

        $ticket = Ticket::sole();
        $this->assertSame('Conferir backup', $ticket->title);
        $this->assertSame($requester->id, $ticket->requester_id);
        $this->assertSame($tech->id, $ticket->assignee_id);
        $this->assertSame($recurring->id, $ticket->recurring_ticket_id);
        $this->assertNotNull($ticket->due_at);
        Notification::assertSentTo($tech, TicketNotification::class);

        $recurring->refresh();
        $this->assertSame('2026-11-30 08:00', $recurring->next_run_at->format('Y-m-d H:i'));
        $this->assertNotNull($recurring->last_run_at);
    }

    public function test_after_downtime_only_one_ticket_is_opened(): void
    {
        $recurring = RecurringTicket::factory()->create(['frequency' => 'diaria', 'business_days_only' => false]);

        $this->travelTo('2026-11-25 10:00'); // agendador parado por uma semana
        $this->artisan('chamados:recorrentes')->assertSuccessful();

        $this->assertSame(1, Ticket::count());
        $this->assertSame('2026-11-26 08:00', $recurring->fresh()->next_run_at->format('Y-m-d H:i'));
    }

    public function test_paused_recurrence_does_not_open_tickets(): void
    {
        RecurringTicket::factory()->create(['active' => false]);

        $this->travelTo('2026-11-25 10:00');
        $this->artisan('chamados:recorrentes')->assertSuccessful();

        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_staff_creates_and_edits_a_recurrence(): void
    {
        $tech = User::factory()->tecnico()->create();

        $this->actingAs($tech)->get(route('recurring-tickets.create'))->assertOk();
        $this->actingAs($tech)->post(route('recurring-tickets.store'), [
            'title' => 'Trocar senha do Wi-Fi visitantes', 'description' => 'Gerar e afixar na recepção.',
            'priority' => 'baixa', 'requester_id' => $tech->id, 'assignee_id' => $tech->id,
            'frequency' => 'mensal', 'day_of_month' => 1, 'weekday' => 3, 'time' => '09:00',
            'business_days_only' => '1', 'active' => '1',
        ])->assertRedirect(route('recurring-tickets.index'));

        $recurring = RecurringTicket::sole();
        $this->assertNull($recurring->weekday); // só o campo da frequência escolhida
        $this->assertSame('2026-12-01 09:00', $recurring->next_run_at->format('Y-m-d H:i'));
        $this->assertSame($tech->id, $recurring->created_by);

        $this->actingAs($tech)->get(route('recurring-tickets.index'))->assertOk()->assertSee('Todo dia 1 às 09:00');
        $this->actingAs($tech)->get(route('recurring-tickets.edit', $recurring))->assertOk();

        // Mudar a regra recalcula o próximo.
        $this->actingAs($tech)->put(route('recurring-tickets.update', $recurring), [
            'title' => 'Trocar senha do Wi-Fi visitantes', 'description' => 'x', 'priority' => 'baixa',
            'requester_id' => $tech->id, 'frequency' => 'semanal', 'weekday' => 5, 'time' => '16:00', 'active' => '1',
        ])->assertRedirect();
        $this->assertSame('2026-11-20 16:00', $recurring->fresh()->next_run_at->format('Y-m-d H:i'));
    }

    public function test_validation_requires_the_day_for_the_frequency_and_a_staff_assignee(): void
    {
        $tech = User::factory()->tecnico()->create();

        $this->actingAs($tech)->post(route('recurring-tickets.store'), [
            'title' => 'X', 'description' => 'Y', 'priority' => 'media', 'requester_id' => $tech->id,
            'assignee_id' => User::factory()->create()->id, 'frequency' => 'semanal', 'time' => '25:00',
        ])->assertSessionHasErrors(['weekday', 'assignee_id', 'time']);

        $this->assertDatabaseCount('recurring_tickets', 0);
    }

    public function test_only_staff_manage_recurrences(): void
    {
        $this->actingAs(User::factory()->create())->get(route('recurring-tickets.index'))->assertForbidden();
    }

    public function test_deleting_keeps_the_tickets_already_opened(): void
    {
        $tech = User::factory()->tecnico()->create();
        $recurring = RecurringTicket::factory()->create();
        $ticket = Ticket::factory()->create(['recurring_ticket_id' => $recurring->id]);

        $this->actingAs($tech)->delete(route('recurring-tickets.destroy', $recurring))->assertRedirect();

        $this->assertModelMissing($recurring);
        $this->assertNull($ticket->fresh()->recurring_ticket_id);
    }
}
