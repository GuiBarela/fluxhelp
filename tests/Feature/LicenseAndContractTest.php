<?php

namespace Tests\Feature;

use App\Enums\AssetType;
use App\Models\Asset;
use App\Models\Contract;
use App\Models\Employee;
use App\Models\License;
use App\Models\User;
use App\Notifications\ExpirationDigestNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class LicenseAndContractTest extends TestCase
{
    use RefreshDatabase;

    // ---- Licenças -----------------------------------------------------------

    public function test_license_is_created_with_an_encrypted_key(): void
    {
        $tech = User::factory()->tecnico()->create();

        $this->actingAs($tech)->post(route('licenses.store'), [
            'name' => 'Microsoft 365', 'kind' => 'assinatura', 'seats' => 10, 'cost' => '62.50', 'billing' => 'mensal',
            'license_key' => 'ABCDE-12345', 'expires_at' => '2027-01-31',
        ])->assertRedirect();

        $license = License::sole();
        $this->assertSame('ABCDE-12345', $license->license_key);
        $this->assertNotSame('ABCDE-12345', DB::table('licenses')->value('license_key')); // gravada criptografada
        $this->assertSame(750.0, $license->yearlyCost());

        $this->actingAs($tech)->get(route('licenses.index'))->assertOk()->assertSee('Microsoft 365')->assertSee('R$ 750,00');
        $this->actingAs($tech)->get(route('licenses.show', $license))->assertOk()->assertSee('0 em uso de 10');
        $this->actingAs($tech)->get(route('licenses.edit', $license))->assertOk()->assertDontSee('ABCDE-12345');
    }

    public function test_blank_key_on_edit_keeps_the_current_one(): void
    {
        $tech = User::factory()->tecnico()->create();
        $license = License::factory()->create(['license_key' => 'KEEP-ME']);
        $data = ['name' => $license->name, 'kind' => 'perpetua', 'license_key' => ''];

        $this->actingAs($tech)->put(route('licenses.update', $license), $data)->assertRedirect();
        $this->assertSame('KEEP-ME', $license->fresh()->license_key);

        $this->actingAs($tech)->put(route('licenses.update', $license), $data + ['remove_key' => '1'])->assertRedirect();
        $this->assertNull($license->fresh()->license_key);
    }

    public function test_seats_are_assigned_to_people_or_equipment_up_to_the_limit(): void
    {
        $tech = User::factory()->tecnico()->create();
        $license = License::factory()->create(['seats' => 2]);
        $ana = Employee::factory()->create(['name' => 'Ana']);
        $asset = Asset::create(['tag' => 'PAT-9', 'name' => 'Desktop', 'type' => AssetType::cases()[0]]);

        $this->actingAs($tech)->post(route('licenses.assign', $license), ['employee_id' => $ana->id])->assertSessionHasNoErrors();
        // Mesma pessoa de novo: recusado.
        $this->actingAs($tech)->post(route('licenses.assign', $license), ['employee_id' => $ana->id])->assertSessionHasErrors('assign');
        // Pessoa e equipamento ao mesmo tempo, ou nenhum: recusado.
        $this->actingAs($tech)->post(route('licenses.assign', $license), ['employee_id' => $ana->id, 'asset_id' => $asset->id])->assertSessionHasErrors('employee_id');
        $this->actingAs($tech)->post(route('licenses.assign', $license), [])->assertSessionHasErrors('employee_id');

        $this->actingAs($tech)->post(route('licenses.assign', $license), ['asset_id' => $asset->id])->assertSessionHasNoErrors();
        $this->assertTrue($license->fresh()->isFull());

        // Sem vagas.
        $bia = Employee::factory()->create();
        $this->actingAs($tech)->post(route('licenses.assign', $license), ['employee_id' => $bia->id])->assertSessionHasErrors('assign');
        $this->assertSame(2, $license->assignments()->count());

        // Não reduz abaixo do que está em uso.
        $this->actingAs($tech)->put(route('licenses.update', $license), ['name' => $license->name, 'kind' => 'assinatura', 'seats' => 1])
            ->assertSessionHasErrors('seats');

        // Liberar uma vaga.
        $assignment = $license->assignments()->where('employee_id', $ana->id)->sole();
        $this->actingAs($tech)->delete(route('licenses.unassign', [$license, $assignment]))->assertRedirect();
        $this->assertFalse($license->fresh()->isFull());
    }

    public function test_assignment_must_belong_to_the_license(): void
    {
        $tech = User::factory()->tecnico()->create();
        $other = License::factory()->create();
        $assignment = $other->assignments()->create(['employee_id' => Employee::factory()->create()->id]);

        $this->actingAs($tech)->delete(route('licenses.unassign', [License::factory()->create(), $assignment]))->assertNotFound();
        $this->assertModelExists($assignment);
    }

    // ---- Contratos ----------------------------------------------------------

    public function test_contract_crud_and_notice_deadline(): void
    {
        $this->travelTo('2026-11-18 08:00');
        $tech = User::factory()->tecnico()->create();

        $this->actingAs($tech)->post(route('contracts.store'), [
            'name' => 'Link 300 Mb', 'supplier' => 'Operadora X', 'kind' => 'internet',
            'starts_at' => '2025-12-01', 'ends_at' => '2026-12-31', 'monthly_value' => '899.90',
            'auto_renew' => '1', 'notice_days' => 30,
        ])->assertRedirect(route('contracts.index'));

        $contract = Contract::sole();
        $this->assertSame('2026-12-01', $contract->noticeDeadline()->toDateString());

        $this->actingAs($tech)->get(route('contracts.index'))->assertOk()
            ->assertSee('cancelar até 01/12/2026')->assertSee('R$ 899,90');
        $this->actingAs($tech)->get(route('contracts.edit', $contract))->assertOk();

        $this->actingAs($tech)->put(route('contracts.update', $contract), [
            'name' => 'Link 300 Mb', 'supplier' => 'Operadora X', 'kind' => 'internet', 'starts_at' => '2026-12-31', 'ends_at' => '2026-01-01',
        ])->assertSessionHasErrors('ends_at');

        $this->actingAs($tech)->delete(route('contracts.destroy', $contract))->assertRedirect();
        $this->assertModelMissing($contract);
    }

    public function test_without_auto_renew_there_is_no_notice_deadline(): void
    {
        $contract = Contract::factory()->make(['auto_renew' => false, 'ends_at' => '2027-01-01']);

        $this->assertNull($contract->noticeDeadline());
    }

    // ---- Acesso e alertas -----------------------------------------------------

    public function test_only_inventory_people_see_licenses_and_contracts(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('licenses.index'))->assertForbidden();
        $this->actingAs($user)->get(route('contracts.index'))->assertForbidden();
    }

    public function test_expiration_digest_includes_licenses_and_contract_deadlines(): void
    {
        Notification::fake();
        $this->travelTo('2026-11-18 08:00');
        $tech = User::factory()->tecnico()->create();

        License::factory()->create(['name' => 'Antivírus', 'expires_at' => '2026-11-25']); // 7 dias
        Contract::factory()->create([
            'name' => 'Impressoras', 'auto_renew' => true, 'notice_days' => 60, 'ends_at' => '2027-01-17', // cancelar até 18/11: hoje
        ]);
        Contract::factory()->create(['name' => 'Suporte ERP', 'ends_at' => '2026-12-18']); // fim em 30 dias

        $this->artisan('inventario:alertas-vencimento')->assertSuccessful();

        Notification::assertSentTo($tech, ExpirationDigestNotification::class, function ($n) {
            $this->assertSame(
                [[0, 'Prazo para cancelar a renovação'], [7, 'Licença'], [30, 'Fim do contrato']],
                array_map(fn ($i) => [$i['days'], $i['what']], $n->items),
            );

            return true;
        });
    }
}
