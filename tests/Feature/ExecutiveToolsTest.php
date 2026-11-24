<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Http\Controllers\PurchaseEmailDecisionController;
use App\Models\Absence;
use App\Models\ActionItem;
use App\Models\Announcement;
use App\Models\Employee;
use App\Models\Goal;
use App\Models\Meeting;
use App\Models\PurchaseRequest;
use App\Models\Sector;
use App\Models\SectorBudget;
use App\Models\User;
use App\Notifications\ActionItemNotification;
use App\Notifications\AnnouncementNotification;
use App\Notifications\BudgetAlertNotification;
use App\Notifications\PurchaseReminderNotification;
use App\Notifications\PurchaseRequestNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Ferramentas da diretoria: orçamento, lembretes e aprovação por e-mail das compras; reuniões, metas, comunicados e ausências. */
class ExecutiveToolsTest extends TestCase
{
    use RefreshDatabase;

    private User $board;

    private User $director;

    private Sector $sector;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        $this->board = User::factory()->withPermissions([...Permission::defaults(), Permission::Executive])->create();
        $this->director = User::factory()->create();
        $this->sector = Sector::factory()->withPermissions()->create(['name' => 'Comercial', 'purchase_approver_id' => $this->director->id]);
    }

    private function pending(float $amount, int $daysAgo = 0): PurchaseRequest
    {
        return PurchaseRequest::factory()->at('aguardando_aprovacao', $daysAgo)->create([
            'sector_id' => $this->sector->id, 'approver_id' => $this->director->id, 'estimated_total' => $amount,
        ]);
    }

    // ---- Compras -------------------------------------------------------------

    public function test_budget_screen_saves_and_alerts_at_80_and_100_percent(): void
    {
        $this->actingAs($this->board)->put(route('budgets.save', ['ano' => now()->year]), ['budgets' => [$this->sector->id => '1000']])->assertRedirect();
        $this->assertSame('1000.00', SectorBudget::firstOrFail()->amount);

        $first = $this->pending(850);
        $this->actingAs($this->director)->get(route('purchases.show', $first))->assertSee('passa a usar')->assertSee('85,0%');
        $this->actingAs($this->director)->post(route('purchases.decide', $first), ['decision' => 'aprovada']);
        Notification::assertSentTo($this->board, BudgetAlertNotification::class, fn ($n) => $n->pct == 85.0);

        $second = $this->pending(300);
        $this->actingAs($this->director)->post(route('purchases.decide', $second), ['decision' => 'aprovada']);
        Notification::assertSentTo($this->board, BudgetAlertNotification::class, fn ($n) => $n->pct >= 100);
        Notification::assertSentToTimes($this->board, BudgetAlertNotification::class, 2);

        $this->actingAs($this->board)->get(route('budgets.index'))->assertOk()->assertSee('Comercial')->assertSee('115,0%');
        $this->actingAs($this->director)->get(route('budgets.index'))->assertForbidden();
    }

    public function test_director_decides_from_the_email_link_without_logging_in(): void
    {
        $purchase = $this->pending(200);
        $link = PurchaseEmailDecisionController::link($purchase, $this->director);

        // A notificação de nova compra leva o link assinado
        $mail = (new PurchaseRequestNotification($purchase, 'nova'))->toMail($this->director);
        $this->assertStringContainsString('/decidir/'.$this->director->id, $mail->actionUrl);

        // Abrir não decide; link adulterado não abre
        $this->get($link)->assertOk()->assertSee('Aprovar e enviar para Compras');
        $this->get(str_replace('/decidir/'.$this->director->id, '/decidir/'.$this->board->id, $link))->assertForbidden();
        $this->assertSame('aguardando_aprovacao', $purchase->fresh()->status);

        // O botão (POST assinado) decide
        $page = $this->get($link)->getContent();
        preg_match('/action="([^"]+)"/', $page, $m);
        $this->post(html_entity_decode($m[1]), ['decision' => 'aprovada'])->assertOk()->assertSee('Aprovada e enviada para Compras');

        $purchase->refresh();
        $this->assertSame('aprovada', $purchase->status);
        $this->assertSame($this->director->id, $purchase->decided_by);
        $this->assertStringContainsString('pelo e-mail', $purchase->events()->first()->note);

        // Usar o link de novo só mostra que já foi decidida
        $this->get($link)->assertOk()->assertSee('não está mais aguardando');
    }

    public function test_reminders_for_stalled_purchases(): void
    {
        $buyer = User::factory()->withPermissions([Permission::Purchasing])->create();
        $old = $this->pending(100, 3);
        $this->pending(100, 0); // recente: não lembra
        PurchaseRequest::factory()->at('em_cotacao', 9)->create(['sector_id' => $this->sector->id]);

        $this->artisan('compras:lembretes')->assertSuccessful();
        Notification::assertSentTo($this->director, PurchaseReminderNotification::class, fn ($n) => $n->kind === 'aprovar' && $n->items->pluck('id')->all() === [$old->id]);
        Notification::assertNotSentTo($buyer, PurchaseReminderNotification::class);

        $this->artisan('compras:lembretes', ['--semanal' => true])->assertSuccessful();
        Notification::assertSentTo($buyer, PurchaseReminderNotification::class, fn ($n) => $n->kind === 'compras' && $n->items->count() === 1);
    }

    // ---- Reuniões ------------------------------------------------------------

    public function test_meeting_with_tasks_notifies_and_tracks_completion(): void
    {
        $secretary = User::factory()->withPermissions([...Permission::defaults(), Permission::Meetings])->create();
        $ana = User::factory()->create(['name' => 'Ana']);

        $this->actingAs($secretary)->post(route('meetings.store'), [
            'title' => 'Diretoria novembro', 'held_at' => now()->format('Y-m-d H:i'),
            'participants' => [$ana->id, $secretary->id], 'decisions' => "Trocar notebooks\nAdiar reajuste",
            'tasks' => [
                ['title' => 'Cotar notebooks', 'responsible_id' => $ana->id, 'due_date' => today()->addDay()->format('Y-m-d')],
                ['title' => '', 'responsible_id' => '', 'due_date' => ''], // em branco: ignorada
            ],
            'send_minutes' => '1',
        ])->assertRedirect();

        $meeting = Meeting::firstOrFail();
        $task = ActionItem::firstOrFail();
        $this->assertSame(['Trocar notebooks', 'Adiar reajuste'], $meeting->decisionList());
        Notification::assertSentTo($ana, ActionItemNotification::class, fn ($n) => $n->kind === 'nova');

        // Ana vê a reunião (tem tarefa) e conclui; quem registrou fica sabendo
        $this->actingAs($ana)->get(route('meetings.show', $meeting))->assertOk()->assertSee('Cotar notebooks');
        $this->actingAs(User::factory()->create())->get(route('meetings.show', $meeting))->assertForbidden();
        $this->actingAs($ana)->patch(route('meetings.tasks.update', $task), ['status' => 'concluida', 'done_note' => '3 cotações'])->assertRedirect();
        $this->assertSame('concluida', $task->fresh()->status);
        Notification::assertSentTo($secretary, ActionItemNotification::class, fn ($n) => $n->kind === 'concluida');

        // Lembrete: só pendentes que vencem hoje/amanhã (ou atrasadas)
        $task->refresh()->update(['status' => 'pendente', 'done_at' => null]);
        $this->artisan('reunioes:lembretes')->assertSuccessful();
        Notification::assertSentTo($ana, ActionItemNotification::class, fn ($n) => $n->kind === 'lembrete');

        $this->actingAs($ana)->get(route('dashboard'))->assertSee('Minhas tarefas')->assertSee('Cotar notebooks');
    }

    // ---- Metas ---------------------------------------------------------------

    public function test_goal_values_and_situations(): void
    {
        $owner = User::factory()->create();
        $sales = Goal::create(['name' => 'Vendas novas', 'sector_id' => $this->sector->id, 'target' => 100, 'responsible_id' => $owner->id]);
        $late = Goal::create(['name' => 'Atrasos', 'direction' => 'menor', 'target' => 5, 'responsible_id' => $this->board->id]);

        // O responsável lança só as dele
        $this->actingAs($owner)->post(route('goals.values'), ['values' => [
            $sales->id => ['actual' => '92'], $late->id => ['actual' => '1'],
        ]])->assertRedirect();
        $this->assertSame('perto', $sales->fresh()->situationFor(now()));
        $this->assertSame('sem_valor', $late->fresh()->situationFor(now()));

        $this->actingAs($this->board)->post(route('goals.values'), ['values' => [$late->id => ['actual' => '7', 'target' => '8']]]);
        $this->assertSame('atingida', $late->fresh()->situationFor(now())); // 7 <= meta ajustada 8

        $this->actingAs($this->board)->get(route('goals.index'))->assertOk()->assertSee('Vendas novas')->assertSee('Perto (90%+)');
        $this->actingAs($owner)->get(route('goals.index'))->assertOk()->assertDontSee('Atrasos');
        $this->actingAs(User::factory()->create())->get(route('goals.index'))->assertForbidden();
    }

    // ---- Comunicados ---------------------------------------------------------

    public function test_announcement_reaches_the_audience_and_tracks_reading(): void
    {
        $hr = User::factory()->withPermissions([...Permission::defaults(), Permission::Announcements])->create();
        $seller = User::factory()->create(['sector_id' => $this->sector->id]);
        $other = User::factory()->create();

        $this->actingAs($hr)->post(route('announcements.store'), [
            'title' => 'Novo horário', 'body' => 'A partir de dezembro, 8h às 17h.', 'audience' => 'setores', 'sectors' => [$this->sector->id], 'requires_ack' => '1',
        ])->assertRedirect();
        $a = Announcement::firstOrFail();

        Notification::assertSentTo($seller, AnnouncementNotification::class);
        Notification::assertNotSentTo($other, AnnouncementNotification::class);

        $this->actingAs($seller)->get(route('dashboard'))->assertSee('Novo horário')->assertSee('Li e estou ciente');
        $this->actingAs($other)->get(route('announcements.show', $a))->assertForbidden();

        $this->actingAs($hr)->get(route('announcements.show', $a))->assertSee('0 de 1');
        $this->actingAs($seller)->post(route('announcements.ack', $a))->assertRedirect();
        $this->actingAs($seller)->get(route('dashboard'))->assertDontSee('Li e estou ciente');
        $this->actingAs($hr)->get(route('announcements.show', $a))->assertSee('1 de 1');
    }

    // ---- Ausências -----------------------------------------------------------

    public function test_absences_warn_when_a_sector_is_short_and_hide_the_reason(): void
    {
        $hr = User::factory()->withPermissions([...Permission::defaults(), Permission::Absences])->create();
        [$a, $b] = Employee::factory()->count(2)->create(['sector_id' => $this->sector->id]);
        Employee::factory()->create(['sector_id' => $this->sector->id]); // setor com 3: limite = 2

        $this->actingAs($hr)->post(route('absences.store'), ['employee_id' => $a->id, 'type' => 'atestado', 'starts_on' => today()->format('Y-m-d'), 'ends_on' => today()->addDays(2)->format('Y-m-d')])
            ->assertSessionMissing('warning');
        $this->actingAs($hr)->post(route('absences.store'), ['employee_id' => $b->id, 'type' => 'ferias', 'starts_on' => today()->addDay()->format('Y-m-d'), 'ends_on' => today()->addDays(10)->format('Y-m-d')])
            ->assertSessionHas('warning', fn ($w) => str_contains($w, '2 de 3'));
        $this->assertSame(2, Absence::count());

        // Colega vê "Ausente", não "Atestado"; diretoria vê o motivo
        $colleague = User::factory()->create();
        $this->actingAs($colleague)->get(route('absences.index'))->assertOk()->assertSee('Ausente')->assertDontSee('Atestado médico');
        $this->actingAs($this->board)->get(route('absences.index'))->assertSee('Atestado médico');
        $this->actingAs($colleague)->get(route('absences.create'))->assertForbidden();
    }

    // ---- Painel da diretoria -------------------------------------------------

    public function test_executive_dashboard_and_pdf_show_the_new_sections(): void
    {
        SectorBudget::create(['sector_id' => $this->sector->id, 'year' => now()->year, 'amount' => 500]);
        $p = $this->pending(600, 3);
        Goal::create(['name' => 'Vendas novas', 'target' => 10]);
        ActionItem::create(['title' => 'Renovar seguro', 'due_date' => today()->subDays(2), 'responsible_id' => $this->director->id]);

        $this->actingAs($this->director)->post(route('purchases.decide', $p), ['decision' => 'aprovada']);

        $this->actingAs($this->board)->get(route('executive.index'))->assertOk()
            ->assertSee('Compras')->assertSee('Orçamento '.now()->year)->assertSee('estouraram o orçamento')
            ->assertSee('Metas de')->assertSee('Renovar seguro')->assertSee('tarefa(s) de reunião atrasada(s)');

        $pdf = $this->actingAs($this->board)->get(route('executive.pdf'))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }
}
