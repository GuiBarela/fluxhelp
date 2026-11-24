<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\PurchaseRequest;
use App\Models\Sector;
use App\Models\User;
use App\Notifications\PurchaseRequestNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Solicitações de compra: pedido → aprovação do diretor do setor → Compras até a entrega. */
class PurchaseRequestTest extends TestCase
{
    use RefreshDatabase;

    private User $director;

    private User $buyer;

    private User $requester;

    private Sector $sector;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');

        $this->director = User::factory()->create(['name' => 'Diretora Ana']);
        $this->sector = Sector::factory()->withPermissions()->create(['name' => 'Financeiro', 'purchase_approver_id' => $this->director->id]);
        $this->requester = User::factory()->create(['sector_id' => $this->sector->id]);
        $this->buyer = User::factory()->withPermissions([...Permission::defaults(), Permission::Purchasing])->create();
    }

    private function requestPurchase(array $overrides = []): PurchaseRequest
    {
        $this->actingAs($this->requester)->post(route('purchases.store'), $overrides + [
            'title' => 'Monitores para o financeiro',
            'justification' => 'Os atuais estão com defeito.',
            'sector_id' => $this->sector->id,
            'urgency' => 'normal',
            'items' => [
                ['description' => 'Monitor 24', 'quantity' => '2', 'unit' => 'un', 'unit_price' => '750.50', 'link' => ''],
                ['description' => '', 'quantity' => '1', 'unit' => 'un', 'unit_price' => '', 'link' => ''], // linha em branco: ignorada
            ],
            'files' => [UploadedFile::fake()->create('orcamento.pdf', 100, 'application/pdf')],
        ])->assertRedirect();

        return PurchaseRequest::latest('id')->firstOrFail();
    }

    public function test_request_goes_to_the_sector_director_with_items_and_quote(): void
    {
        $purchase = $this->requestPurchase();

        $this->assertSame('aguardando_aprovacao', $purchase->status);
        $this->assertSame($this->director->id, $purchase->approver_id);
        $this->assertCount(1, $purchase->items);
        $this->assertSame('1501.00', $purchase->estimated_total);
        $this->assertCount(1, $purchase->attachments);
        Storage::disk('local')->assertExists($purchase->attachments->first()->path);

        Notification::assertSentTo($this->director, PurchaseRequestNotification::class, fn ($n) => $n->event === 'nova');
        Notification::assertNotSentTo($this->buyer, PurchaseRequestNotification::class);

        $this->actingAs($this->requester)->get(route('purchases.show', $purchase))->assertOk()
            ->assertSee('Aguardando a aprovação de')->assertSee('Diretora Ana')->assertDontSee('Sua decisão');
        $this->actingAs($this->director)->get(route('purchases.show', $purchase))->assertOk()->assertSee('Sua decisão');
    }

    public function test_without_sector_director_it_goes_to_whoever_approves_any_purchase(): void
    {
        $board = User::factory()->withPermissions([Permission::PurchaseApprove])->create();
        $purchase = $this->requestPurchase(['sector_id' => '']);

        $this->assertNull($purchase->approver_id);
        Notification::assertSentTo($board, PurchaseRequestNotification::class, fn ($n) => $n->event === 'nova');
        $this->assertTrue($purchase->canDecide($board));
        $this->assertFalse($purchase->canDecide($this->director));
    }

    public function test_director_approves_and_buyers_are_warned(): void
    {
        $purchase = $this->requestPurchase();

        // Quem não é o diretor não decide
        $this->actingAs($this->buyer)->post(route('purchases.decide', $purchase), ['decision' => 'aprovada'])->assertForbidden();
        // Devolver exige motivo
        $this->actingAs($this->director)->post(route('purchases.decide', $purchase), ['decision' => 'reprovada'])->assertSessionHasErrors('note');

        $this->actingAs($this->director)->post(route('purchases.decide', $purchase), ['decision' => 'aprovada'])->assertRedirect();

        $purchase->refresh();
        $this->assertSame('aprovada', $purchase->status);
        $this->assertSame($this->director->id, $purchase->decided_by);
        Notification::assertSentTo($this->requester, PurchaseRequestNotification::class, fn ($n) => $n->event === 'aprovada');
        Notification::assertSentTo($this->buyer, PurchaseRequestNotification::class, fn ($n) => $n->event === 'para_compras');
    }

    public function test_adjustment_round_trip(): void
    {
        $purchase = $this->requestPurchase();
        $this->actingAs($this->director)->post(route('purchases.decide', $purchase), ['decision' => 'ajuste', 'note' => 'Mande 3 orçamentos.']);
        $this->assertSame('ajuste', $purchase->fresh()->status);

        $this->actingAs($this->requester)->get(route('purchases.edit', $purchase))->assertOk()->assertSee('Mande 3 orçamentos.');
        $this->actingAs($this->requester)->put(route('purchases.update', $purchase), [
            'title' => 'Monitores (3 orçamentos)', 'justification' => 'Idem', 'sector_id' => $this->sector->id, 'urgency' => 'urgente',
            'items' => [['description' => 'Monitor 24', 'quantity' => '2', 'unit' => 'un', 'unit_price' => '700']],
            'resubmit_note' => 'Segue o mais barato.',
        ])->assertRedirect(route('purchases.show', $purchase));

        $purchase->refresh();
        $this->assertSame('aguardando_aprovacao', $purchase->status);
        $this->assertSame('1400.00', $purchase->estimated_total);
        Notification::assertSentTo($this->director, PurchaseRequestNotification::class, fn ($n) => $n->event === 'reenviada' && $n->note === 'Segue o mais barato.');
    }

    public function test_buyer_must_inform_each_step_until_delivery(): void
    {
        $purchase = $this->requestPurchase();
        $this->actingAs($this->director)->post(route('purchases.decide', $purchase), ['decision' => 'aprovada']);

        // Solicitante não informa andamento
        $this->actingAs($this->requester)->post(route('purchases.progress', $purchase), ['status' => 'em_cotacao', 'note' => 'x'])->assertForbidden();
        // Situação é obrigatória
        $this->actingAs($this->buyer)->post(route('purchases.progress', $purchase), ['status' => 'em_cotacao'])->assertSessionHasErrors('note');

        $this->actingAs($this->buyer)->post(route('purchases.progress', $purchase), ['status' => 'em_cotacao', 'note' => 'Pedidos 3 orçamentos.']);
        $this->actingAs($this->buyer)->post(route('purchases.progress', $purchase), ['status' => 'em_cotacao', 'note' => 'Aguardando retorno do fornecedor B.']);
        $this->assertSame('em_cotacao', $purchase->fresh()->status);

        // Não volta etapa
        $this->actingAs($this->buyer)->post(route('purchases.progress', $purchase), ['status' => 'aprovada', 'note' => 'x'])->assertSessionHasErrors('status');
        // Aguardando entrega pede a previsão
        $this->actingAs($this->buyer)->post(route('purchases.progress', $purchase), ['status' => 'aguardando_entrega', 'note' => 'Pago.'])->assertSessionHasErrors('expected_delivery');

        $this->actingAs($this->buyer)->post(route('purchases.progress', $purchase), [
            'status' => 'aguardando_entrega', 'note' => 'Pedido feito.', 'supplier' => 'Kabum', 'final_total' => '1390.90',
            'order_number' => 'PED-123', 'expected_delivery' => now()->addDays(5)->format('Y-m-d'),
        ]);
        $purchase->refresh();
        $this->assertSame('aguardando_entrega', $purchase->status);
        $this->assertSame('Kabum', $purchase->supplier);
        $this->assertSame($this->buyer->id, $purchase->purchaser_id);

        $this->actingAs($this->buyer)->post(route('purchases.progress', $purchase), ['status' => 'entregue', 'note' => 'Recebido na recepção.']);
        $purchase->refresh();
        $this->assertSame('entregue', $purchase->status);
        $this->assertNotNull($purchase->delivered_at);
        $this->assertTrue($purchase->isFinished());

        Notification::assertSentToTimes($this->requester, PurchaseRequestNotification::class, 5); // aprovada + 4 andamentos
        $this->assertSame(6, $purchase->events()->count()); // criada, aprovada, cotação, observação, aguardando entrega, entregue
    }

    public function test_index_shows_where_requests_are_stalled_and_respects_visibility(): void
    {
        $other = User::factory()->create();
        PurchaseRequest::factory()->at('aguardando_aprovacao', 4)->create(['title' => 'Cadeira ergonômica', 'requester_id' => $other->id, 'approver_id' => $this->director->id, 'sector_id' => $this->sector->id]);
        PurchaseRequest::factory()->at('em_cotacao', 1)->create(['title' => 'Toner', 'requester_id' => $other->id]);
        PurchaseRequest::factory()->at('entregue', 10)->create(['title' => 'Mouse antigo', 'requester_id' => $other->id]);

        // Compras vê todas as abertas; a encerrada só com o filtro
        $this->actingAs($this->buyer)->get(route('purchases.index'))->assertOk()
            ->assertSee('Cadeira ergonômica')->assertSee('Toner')->assertDontSee('Mouse antigo')
            ->assertSee('Diretoria (aprovação)')->assertSee('1 parada(s) há 2+ dias');
        $this->actingAs($this->buyer)->get(route('purchases.index', ['encerradas' => 1]))->assertSee('Mouse antigo');
        $this->actingAs($this->buyer)->get(route('purchases.index', ['etapa' => 'compras']))->assertSee('Toner')->assertDontSee('Cadeira ergonômica');

        // O diretor vê a do setor dele (e tem 1 para decidir); quem pediu outra coisa não vê as dos outros
        $this->actingAs($this->director)->get(route('purchases.index'))->assertSee('Cadeira ergonômica')->assertDontSee('Toner')->assertSee('aguarda a sua aprovação');
        $this->actingAs($this->requester)->get(route('purchases.index'))->assertOk()->assertDontSee('Cadeira ergonômica');
        $this->actingAs($this->requester)->get(route('purchases.show', PurchaseRequest::where('title', 'Toner')->first()))->assertForbidden();
    }

    public function test_requester_cancels_and_files_are_protected(): void
    {
        $purchase = $this->requestPurchase();
        $file = $purchase->attachments->first();

        $this->actingAs(User::factory()->create())->get(route('purchases.download', [$purchase, $file]))->assertNotFound();
        $this->actingAs($this->director)->get(route('purchases.download', [$purchase, $file]))->assertOk();

        $this->actingAs($this->requester)->post(route('purchases.cancel', $purchase), ['note' => 'Não precisa mais.'])->assertRedirect();
        $this->assertSame('cancelada', $purchase->fresh()->status);
        Notification::assertSentTo($this->director, PurchaseRequestNotification::class, fn ($n) => $n->event === 'cancelada');
    }

    public function test_sector_screen_saves_the_purchase_director_and_menu_and_search_show_it(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->put(route('admin.sectors.save'), [
            'sectors' => [$this->sector->id => ['name' => 'Financeiro', 'purchase_approver_id' => $admin->id, 'permissions' => ['chamados.abrir']]],
        ])->assertRedirect();
        $this->assertSame($admin->id, $this->sector->fresh()->purchase_approver_id);

        $purchase = $this->requestPurchase();
        $this->assertSame($admin->id, $purchase->approver_id);

        $this->actingAs($admin)->get(route('dashboard'))->assertSee(route('purchases.index'), false);
        $groups = collect($this->actingAs($this->requester)->getJson(route('search', ['q' => $purchase->number]))->json('groups'))->keyBy('group');
        $this->assertSame("{$purchase->number} · Monitores para o financeiro", $groups['Solicitações de compra']['items'][0]['title']);

        $mail = (new PurchaseRequestNotification($purchase, 'nova', null, 'Fulano'))->toMail($admin);
        $this->assertStringContainsString($purchase->number, $mail->subject);
    }
}
