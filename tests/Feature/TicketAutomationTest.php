<?php

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Models\Category;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class TicketAutomationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo(Carbon::parse('2026-11-18 10:00')); // quarta, em expediente
    }

    private function openTicket(Category $category): Ticket
    {
        $this->actingAs(User::factory()->create())->post('/chamados', [
            'title' => 'Impressora', 'description' => 'Não imprime', 'category_id' => $category->id, 'priority' => 'media',
        ])->assertRedirect();

        return Ticket::latest('id')->firstOrFail();
    }

    // ---- Atribuição automática -------------------------------------------

    public function test_fixed_rule_sends_new_tickets_to_the_chosen_technician(): void
    {
        $bruno = User::factory()->tecnico()->create(['name' => 'Bruno']);
        User::factory()->tecnico()->create();
        $category = Category::factory()->create(['assignment_mode' => 'fixo', 'default_assignee_id' => $bruno->id]);

        $ticket = $this->openTicket($category);

        $this->assertSame($bruno->id, $ticket->assignee_id);
        $this->assertTrue($ticket->events()->where('description', 'like', 'Atribuído automaticamente a Bruno%')->exists());
        Notification::assertSentTo($bruno, TicketNotification::class, fn ($n) => $n->kind === 'atribuido');
    }

    public function test_balanced_rule_picks_who_has_fewer_open_tickets(): void
    {
        $busy = User::factory()->tecnico()->create();
        $free = User::factory()->tecnico()->create();
        Ticket::factory()->count(2)->create(['assignee_id' => $busy->id]);
        Ticket::factory()->status(TicketStatus::Fechado)->count(5)->create(['assignee_id' => $free->id]); // fechados não contam
        $category = Category::factory()->create(['assignment_mode' => 'equilibrado']);

        $this->assertSame($free->id, $this->openTicket($category)->assignee_id);
    }

    public function test_manual_rule_or_inactive_technician_leaves_ticket_unassigned(): void
    {
        $gone = User::factory()->tecnico()->inactive()->create();

        $this->assertNull($this->openTicket(Category::factory()->create())->assignee_id);
        $this->assertNull($this->openTicket(Category::factory()->create(['assignment_mode' => 'fixo', 'default_assignee_id' => $gone->id]))->assignee_id);
    }

    public function test_categories_screen_saves_rules_for_all_at_once(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $tech = User::factory()->tecnico()->create();
        [$a, $b] = Category::factory()->count(2)->create();

        $this->actingAs($admin)->put(route('admin.categories.save'), ['categories' => [
            $a->id => ['name' => $a->name, 'active' => '1', 'assignment_mode' => 'fixo', 'default_assignee_id' => $tech->id],
            $b->id => ['name' => $b->name, 'active' => '1', 'assignment_mode' => 'equilibrado'],
        ]])->assertSessionHas('status', '2 categoria(s) atualizada(s).');

        $this->assertSame($tech->id, $a->fresh()->default_assignee_id);
        $this->assertSame('equilibrado', $b->fresh()->assignment_mode);

        $this->actingAs($admin)->put(route('admin.categories.save'), ['categories' => [
            $a->id => ['name' => $a->name, 'assignment_mode' => 'fixo', 'default_assignee_id' => ''],
        ]])->assertSessionHasErrors(["categories.{$a->id}.default_assignee_id" => 'Escolha o técnico que vai receber os chamados desta categoria.']);
    }

    // ---- Avisos de prazo e escalonamento ----------------------------------

    public function test_technician_is_warned_before_the_deadline_only_once(): void
    {
        $tech = User::factory()->tecnico()->create();
        $ticket = Ticket::factory()->create(['assignee_id' => $tech->id, 'priority' => 'urgente']); // vence 14h

        $this->travelTo(Carbon::parse('2026-11-18 12:30'));
        $this->artisan('chamados:automacoes')->assertSuccessful();
        Notification::assertNothingSent();

        $this->travelTo(Carbon::parse('2026-11-18 13:15')); // 45 min antes (aviso padrão: 60)
        $this->artisan('chamados:automacoes');
        $this->artisan('chamados:automacoes');

        Notification::assertSentToTimes($tech, TicketNotification::class, 1);
        $this->assertNotNull($ticket->fresh()->sla_warned_at);
    }

    public function test_breached_deadline_is_escalated_to_admins(): void
    {
        $tech = User::factory()->tecnico()->create();
        $admin = User::factory()->superAdmin()->create();
        $ticket = Ticket::factory()->create(['assignee_id' => $tech->id, 'priority' => 'urgente']);

        $this->travelTo(Carbon::parse('2026-11-18 15:00'));
        $this->artisan('chamados:automacoes');

        Notification::assertSentTo($tech, TicketNotification::class, fn ($n) => $n->kind === 'atrasado');
        Notification::assertSentTo($admin, TicketNotification::class, fn ($n) => $n->kind === 'atrasado');
        $this->assertNotNull($ticket->fresh()->sla_breached_at);

        Setting::put('automacao.escalar_atraso', false);
        $other = Ticket::factory()->create(['assignee_id' => $tech->id, 'priority' => 'urgente', 'due_at' => now()->subHour()]);
        Notification::fake();
        $this->artisan('chamados:automacoes');
        Notification::assertNotSentTo($admin, TicketNotification::class);
        $this->assertNotNull($other->fresh()->sla_breached_at);
    }

    public function test_paused_tickets_are_not_warned_or_escalated(): void
    {
        $ticket = Ticket::factory()->create(['priority' => 'urgente']);
        $ticket->transitionTo(TicketStatus::AguardandoUsuario);
        $ticket->save();

        $this->travelTo(Carbon::parse('2026-11-19 10:00'));
        $this->artisan('chamados:automacoes');

        Notification::assertNothingSent();
    }

    // ---- Fechamento automático --------------------------------------------

    public function test_resolved_tickets_without_reply_are_closed_after_configured_days(): void
    {
        $requester = User::factory()->create();
        $old = Ticket::factory()->status(TicketStatus::Resolvido)->create(['requester_id' => $requester->id, 'resolved_at' => now()->subDays(4)]);
        $recent = Ticket::factory()->status(TicketStatus::Resolvido)->create(['resolved_at' => now()->subDay()]);

        $this->artisan('chamados:automacoes');

        $this->assertSame(TicketStatus::Fechado, $old->fresh()->status);
        $this->assertSame(TicketStatus::Resolvido, $recent->fresh()->status);
        Notification::assertSentTo($requester, TicketNotification::class, fn ($n) => $n->kind === 'fechado');

        Setting::put('automacao.fechar_apos_dias', 0); // desligado
        $this->travelTo(now()->addDays(10));
        $this->artisan('chamados:automacoes');
        $this->assertSame(TicketStatus::Resolvido, $recent->fresh()->status);
    }
}
