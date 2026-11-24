<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\TicketStatus;
use App\Models\Category;
use App\Models\Sector;
use App\Models\ServiceItem;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ServiceCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo('2026-11-18 10:00'); // quarta-feira, dentro do expediente
    }

    /** Pessoa de um setor cujo gestor é $manager. */
    private function employeeManagedBy(User $manager): User
    {
        $sector = Sector::factory()->withPermissions()->create(['manager_id' => $manager->id]);

        return User::factory()->create(['sector_id' => $sector->id]);
    }

    private function newHireService(array $attributes = []): ServiceItem
    {
        return ServiceItem::factory()->create($attributes + [
            'name' => 'Novo colaborador',
            'fields' => [
                ['label' => 'Nome completo', 'type' => 'text', 'required' => true, 'options' => []],
                ['label' => 'Equipamento', 'type' => 'select', 'required' => true, 'options' => ['Notebook', 'Desktop']],
                ['label' => 'Precisa de e-mail', 'type' => 'checkbox', 'required' => false, 'options' => []],
            ],
        ]);
    }

    public function test_service_without_approval_goes_straight_to_the_team(): void
    {
        $tech = User::factory()->tecnico()->create();
        $category = Category::factory()->create(['assignment_mode' => 'fixo', 'default_assignee_id' => $tech->id]);
        $item = $this->newHireService(['category_id' => $category->id]);
        $requester = User::factory()->create();

        $this->actingAs($requester)->post(route('service-requests.store', $item), [
            'answers' => ['Maria Souza', 'Notebook', '1'],
            'details' => 'Começa segunda.',
        ])->assertRedirect();

        $ticket = Ticket::firstOrFail();
        $this->assertSame('Novo colaborador: Maria Souza', $ticket->title);
        $this->assertSame(TicketStatus::Aberto, $ticket->status);
        $this->assertSame($tech->id, $ticket->assignee_id);
        $this->assertNotNull($ticket->due_at);
        $this->assertStringContainsString('Equipamento: Notebook', $ticket->description);
        $this->assertStringContainsString('Precisa de e-mail: Sim', $ticket->description);
        $this->assertSame($item->id, $ticket->service_item_id);
    }

    public function test_answers_are_validated_against_the_service_fields(): void
    {
        $item = $this->newHireService();

        $this->actingAs(User::factory()->create())->post(route('service-requests.store', $item), [
            'answers' => ['', 'Impressora'],
        ])->assertSessionHasErrors(['answers.0', 'answers.1']);

        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_cpf_field_checks_the_digits_and_is_saved_formatted(): void
    {
        $item = ServiceItem::factory()->create([
            'fields' => [['label' => 'CPF do colaborador', 'type' => 'cpf', 'required' => true, 'options' => []]],
        ]);
        $requester = User::factory()->create();

        $this->actingAs($requester)->get(route('service-requests.create', $item))->assertOk()->assertSee('000.000.000-00');

        foreach (['123.456.789-00', '111.111.111-11', '1234567890', '123abc45678909'] as $invalid) {
            $this->actingAs($requester)->post(route('service-requests.store', $item), ['answers' => [$invalid]])
                ->assertSessionHasErrors(['answers.0' => 'O cpf do colaborador não é um CPF válido.']);
        }
        $this->assertDatabaseCount('tickets', 0);

        // Sem pontuação também vale; é guardado no formato 000.000.000-00.
        $this->actingAs($requester)->post(route('service-requests.store', $item), ['answers' => ['12345678909']])
            ->assertSessionHasNoErrors();
        $this->assertStringContainsString('CPF do colaborador: 123.456.789-09', Ticket::sole()->description);
    }

    public function test_date_field_rejects_years_with_more_than_four_digits(): void
    {
        $item = ServiceItem::factory()->create([
            'fields' => [['label' => 'Data de admissão', 'type' => 'date', 'required' => true, 'options' => []]],
        ]);
        $requester = User::factory()->create();

        $this->actingAs($requester)->get(route('service-requests.create', $item))->assertSee('max="9999-12-31"', false);

        $this->actingAs($requester)->post(route('service-requests.store', $item), ['answers' => ['20266-11-18']])
            ->assertSessionHasErrors(['answers.0' => 'O campo data de admissão não é uma data válida.']);
        $this->assertDatabaseCount('tickets', 0);

        $this->actingAs($requester)->post(route('service-requests.store', $item), ['answers' => ['2026-12-01']])
            ->assertSessionHasNoErrors();
        $this->assertStringContainsString('Data de admissão: 01/12/2026', Ticket::sole()->description);
    }

    public function test_inactive_service_cannot_be_requested(): void
    {
        $item = $this->newHireService(['active' => false]);

        $this->actingAs(User::factory()->create())->get(route('service-requests.create', $item))->assertNotFound();
    }

    public function test_service_with_approval_waits_for_the_sector_manager_without_sla(): void
    {
        $manager = User::factory()->create();
        $requester = $this->employeeManagedBy($manager);
        $tech = User::factory()->tecnico()->create();
        $item = $this->newHireService()->fill(['requires_approval' => true, 'approver_mode' => 'gestor']);
        $item->save();

        $this->actingAs($requester)->post(route('service-requests.store', $item), [
            'answers' => ['João Lima', 'Desktop'],
        ])->assertRedirect();

        $ticket = Ticket::firstOrFail();
        $this->assertSame(TicketStatus::AguardandoAprovacao, $ticket->status);
        $this->assertSame($manager->id, $ticket->approver_id);
        $this->assertNull($ticket->due_at);
        $this->assertNull($ticket->sla_started_at);

        Notification::assertSentTo($manager, TicketNotification::class, fn ($n) => $n->kind === 'aprovacao');
        Notification::assertNotSentTo($tech, TicketNotification::class);

        // A TI vê, mas não consegue mexer enquanto não for aprovado.
        $this->actingAs($tech)->patch(route('tickets.update', $ticket), ['status' => 'em_andamento'])->assertForbidden();
    }

    public function test_approving_starts_the_sla_assigns_and_notifies(): void
    {
        $manager = User::factory()->create();
        $requester = $this->employeeManagedBy($manager);
        $tech = User::factory()->tecnico()->create();
        $category = Category::factory()->create(['assignment_mode' => 'fixo', 'default_assignee_id' => $tech->id]);
        $item = ServiceItem::factory()->withApproval()->create(['category_id' => $category->id]);
        $this->actingAs($requester)->post(route('service-requests.store', $item), ['answers' => ['Tudo certo']])->assertRedirect();
        $ticket = Ticket::firstOrFail();

        $this->travelTo('2026-11-18 14:00');
        $this->actingAs($manager)->get(route('approvals.index'))->assertOk()->assertSee($ticket->number);
        $this->actingAs($manager)->post(route('approvals.decide', $ticket), ['decision' => 'aprovar'])
            ->assertRedirect(route('approvals.index'));

        $ticket->refresh();
        $this->assertSame(TicketStatus::Aberto, $ticket->status);
        $this->assertSame($manager->id, $ticket->approval_decided_by);
        $this->assertTrue($ticket->sla_started_at->equalTo(now()));
        $this->assertNotNull($ticket->due_at);
        $this->assertSame($tech->id, $ticket->assignee_id);

        Notification::assertSentTo($requester, TicketNotification::class, fn ($n) => $n->kind === 'aprovado');
        Notification::assertSentTo($tech, TicketNotification::class);

        // Não dá para decidir de novo.
        $this->actingAs($manager)->post(route('approvals.decide', $ticket), ['decision' => 'recusar', 'comment' => 'x'])->assertForbidden();
    }

    public function test_rejecting_requires_a_reason_and_closes_the_request(): void
    {
        $manager = User::factory()->create();
        $requester = $this->employeeManagedBy($manager);
        $item = ServiceItem::factory()->withApproval()->create();
        $this->actingAs($requester)->post(route('service-requests.store', $item), ['answers' => ['Algo']]);
        $ticket = Ticket::firstOrFail();

        $this->actingAs($manager)->post(route('approvals.decide', $ticket), ['decision' => 'recusar'])
            ->assertSessionHasErrors('comment');
        $this->assertSame(TicketStatus::AguardandoAprovacao, $ticket->fresh()->status);

        $this->actingAs($manager)->post(route('approvals.decide', $ticket), ['decision' => 'recusar', 'comment' => 'Sem orçamento este mês.'])
            ->assertRedirect();

        $ticket->refresh();
        $this->assertSame(TicketStatus::Recusado, $ticket->status);
        $this->assertNotNull($ticket->closed_at);
        $this->assertSame('Sem orçamento este mês.', $ticket->approval_comment);
        Notification::assertSentTo($requester, TicketNotification::class, fn ($n) => $n->kind === 'recusado');

        // Recusado não aceita respostas.
        $this->actingAs($requester)->post(route('tickets.replies.store', $ticket), ['body' => 'Por favor?'])->assertForbidden();
    }

    public function test_only_the_approver_can_decide(): void
    {
        $manager = User::factory()->create();
        $requester = $this->employeeManagedBy($manager);
        $item = ServiceItem::factory()->withApproval()->create();
        $this->actingAs($requester)->post(route('service-requests.store', $item), ['answers' => ['Algo']]);
        $ticket = Ticket::firstOrFail();

        foreach ([$requester, User::factory()->create(), User::factory()->tecnico()->create(), User::factory()->superAdmin()->create()] as $other) {
            $this->actingAs($other)->post(route('approvals.decide', $ticket), ['decision' => 'aprovar'])->assertForbidden();
        }

        $this->assertSame(TicketStatus::AguardandoAprovacao, $ticket->fresh()->status);
    }

    public function test_admins_approve_when_the_sector_has_no_manager(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $requester = User::factory()->create(); // sem setor, sem gestor
        $item = ServiceItem::factory()->withApproval()->create();

        $this->actingAs($requester)->post(route('service-requests.store', $item), ['answers' => ['Algo']]);
        $ticket = Ticket::firstOrFail();

        $this->assertNull($ticket->approver_id);
        Notification::assertSentTo($admin, TicketNotification::class, fn ($n) => $n->kind === 'aprovacao');

        $this->actingAs($admin)->post(route('approvals.decide', $ticket), ['decision' => 'aprovar'])->assertRedirect();
        $this->assertSame(TicketStatus::Aberto, $ticket->fresh()->status);
    }

    public function test_manager_request_is_approved_automatically(): void
    {
        $manager = User::factory()->create();
        $sector = Sector::factory()->withPermissions()->create(['manager_id' => $manager->id]);
        $manager->update(['sector_id' => $sector->id]);
        $tech = User::factory()->tecnico()->create();
        $category = Category::factory()->create(['assignment_mode' => 'fixo', 'default_assignee_id' => $tech->id]);
        $item = ServiceItem::factory()->withApproval()->create(['category_id' => $category->id]);

        $this->actingAs($manager)->post(route('service-requests.store', $item), ['answers' => ['Algo']])->assertRedirect();

        $ticket = Ticket::firstOrFail();
        $this->assertSame(TicketStatus::Aberto, $ticket->status);
        $this->assertNull($ticket->approver_id);
        $this->assertSame($manager->id, $ticket->approval_decided_by);
        $this->assertNotNull($ticket->approval_decided_at);
        $this->assertSame('Aprovada automaticamente (quem pediu é o aprovador).', $ticket->approval_comment);
        $this->assertNotNull($ticket->due_at); // o prazo já começa a contar
        $this->assertSame($tech->id, $ticket->assignee_id);
        $this->assertTrue($ticket->events()->where('description', 'like', '%aprovada automaticamente%')->exists());

        Notification::assertSentTo($tech, TicketNotification::class);
        Notification::assertNotSentTo($manager, TicketNotification::class, fn ($n) => $n->kind === 'aprovacao');
        $this->assertSame(0, Ticket::awaitingApprovalBy($manager)->count()); // nada pendente para ele
    }

    public function test_admin_request_is_approved_automatically(): void
    {
        $otherAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->superAdmin()->create(); // sem setor, sem gestor
        $item = ServiceItem::factory()->withApproval()->create();

        $this->actingAs($admin)->post(route('service-requests.store', $item), ['answers' => ['Algo']])->assertRedirect();

        $ticket = Ticket::firstOrFail();
        $this->assertSame(TicketStatus::Aberto, $ticket->status);
        $this->assertSame($admin->id, $ticket->approval_decided_by);
        $this->assertSame('Aprovada automaticamente (quem pediu é administrador).', $ticket->approval_comment);
        Notification::assertNotSentTo($otherAdmin, TicketNotification::class, fn ($n) => $n->kind === 'aprovacao');
    }

    public function test_regular_employee_still_waits_for_approval(): void
    {
        $requester = User::factory()->create(); // sem setor: cai para os administradores
        User::factory()->superAdmin()->create();
        $item = ServiceItem::factory()->withApproval()->create();

        $this->actingAs($requester)->post(route('service-requests.store', $item), ['answers' => ['Algo']]);

        $ticket = Ticket::firstOrFail();
        $this->assertSame(TicketStatus::AguardandoAprovacao, $ticket->status);
        $this->assertNull($ticket->approval_decided_by);
    }

    public function test_admin_manages_the_catalog_with_dynamic_fields(): void
    {
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)->post(route('admin.service-items.store'), [
            'name' => 'Acesso a pasta', 'priority' => 'media', 'approver_mode' => 'gestor', 'requires_approval' => '1', 'active' => '1',
            'fields' => [
                ['label' => 'Pasta', 'type' => 'text', 'required' => '1'],
                ['label' => 'Tipo de acesso', 'type' => 'select', 'options' => "Leitura\r\nEscrita\r\n"],
            ],
        ])->assertRedirect(route('admin.service-items.index'));

        $item = ServiceItem::firstOrFail();
        $this->assertTrue($item->requires_approval);
        $this->assertSame(['Leitura', 'Escrita'], $item->fields[1]['options']);
        $this->assertTrue($item->fields[0]['required']);
        $this->assertFalse($item->fields[1]['required']);

        // Lista suspensa sem opções e aprovador específico sem pessoa: erro.
        $this->actingAs($admin)->post(route('admin.service-items.store'), [
            'name' => 'X', 'priority' => 'media', 'approver_mode' => 'usuario',
            'fields' => [['label' => 'Opção', 'type' => 'select', 'options' => '']],
        ])->assertSessionHasErrors(['approver_id', 'fields.0.options']);
    }

    public function test_service_with_requests_cannot_be_deleted(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $used = ServiceItem::factory()->create();
        Ticket::factory()->create(['service_item_id' => $used->id]);
        $unused = ServiceItem::factory()->create();

        $this->actingAs($admin)->delete(route('admin.service-items.destroy', $used))->assertSessionHasErrors('delete');
        $this->actingAs($admin)->delete(route('admin.service-items.destroy', $unused))->assertRedirect();

        $this->assertModelExists($used);
        $this->assertModelMissing($unused);
    }

    public function test_catalog_admin_requires_the_settings_permission(): void
    {
        $this->actingAs(User::factory()->tecnico()->create())->get(route('admin.service-items.index'))->assertForbidden();
        $this->actingAs(User::factory()->withPermissions([Permission::ServiceSettings])->create())
            ->get(route('admin.service-items.index'))->assertOk();
    }

    public function test_catalog_pages_render(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $requester = User::factory()->create();
        $item = $this->newHireService(['requires_approval' => true, 'approver_mode' => 'gestor', 'icon' => '🧑‍💼']);

        $this->actingAs($requester)->get(route('tickets.create'))->assertOk()->assertSee('Novo colaborador');
        $this->actingAs($requester)->get(route('service-requests.create', $item))->assertOk()->assertSee('Equipamento');
        $this->actingAs($requester)->post(route('service-requests.store', $item), ['answers' => ['Ana', 'Notebook']]);
        $ticket = Ticket::firstOrFail();

        $this->actingAs($requester)->get(route('tickets.show', $ticket))->assertOk()->assertSee('Aguardando aprovação');
        $this->actingAs($admin)->get(route('tickets.show', $ticket))->assertOk()->assertSee('Aprovar');
        $this->actingAs($admin)->get(route('admin.service-items.index'))->assertOk()->assertSee('Novo colaborador');
        $this->actingAs($admin)->get(route('admin.service-items.create'))->assertOk();
        $this->actingAs($admin)->get(route('admin.service-items.edit', $item))->assertOk()->assertSee('Equipamento');
        $this->actingAs($admin)->get(route('admin.sectors.index'))->assertOk()->assertSee('Gestor (aprovações)');
    }

    public function test_sector_manager_is_saved_on_the_sectors_screen(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $sector = Sector::factory()->create(['name' => 'Financeiro']);
        $manager = User::factory()->create();

        $this->actingAs($admin)->put(route('admin.sectors.save'), [
            'sectors' => [$sector->id => ['name' => 'Financeiro', 'manager_id' => $manager->id, 'permissions' => ['chamados.abrir']]],
        ])->assertRedirect();

        $this->assertSame($manager->id, $sector->fresh()->manager_id);
    }
}
