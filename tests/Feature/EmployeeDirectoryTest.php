<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Sector;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeDirectoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_everyone_can_view_directory_but_inactive_are_hidden(): void
    {
        Employee::factory()->create(['name' => 'Fulano Ativo', 'extension' => '321']);
        Employee::factory()->create(['name' => 'Ciclano Desligado', 'active' => false]);

        $this->actingAs(User::factory()->create())->get('/funcionarios')
            ->assertOk()
            ->assertSee('Fulano Ativo')
            ->assertSee('321')
            ->assertDontSee('Ciclano Desligado')
            ->assertDontSee('Novo funcionário');
    }

    public function test_regular_users_and_it_cannot_edit(): void
    {
        $employee = Employee::factory()->create();

        foreach ([User::factory()->create(), User::factory()->tecnico()->create()] as $u) {
            $this->actingAs($u)->get('/funcionarios/novo')->assertForbidden();
            $this->actingAs($u)->post('/funcionarios', ['name' => 'X'])->assertForbidden();
            $this->actingAs($u)->put("/funcionarios/{$employee->id}", ['name' => 'X'])->assertForbidden();
        }
    }

    public function test_rh_can_create_and_update_employees(): void
    {
        $rh = User::factory()->rh()->create();
        $financeiro = Sector::factory()->create(['name' => 'Financeiro']);
        $comercial = Sector::factory()->create(['name' => 'Comercial']);

        $this->actingAs($rh)->post('/funcionarios', [
            'name' => 'Maria Souza',
            'sector_id' => $financeiro->id,
            'email' => 'maria@empresa.test',
            'phone' => '(11) 91234-5678',
            'extension' => '245',
            'active' => '1',
        ])->assertRedirect('/funcionarios');

        $maria = Employee::where('email', 'maria@empresa.test')->firstOrFail();
        $this->assertSame('245', $maria->extension);

        $this->actingAs($rh)->put("/funcionarios/{$maria->id}", [
            'name' => 'Maria Souza',
            'sector_id' => $comercial->id,
            'extension' => 'abc',
            'active' => '1',
        ])->assertSessionHasErrors('extension');

        $this->actingAs($rh)->put("/funcionarios/{$maria->id}", [
            'name' => 'Maria Souza',
            'sector_id' => $comercial->id,
            'extension' => '246',
            'active' => '0',
        ])->assertRedirect();

        $maria->refresh();
        $this->assertSame('Comercial', $maria->department);
        $this->assertFalse($maria->active);
    }

    public function test_rh_has_no_access_to_it_areas(): void
    {
        $rh = User::factory()->rh()->create();

        $this->actingAs($rh)->get('/inventario/ativos')->assertForbidden();
        $this->actingAs($rh)->get('/inventario/servidores')->assertForbidden();
    }
}
