<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\ActionItem;
use App\Models\Employee;
use App\Models\ExpenseClaim;
use App\Models\OneOnOne;
use App\Models\Project;
use App\Models\PurchaseRequest;
use App\Models\Sector;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\DelegationNotification;
use App\Notifications\FleetAlertNotification;
use App\Notifications\PurchaseRequestNotification;
use App\Notifications\WeeklyDigestNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Meu setor, caixa única de aprovações, substituto, resumo semanal, 1:1, projetos, fornecedores, frota e menu. */
class ManagerToolsTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private Sector $sector;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->manager = User::factory()->create(['name' => 'Gestora Ana']);
        $this->sector = Sector::factory()->withPermissions()->create(['name' => 'Comercial', 'manager_id' => $this->manager->id, 'purchase_approver_id' => $this->manager->id]);
    }

    public function test_inbox_lists_purchases_and_expenses_and_substitute_can_decide(): void
    {
        $seller = User::factory()->create(['sector_id' => $this->sector->id]);
        $sub = User::factory()->create(['name' => 'Substituto Beto']);
        $purchase = PurchaseRequest::factory()->create(['requester_id' => $seller->id, 'sector_id' => $this->sector->id, 'approver_id' => $this->manager->id, 'title' => 'Cadeiras']);
        $claim = ExpenseClaim::create(['requester_id' => $seller->id, 'sector_id' => $this->sector->id, 'approver_id' => $this->manager->id, 'title' => 'Uber cliente', 'total' => 50]);

        $this->actingAs($this->manager)->get(route('approvals.index'))->assertOk()->assertSee('Cadeiras')->assertSee('Uber cliente');

        // Sem substituição, o Beto não decide
        $this->assertFalse($purchase->canDecide($sub));
        $this->actingAs($this->manager)->post(route('approvals.delegations.store'), [
            'delegate_id' => $sub->id, 'starts_on' => today()->format('Y-m-d'), 'ends_on' => today()->addDays(10)->format('Y-m-d'),
        ])->assertRedirect();
        Notification::assertSentTo($sub, DelegationNotification::class);

        $this->actingAs($sub)->get(route('approvals.index'))->assertSee('Cadeiras')->assertSee('Uber cliente')->assertSee('no lugar de Gestora Ana');
        $this->actingAs($sub)->post(route('purchases.decide', $purchase), ['decision' => 'aprovada'])->assertRedirect();
        $this->assertSame('aprovada', $purchase->fresh()->status);
        $this->assertStringContainsString('substituindo Gestora Ana', $purchase->events()->first()->note);

        $this->actingAs($sub)->post(route('expenses.decide', $claim), ['decision' => 'aprovado'])->assertRedirect();
        $this->assertSame('aprovado', $claim->fresh()->status);

        // Novo pedido durante a substituição: o substituto também é avisado
        $this->actingAs($seller)->post(route('purchases.store'), ['title' => 'Mesa', 'justification' => 'x', 'sector_id' => $this->sector->id, 'urgency' => 'normal',
            'items' => [['description' => 'Mesa', 'quantity' => '1', 'unit' => 'un']]]);
        Notification::assertSentTo($sub, PurchaseRequestNotification::class, fn ($n) => $n->event === 'nova');
    }

    public function test_substitution_outside_the_period_does_not_count(): void
    {
        $sub = User::factory()->create();
        $purchase = PurchaseRequest::factory()->create(['sector_id' => $this->sector->id, 'approver_id' => $this->manager->id]);
        $this->actingAs($this->manager)->post(route('approvals.delegations.store'), [
            'delegate_id' => $sub->id, 'starts_on' => today()->addDays(5)->format('Y-m-d'), 'ends_on' => today()->addDays(10)->format('Y-m-d'),
        ]);
        $this->assertFalse($purchase->canDecide($sub));
        $this->actingAs($sub)->post(route('purchases.decide', $purchase), ['decision' => 'aprovada'])->assertForbidden();
    }

    public function test_my_sector_page_and_weekly_digest(): void
    {
        $seller = User::factory()->create(['sector_id' => $this->sector->id]);
        Employee::factory()->create(['sector_id' => $this->sector->id, 'name' => 'Vendedor Zé']);
        ActionItem::create(['title' => 'Ligar para cliente X', 'responsible_id' => $seller->id, 'due_date' => today()->subDay()]);
        PurchaseRequest::factory()->at('aguardando_aprovacao', 5)->create(['sector_id' => $this->sector->id, 'approver_id' => $this->manager->id]);

        $this->actingAs($this->manager)->get(route('my-sector'))->assertOk()
            ->assertSee('Comercial')->assertSee('Ligar para cliente X')->assertSee('Aprovações para você');
        $this->actingAs($seller)->get(route('my-sector'))->assertForbidden();

        $director = User::factory()->withPermissions([...Permission::defaults(), Permission::Executive])->create();
        $this->artisan('gestao:resumo-semanal')->assertSuccessful();
        Notification::assertSentTo($this->manager, WeeklyDigestNotification::class, function ($n) {
            $lines = $n->sections['Comercial'];

            return $n->audience === 'gestor'
                && collect($lines)->contains(fn ($l) => str_contains($l, 'aprovação(ões) esperando você'))
                && collect($lines)->contains(fn ($l) => str_contains($l, 'tarefa(s) de reunião atrasada(s)'));
        });
        Notification::assertSentTo($director, WeeklyDigestNotification::class, fn ($n) => $n->audience === 'diretoria');
    }

    public function test_one_on_ones_are_private_to_the_manager(): void
    {
        $ze = Employee::factory()->create(['sector_id' => $this->sector->id, 'name' => 'Zé']);
        $otherManager = User::factory()->create();
        Sector::factory()->withPermissions()->create(['manager_id' => $otherManager->id]);

        $this->actingAs($this->manager)->get(route('one-on-ones.index'))->assertOk()->assertSee('Zé')->assertSee('nenhuma conversa ainda');
        $this->actingAs($this->manager)->post(route('one-on-ones.store', $ze), [
            'held_on' => today()->format('Y-m-d'), 'notes' => 'Quer fazer curso de vendas.',
            'items' => [['title' => 'Ver curso', 'owner' => 'gestor', 'due_date' => today()->addWeek()->format('Y-m-d')], ['title' => '', 'owner' => 'gestor']],
        ])->assertRedirect();
        $this->assertSame(1, OneOnOne::first()->items()->count());

        $this->actingAs($this->manager)->get(route('one-on-ones.person', $ze))->assertSee('Quer fazer curso de vendas.');
        $this->actingAs($otherManager)->get(route('one-on-ones.person', $ze))->assertForbidden();
        $this->actingAs($otherManager)->post(route('one-on-ones.store', $ze), ['held_on' => today()->format('Y-m-d')])->assertForbidden();

        $director = User::factory()->withPermissions([Permission::Executive])->create();
        $this->actingAs($director)->get(route('one-on-ones.person', $ze))->assertOk()->assertSee('Quer fazer curso de vendas.');
    }

    public function test_projects_turn_yellow_when_a_milestone_is_late(): void
    {
        $pm = User::factory()->withPermissions([...Permission::defaults(), Permission::Projects])->create();
        $owner = User::factory()->create();

        $this->actingAs($pm)->post(route('projects.store'), [
            'name' => 'Filial Campinas', 'owner_id' => $owner->id, 'status' => 'em_andamento', 'health' => 'verde',
            'milestones' => [['title' => 'Contrato assinado', 'due_on' => today()->subDay()->format('Y-m-d')], ['title' => 'Reforma', 'due_on' => today()->addMonth()->format('Y-m-d')]],
        ])->assertRedirect();
        $project = Project::with('milestones')->firstOrFail();
        $this->assertSame('amarelo', $project->effectiveHealth());

        // O responsável atualiza e conclui o marco
        $this->actingAs($owner)->patch(route('projects.milestones.toggle', $project->milestones->first()))->assertRedirect();
        $this->assertSame('verde', $project->fresh()->load('milestones')->effectiveHealth());
        $this->assertSame(50, $project->fresh()->load('milestones')->progress());
        $this->actingAs($owner)->post(route('projects.progress', $project), ['note' => 'Obra começa dia 10', 'health' => 'vermelho'])->assertRedirect();
        $this->assertSame('vermelho', $project->fresh()->health);

        $this->actingAs(User::factory()->create())->get(route('projects.show', $project))->assertForbidden();
    }

    public function test_supplier_is_chosen_and_rated_on_delivery(): void
    {
        $buyer = User::factory()->withPermissions([...Permission::defaults(), Permission::Purchasing])->create();
        $supplier = Supplier::create(['name' => 'Kalunga']);
        $purchase = PurchaseRequest::factory()->at('aguardando_entrega')->create(['expected_delivery' => today()]);

        $this->actingAs($buyer)->get(route('purchases.show', $purchase))->assertSee('Kalunga — sem avaliação');
        $this->actingAs($buyer)->post(route('purchases.progress', $purchase), [
            'status' => 'entregue', 'note' => 'Chegou', 'supplier_id' => $supplier->id, 'rating_delivery' => 5, 'rating_quality' => 4,
        ])->assertSessionHasNoErrors();

        $this->assertSame('Kalunga', $purchase->fresh()->supplier);
        $this->assertSame(4.5, $supplier->fresh()->score());
        $this->actingAs($buyer)->get(route('suppliers.show', $supplier))->assertOk()->assertSee('★ 4,5');
        $this->actingAs(User::factory()->create())->get(route('suppliers.index'))->assertForbidden();
    }

    public function test_fleet_register_events_and_alerts(): void
    {
        $fleet = User::factory()->withPermissions([...Permission::defaults(), Permission::Fleet])->create();
        $driver = Employee::factory()->create(['name' => 'Motorista Léo']);

        $this->actingAs($fleet)->post(route('vehicles.store'), ['plate' => 'abc-1d23', 'model' => 'Strada', 'status' => 'disponivel', 'km' => 10000,
            'insurance_until' => today()->addDays(7)->format('Y-m-d')])->assertRedirect();
        $vehicle = Vehicle::firstOrFail();
        $this->assertSame('ABC1D23', $vehicle->plate);

        $this->actingAs($fleet)->post(route('vehicles.event', $vehicle), ['type' => 'motorista', 'happened_on' => today()->format('Y-m-d'), 'employee_id' => $driver->id]);
        $this->actingAs($fleet)->post(route('vehicles.event', $vehicle), ['type' => 'km', 'happened_on' => today()->format('Y-m-d'), 'km' => 10500]);
        $vehicle->refresh();
        $this->assertSame($driver->id, $vehicle->driver_id);
        $this->assertSame(10500, $vehicle->km);

        $this->artisan('frota:alertas')->assertSuccessful();
        Notification::assertSentTo($fleet, FleetAlertNotification::class, fn ($n) => $n->items[0]['what'] === 'Seguro' && $n->items[0]['days'] === 7);

        $this->actingAs(User::factory()->create())->get(route('vehicles.index'))->assertForbidden();
    }

    public function test_sidebar_is_grouped_with_new_button(): void
    {
        $this->actingAs($this->manager)->get(route('dashboard'))->assertOk()
            ->assertSee('Pedir')->assertSee('Empresa')
            ->assertSee('Pedido a um setor')->assertSee('Solicitação de compra')
            ->assertSee(route('my-sector'), false);
    }
}
