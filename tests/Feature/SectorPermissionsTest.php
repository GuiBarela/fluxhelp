<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class SectorPermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_sector_gets_only_the_general_routines(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/chamados/novo')->assertOk();
        $this->actingAs($user)->get('/salas')->assertOk();
        $this->actingAs($user)->get('/funcionarios')->assertOk();
        $this->actingAs($user)->get('/inventario/ativos')->assertForbidden();
        $this->actingAs($user)->get('/inventario/servidores')->assertForbidden();
        $this->actingAs($user)->get('/respostas-prontas')->assertForbidden();
    }

    public function test_sector_routines_open_and_close_each_area(): void
    {
        $user = User::factory()->withPermissions([Permission::Infrastructure])->create();

        $this->actingAs($user)->get('/inventario/servidores')->assertOk();
        $this->actingAs($user)->get('/inventario/ativos')->assertForbidden();
        $this->actingAs($user)->get('/inventario')->assertRedirect(route('infra.index'));
        $this->actingAs($user)->get('/salas')->assertForbidden();
        $this->actingAs($user)->get('/chamados/novo')->assertForbidden();
    }

    public function test_removing_a_routine_takes_effect_immediately(): void
    {
        $user = User::factory()->withPermissions([Permission::RoomsBook])->create();
        $this->actingAs($user)->get('/salas')->assertOk();

        $user->sector->syncPermissions([]);

        $this->actingAs($user->fresh())->get('/salas')->assertForbidden();
    }

    public function test_editing_employees_includes_viewing_them(): void
    {
        $user = User::factory()->withPermissions([Permission::EmployeesManage])->create();

        $this->actingAs($user)->get('/funcionarios')->assertOk()->assertSee('Novo funcionário');
    }

    public function test_management_routines_can_be_delegated_but_users_and_sectors_stay_with_admins(): void
    {
        $user = User::factory()->withPermissions([Permission::Reports, Permission::TicketCategories, Permission::RoomsManage])->create();

        $this->actingAs($user)->get('/admin/relatorio')->assertOk();
        $this->actingAs($user)->get('/admin/categorias')->assertOk();
        $this->actingAs($user)->get('/admin/salas')->assertOk();
        $this->actingAs($user)->get('/admin/usuarios')->assertForbidden();
        $this->actingAs($user)->get('/admin/setores')->assertForbidden();
    }

    public function test_attending_tickets_makes_someone_part_of_the_support_team(): void
    {
        $agent = User::factory()->withPermissions([Permission::TicketsAttend])->create();
        $other = User::factory()->create();
        $ticket = Ticket::factory()->create();

        $this->assertTrue($agent->isStaff());
        $this->assertEqualsCanonicalizing([$agent->id], User::staff()->pluck('id')->all());
        $this->actingAs($agent)->get(route('tickets.show', $ticket))->assertOk();

        // Só a equipe pode ser responsável por um chamado
        $this->actingAs($agent)->patch(route('tickets.update', $ticket), [
            'status' => 'aberto', 'priority' => $ticket->priority->value, 'assignee_id' => $other->id,
        ])->assertSessionHasErrors('assignee_id');
    }

    public function test_menu_shows_only_what_the_sector_allows(): void
    {
        $user = User::factory()->withPermissions([Permission::TicketsOpen])->create();

        $this->actingAs($user)->get('/painel')->assertOk()
            ->assertSee('Abrir chamado')
            ->assertDontSee('Inventário e ativos')
            ->assertDontSee('Setores e permissões')
            ->assertDontSee(route('rooms.index'));
    }

    // ---- Tela Admin → Setores --------------------------------------------

    public function test_only_admins_manage_sectors(): void
    {
        $this->actingAs(User::factory()->tecnico()->create())->get('/admin/setores')->assertForbidden();
        $this->actingAs(User::factory()->tecnico()->create())->put('/admin/setores', ['sectors' => []])->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get('/admin/setores')->assertOk()->assertSee('Salvar alterações');
    }

    public function test_admin_saves_all_sectors_at_once(): void
    {
        $admin = User::factory()->admin()->create();
        $financeiro = Sector::factory()->withPermissions()->create(['name' => 'Financeiro']);
        $vazio = Sector::factory()->create(['name' => 'Setor Antigo']);

        $this->actingAs($admin)->put('/admin/setores', ['sectors' => [
            $financeiro->id => ['name' => 'Financeiro', 'permissions' => ['chamados.abrir', 'relatorios']],
            $vazio->id => ['name' => 'Setor Antigo', '_delete' => 1],
            'new_1' => ['name' => 'Compras', 'description' => 'Compras e suprimentos', 'permissions' => ['chamados.abrir', 'inventario']],
        ]])->assertRedirect('/admin/setores')
            ->assertSessionHas('status', 'Setores salvos: 1 criado, 1 atualizado, 1 excluído.');

        $this->assertEqualsCanonicalizing([Permission::TicketsOpen, Permission::Reports], $financeiro->fresh()->permissionList());
        $this->assertModelMissing($vazio);
        $compras = Sector::where('name', 'Compras')->firstOrFail();
        $this->assertEqualsCanonicalizing([Permission::TicketsOpen, Permission::Inventory], $compras->permissionList());
    }

    public function test_sector_with_people_cannot_be_deleted_and_nothing_is_saved(): void
    {
        $admin = User::factory()->admin()->create();
        $ocupado = Sector::factory()->withPermissions()->create(['name' => 'Ocupado']);
        User::factory()->create(['sector_id' => $ocupado->id]);
        $outro = Sector::factory()->create(['name' => 'Outro']);

        $this->actingAs($admin)->put('/admin/setores', ['sectors' => [
            $ocupado->id => ['name' => 'Ocupado', '_delete' => 1],
            $outro->id => ['name' => 'Outro renomeado'],
        ]])->assertSessionHasErrors("sectors.{$ocupado->id}._delete");

        $this->assertModelExists($ocupado);
        $this->assertSame('Outro', $outro->fresh()->name);
    }

    public function test_sector_names_and_routines_are_validated(): void
    {
        $admin = User::factory()->admin()->create();
        $a = Sector::factory()->create(['name' => 'A']);

        $this->actingAs($admin)->put('/admin/setores', ['sectors' => [
            $a->id => ['name' => 'Repetido'],
            'new_1' => ['name' => 'repetido'],
            'new_2' => ['name' => 'Válido', 'permissions' => ['poderes.secretos']],
        ]])->assertSessionHasErrors(["sectors.{$a->id}.name", 'sectors.new_1.name', 'sectors.new_2.permissions.0']);

        $this->assertSame(['A'], Sector::pluck('name')->all());
    }

    // ---- Importação de usuários ------------------------------------------

    public function test_user_import_requires_a_registered_sector_and_explains_old_profiles(): void
    {
        $admin = User::factory()->admin()->create();
        $csv = "nome;email;setor;perfil\nAna;ana@empresa.test;Inexistente;\nBia;bia@empresa.test;;Técnico\n";

        $this->actingAs($admin)->post('/admin/usuarios/importar', ['file' => UploadedFile::fake()->createWithContent('u.csv', $csv)])
            ->assertSessionHas('import', fn ($r) => str_contains($r['errors'][2][0], 'não está cadastrado')
                && str_contains($r['errors'][3][0], 'não existe mais'));

        $this->assertSame(1, User::count());
    }
}
