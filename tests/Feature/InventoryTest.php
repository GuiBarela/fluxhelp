<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\Domain;
use App\Models\Employee;
use App\Models\StockItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_it_can_access_inventory(): void
    {
        $this->actingAs(User::factory()->create())->get('/inventario/ativos')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/inventario/servidores')->assertForbidden();

        $tech = User::factory()->tecnico()->create();
        foreach (['/inventario/ativos', '/inventario/estoque', '/inventario/servidores', '/inventario/ativos/novo'] as $url) {
            $this->actingAs($tech)->get($url)->assertOk();
        }
    }

    public function test_asset_assignment_is_logged_in_history(): void
    {
        $tech = User::factory()->tecnico()->create();
        $joao = Employee::factory()->create(['name' => 'João']);

        $this->actingAs($tech)->post('/inventario/ativos', [
            'tag' => 'PAT-0001', 'name' => 'Notebook', 'type' => 'notebook', 'status' => 'estoque',
        ])->assertRedirect();

        $asset = Asset::firstOrFail();

        $this->actingAs($tech)->put("/inventario/ativos/{$asset->id}", [
            'tag' => 'PAT-0001', 'name' => 'Notebook', 'type' => 'notebook', 'status' => 'em_uso', 'employee_id' => $joao->id,
        ])->assertRedirect();

        $asset->refresh();
        $this->assertSame($joao->id, $asset->employee_id);
        $this->assertTrue($asset->events()->where('description', 'Entregue para João')->exists());

        // Baixado não pode ficar com ninguém.
        $this->actingAs($tech)->put("/inventario/ativos/{$asset->id}", [
            'tag' => 'PAT-0001', 'name' => 'Notebook', 'type' => 'notebook', 'status' => 'baixado', 'employee_id' => $joao->id,
        ]);
        $this->assertNull($asset->fresh()->employee_id);
        $this->assertSame(AssetStatus::Baixado, $asset->fresh()->status);

        $this->actingAs($tech)->get("/inventario/ativos/{$asset->id}")->assertOk()->assertSee('Entregue para João');
    }

    public function test_asset_tag_must_be_unique(): void
    {
        $tech = User::factory()->tecnico()->create();
        Asset::create(['tag' => 'PAT-9', 'name' => 'X', 'type' => 'outro']);

        $this->actingAs($tech)->post('/inventario/ativos', [
            'tag' => 'PAT-9', 'name' => 'Y', 'type' => 'outro', 'status' => 'estoque',
        ])->assertSessionHasErrors('tag');
    }

    public function test_stock_movements_update_balance_and_never_go_negative(): void
    {
        $tech = User::factory()->tecnico()->create();

        $this->actingAs($tech)->post('/inventario/estoque', [
            'name' => 'Mouse', 'unit' => 'un', 'min_quantity' => 2, 'initial_quantity' => 5,
        ])->assertRedirect();

        $item = StockItem::firstOrFail();
        $this->assertSame(5, $item->quantity);

        $this->actingAs($tech)->post("/inventario/estoque/{$item->id}/movimentar", ['type' => 'saida', 'quantity' => 4]);
        $this->assertSame(1, $item->fresh()->quantity);
        $this->assertTrue($item->fresh()->isLow());

        $this->actingAs($tech)->post("/inventario/estoque/{$item->id}/movimentar", ['type' => 'saida', 'quantity' => 2])
            ->assertSessionHasErrors('quantity');
        $this->assertSame(1, $item->fresh()->quantity);

        $this->actingAs($tech)->post("/inventario/estoque/{$item->id}/movimentar", ['type' => 'entrada', 'quantity' => 10]);
        $this->assertSame(11, $item->fresh()->quantity);
        $this->assertSame(3, $item->movements()->count()); // inicial + saída + entrada (a recusada não conta)
    }

    public function test_quantity_cannot_be_edited_directly(): void
    {
        $tech = User::factory()->tecnico()->create();
        $item = StockItem::create(['name' => 'Cabo', 'unit' => 'un', 'min_quantity' => 0]);

        $this->actingAs($tech)->put("/inventario/estoque/{$item->id}", [
            'name' => 'Cabo', 'unit' => 'un', 'min_quantity' => 0, 'quantity' => 999,
        ]);

        $this->assertSame(0, $item->fresh()->quantity);
    }

    public function test_servers_and_domains_crud(): void
    {
        $tech = User::factory()->tecnico()->create();

        $this->actingAs($tech)->post('/inventario/servidores', [
            'hostname' => 'SRV-DC01', 'ip_address' => '192.168.0.10', 'kind' => 'vm', 'status' => 'online', 'domain' => 'empresa.local',
        ])->assertRedirect('/inventario/servidores');

        $this->actingAs($tech)->post('/inventario/servidores', [
            'hostname' => 'SRV-X', 'ip_address' => '999.1.1.1', 'kind' => 'vm', 'status' => 'online',
        ])->assertSessionHasErrors('ip_address');

        $this->actingAs($tech)->post('/inventario/dominios', [
            'name' => 'https://empresa.com.br/', 'kind' => 'externo',
        ])->assertSessionHasErrors('name');

        $this->actingAs($tech)->post('/inventario/dominios', [
            'name' => 'empresa.com.br', 'kind' => 'externo', 'expires_at' => now()->addDays(10)->toDateString(),
        ])->assertRedirect();

        $this->assertTrue(Domain::firstOrFail()->needsAttention());

        $this->actingAs($tech)->get('/inventario/servidores')->assertOk()->assertSee('SRV-DC01')->assertSee('empresa.com.br');
    }
}
