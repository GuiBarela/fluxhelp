<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\CompanyAsset;
use App\Models\ExpenseClaim;
use App\Models\Policy;
use App\Models\RequestType;
use App\Models\Sector;
use App\Models\SectorRequest;
use App\Models\SupplyItem;
use App\Models\User;
use App\Notifications\ExpenseClaimNotification;
use App\Notifications\PolicyNotification;
use App\Notifications\SectorRequestNotification;
use App\Notifications\SupplyLowNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Pedidos aos setores, estoques dos setores, patrimônio, reembolsos e políticas. */
class CompanyOperationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');
    }

    // ---- Pedidos aos setores -------------------------------------------------

    public function test_request_goes_to_the_sector_queue_and_is_answered(): void
    {
        $hr = Sector::factory()->withPermissions()->create(['name' => 'RH']);
        $ana = User::factory()->create(['sector_id' => $hr->id, 'name' => 'Ana RH']);
        $bia = User::factory()->create(['sector_id' => $hr->id]);
        $type = RequestType::create(['sector_id' => $hr->id, 'name' => 'Declaração de vínculo', 'sla_hours' => 48]);
        $joao = User::factory()->create();

        $this->actingAs($joao)->get(route('sector-requests.create'))->assertOk()->assertSee('Declaração de vínculo');
        $this->actingAs($joao)->post(route('sector-requests.store'), ['request_type_id' => $type->id, 'title' => 'Declaração para o banco', 'description' => 'Preciso até sexta.'])
            ->assertRedirect();
        $sr = SectorRequest::firstOrFail();
        $this->assertSame($hr->id, $sr->sector_id);
        $this->assertTrue($sr->due_at->between(now()->addHours(47), now()->addHours(49)));
        Notification::assertSentTo([$ana, $bia], SectorRequestNotification::class, fn ($n) => $n->event === 'novo');

        // Outro setor não vê; nota interna não aparece para quem pediu
        $this->actingAs(User::factory()->create())->get(route('sector-requests.show', $sr))->assertForbidden();
        $this->actingAs($ana)->post(route('sector-requests.reply', $sr), ['body' => 'Conferir cadastro antes', 'internal' => '1']);
        $this->actingAs($ana)->post(route('sector-requests.reply', $sr), ['body' => 'Qual o nome do banco?', 'status' => 'aguardando']);
        $sr->refresh();
        $this->assertSame('aguardando', $sr->status);
        $this->assertSame($ana->id, $sr->assignee_id); // quem respondeu assumiu
        $this->actingAs($joao)->get(route('sector-requests.show', $sr))->assertSee('Qual o nome do banco?')->assertDontSee('Conferir cadastro antes');
        Notification::assertSentTo($joao, SectorRequestNotification::class, fn ($n) => $n->event === 'resposta');

        // Quem pediu responde: volta para o setor
        $this->actingAs($joao)->post(route('sector-requests.reply', $sr), ['body' => 'Banco do Brasil']);
        $this->assertSame('em_andamento', $sr->fresh()->status);
        Notification::assertSentTo($ana, SectorRequestNotification::class, fn ($n) => $n->event === 'resposta');

        $this->actingAs($ana)->post(route('sector-requests.status', $sr), ['status' => 'concluido']);
        $this->assertSame('concluido', $sr->fresh()->status);
        $this->actingAs($joao)->post(route('sector-requests.status', $sr), ['status' => 'concluido'])->assertForbidden();

        $this->actingAs($ana)->get(route('sector-requests.index', ['aba' => 'fila', 'situacao' => 'todos']))->assertSee('Declaração para o banco');
    }

    public function test_only_admin_or_sector_manager_configures_request_types(): void
    {
        $manager = User::factory()->create();
        $fin = Sector::factory()->withPermissions()->create(['name' => 'Financeiro', 'manager_id' => $manager->id]);
        $other = Sector::factory()->withPermissions()->create();

        $this->actingAs($manager)->post(route('sector-requests.types.store'), ['sector_id' => $fin->id, 'name' => 'Segunda via de boleto', 'sla_hours' => 24])->assertRedirect();
        $this->actingAs($manager)->post(route('sector-requests.types.store'), ['sector_id' => $other->id, 'name' => 'X'])->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('sector-requests.types'))->assertForbidden();
        $this->assertSame(['Segunda via de boleto'], RequestType::pluck('name')->all());
    }

    // ---- Estoques dos setores ------------------------------------------------

    public function test_cleaning_stock_alerts_the_responsible_sector_once_when_low(): void
    {
        $cleaning = Sector::factory()->withPermissions()->create(['name' => 'Limpeza']);
        $buying = Sector::factory()->withPermissions()->create(['name' => 'Compras']);
        $maria = User::factory()->create(['sector_id' => $cleaning->id]);
        $buyer = User::factory()->create(['sector_id' => $buying->id]);

        $this->actingAs($maria)->post(route('supplies.store'), [
            'sector_id' => $cleaning->id, 'name' => 'Detergente', 'unit' => 'un', 'min_quantity' => '5', 'alert_sector_id' => $buying->id, 'initial_quantity' => '8',
        ])->assertRedirect();
        $item = SupplyItem::firstOrFail();

        // Outro setor não mexe no estoque da limpeza
        $this->actingAs($buyer)->post(route('supplies.move', $item), ['type' => 'saida', 'quantity' => '1'])->assertForbidden();

        $this->actingAs($maria)->post(route('supplies.move', $item), ['type' => 'saida', 'quantity' => '2']);
        Notification::assertNothingSent();

        $this->actingAs($maria)->post(route('supplies.move', $item), ['type' => 'saida', 'quantity' => '1'])->assertSessionHas('status', fn ($s) => str_contains($s, 'Compras foi avisado'));
        Notification::assertSentTo($buyer, SupplyLowNotification::class);
        Notification::assertNotSentTo($maria, SupplyLowNotification::class);

        // Não repete enquanto não repor; saldo não fica negativo
        $this->actingAs($maria)->post(route('supplies.move', $item), ['type' => 'saida', 'quantity' => '1']);
        $this->actingAs($maria)->post(route('supplies.move', $item), ['type' => 'saida', 'quantity' => '99'])->assertSessionHasErrors('quantity');
        Notification::assertSentToTimes($buyer, SupplyLowNotification::class, 1);

        // Repôs acima do mínimo: o aviso volta a valer
        $this->actingAs($maria)->post(route('supplies.move', $item), ['type' => 'entrada', 'quantity' => '10']);
        $this->assertNull($item->fresh()->low_alerted_at);
        $this->actingAs($maria)->post(route('supplies.move', $item), ['type' => 'ajuste', 'quantity' => '2']);
        Notification::assertSentToTimes($buyer, SupplyLowNotification::class, 2);
        $this->assertSame('2.00', $item->fresh()->quantity);

        // "Pedir compra" já monta a solicitação com o item
        $this->actingAs($maria)->get(route('purchases.create', ['estoque' => [$item->id]]))->assertOk()
            ->assertSee('Reposição de estoque — Limpeza')->assertSee('Detergente');
        $this->actingAs($maria)->get(route('supplies.index'))->assertOk()->assertSee('Detergente');
        $this->actingAs(User::factory()->create())->get(route('supplies.index'))->assertForbidden();
    }

    public function test_counted_units_only_accept_whole_numbers(): void
    {
        $kitchen = Sector::factory()->withPermissions()->create(['name' => 'Cozinha']);
        $cook = User::factory()->create(['sector_id' => $kitchen->id]);

        $this->actingAs($cook)->post(route('supplies.store'), ['sector_id' => $kitchen->id, 'name' => 'Café', 'unit' => 'pct', 'min_quantity' => '2.5'])
            ->assertSessionHasErrors('min_quantity');
        $this->actingAs($cook)->post(route('supplies.store'), ['sector_id' => $kitchen->id, 'name' => 'Café', 'unit' => 'xícara', 'min_quantity' => '2'])
            ->assertSessionHasErrors('unit');
        $this->actingAs($cook)->post(route('supplies.store'), ['sector_id' => $kitchen->id, 'name' => 'Café', 'unit' => 'pct', 'min_quantity' => '2', 'initial_quantity' => '6'])
            ->assertRedirect();
        $this->actingAs($cook)->post(route('supplies.store'), ['sector_id' => $kitchen->id, 'name' => 'Leite', 'unit' => 'L', 'min_quantity' => '1.5', 'initial_quantity' => '4.5'])
            ->assertRedirect();

        $coffee = SupplyItem::where('name', 'Café')->firstOrFail();
        $milk = SupplyItem::where('name', 'Leite')->firstOrFail();
        $this->actingAs($cook)->post(route('supplies.move', $coffee), ['type' => 'saida', 'quantity' => '0.5'])->assertSessionHasErrors('quantity');
        $this->actingAs($cook)->post(route('supplies.move', $milk), ['type' => 'saida', 'quantity' => '0.5'])->assertSessionHasNoErrors();
        $this->assertSame('4.00', $milk->fresh()->quantity);

        // Na tela de edição o mínimo aparece sem ",00"
        $this->actingAs($cook)->get(route('supplies.edit', $coffee))->assertSee('value="2"', false);
    }

    // ---- Patrimônio ----------------------------------------------------------

    public function test_patrimony_register_and_history(): void
    {
        $admin = User::factory()->withPermissions([Permission::Patrimony])->create();
        $this->actingAs($admin)->get(route('patrimony.create'))->assertOk()->assertSee('PAT-0001');
        $this->actingAs($admin)->post(route('patrimony.store'), ['tag' => 'PAT-0001', 'name' => 'Geladeira', 'category' => 'eletrodomestico', 'status' => 'em_uso', 'location' => 'Copa'])->assertRedirect();
        $asset = CompanyAsset::firstOrFail();

        $this->actingAs($admin)->put(route('patrimony.update', $asset), ['tag' => 'PAT-0001', 'name' => 'Geladeira', 'category' => 'eletrodomestico', 'status' => 'manutencao', 'location' => 'Assistência'])->assertRedirect();
        $this->assertSame(3, $asset->events()->count()); // cadastro, local, situação

        $this->actingAs($admin)->get(route('patrimony.index'))->assertOk()->assertSee('Geladeira');
        $this->actingAs(User::factory()->create())->get(route('patrimony.index'))->assertForbidden();
        $this->assertSame('PAT-0002', CompanyAsset::nextTag());
    }

    // ---- Reembolsos ----------------------------------------------------------

    public function test_expense_claim_flow_manager_then_finance(): void
    {
        $manager = User::factory()->create();
        $sales = Sector::factory()->withPermissions()->create(['manager_id' => $manager->id]);
        $seller = User::factory()->create(['sector_id' => $sales->id]);
        $finance = User::factory()->withPermissions([...Permission::defaults(), Permission::Reimbursements])->create();

        $items = [['spent_on' => today()->format('Y-m-d'), 'category' => 'combustivel', 'description' => 'Gasolina', 'amount' => '120.50'],
            ['spent_on' => today()->format('Y-m-d'), 'category' => 'estacionamento', 'description' => 'Estacionamento', 'amount' => '20']];

        // Sem comprovante não vai
        $this->actingAs($seller)->post(route('expenses.store'), ['title' => 'Visita', 'sector_id' => $sales->id, 'items' => $items])->assertSessionHasErrors('files');

        $this->actingAs($seller)->post(route('expenses.store'), ['title' => 'Visita ao cliente', 'sector_id' => $sales->id, 'items' => $items,
            'files' => [UploadedFile::fake()->image('nota.jpg')]])->assertRedirect();
        $claim = ExpenseClaim::firstOrFail();
        $this->assertSame('140.50', $claim->total);
        $this->assertSame($manager->id, $claim->approver_id);
        Notification::assertSentTo($manager, ExpenseClaimNotification::class, fn ($n) => $n->event === 'novo');

        $this->actingAs($finance)->post(route('expenses.pay', $claim), ['paid_on' => today()->format('Y-m-d')])->assertForbidden(); // ainda não aprovado
        $this->actingAs($manager)->post(route('expenses.decide', $claim), ['decision' => 'aprovado'])->assertRedirect();
        Notification::assertSentTo($finance, ExpenseClaimNotification::class, fn ($n) => $n->event === 'para_pagar');

        $this->actingAs($finance)->post(route('expenses.pay', $claim), ['paid_on' => today()->format('Y-m-d'), 'payment_note' => 'PIX'])->assertRedirect();
        $this->assertSame('pago', $claim->fresh()->status);
        Notification::assertSentTo($seller, ExpenseClaimNotification::class, fn ($n) => $n->event === 'pago');

        $file = $claim->attachments()->first();
        $this->actingAs(User::factory()->create())->get(route('expenses.download', [$claim, $file]))->assertNotFound();
        $this->actingAs($finance)->get(route('expenses.download', [$claim, $file]))->assertOk();
    }

    // ---- Políticas -----------------------------------------------------------

    public function test_policy_versions_require_new_acceptance(): void
    {
        $hr = User::factory()->withPermissions([...Permission::defaults(), Permission::Policies])->create();
        $worker = User::factory()->create();

        $this->actingAs($hr)->post(route('policies.store'), ['title' => 'Código de conduta', 'category' => 'conduta', 'body' => 'Respeito acima de tudo.', 'requires_acceptance' => '1'])->assertRedirect();
        $policy = Policy::firstOrFail();
        Notification::assertSentTo($worker, PolicyNotification::class);

        $this->actingAs($worker)->get(route('dashboard'))->assertSee('Documento para aceitar')->assertSee('Código de conduta');
        $this->actingAs($worker)->post(route('policies.accept', $policy))->assertRedirect();
        $this->assertSame(0, Policy::pendingFor($worker)->count());

        // Versão nova: precisa aceitar de novo
        $this->actingAs($hr)->put(route('policies.update', $policy), ['title' => 'Código de conduta', 'category' => 'conduta', 'requires_acceptance' => '1', 'active' => '1',
            'new_version' => '1', 'body' => 'Respeito e pontualidade.', 'changes' => 'Incluída a pontualidade'])->assertRedirect();
        $this->assertSame(2, $policy->fresh()->currentVersion->number);
        $this->assertSame(1, Policy::pendingFor($worker)->count());
        $this->actingAs($worker)->get(route('policies.show', $policy))->assertSee('Incluída a pontualidade')->assertSee('Li e concordo');

        $this->actingAs($hr)->get(route('policies.show', $policy))->assertSee('1 de 2'); // quem publicou já aceitou
        $this->actingAs($worker)->get(route('policies.create'))->assertForbidden();
    }
}
