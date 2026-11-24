<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Sector;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Superadministrador (TI) x administrador (diretoria): o administrador gerencia usuários e setores,
 * mas cofre, auditoria e configurações de atendimento são só do superadministrador.
 */
class SuperAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_has_everything_except_the_superadmin_areas(): void
    {
        $admin = User::factory()->admin()->create();
        $super = User::factory()->superAdmin()->create();

        foreach (Permission::superAdminOnly() as $p) {
            $this->assertFalse($admin->hasPermission($p), $p->value);
            $this->assertTrue($super->hasPermission($p), $p->value);
        }
        $this->assertTrue($admin->hasPermission(Permission::Executive));
        $this->assertTrue($admin->hasPermission(Permission::Inventory));

        $this->actingAs($admin)->get(route('admin.audit.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.categories.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.service-settings.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('phones.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.sectors.index'))->assertOk()->assertSee('só superadministrador');

        $this->actingAs($super)->get(route('admin.audit.index'))->assertOk();
        $this->actingAs($super)->get(route('admin.categories.index'))->assertOk();

        // Menu: auditoria só aparece para o superadministrador
        $this->actingAs($admin)->get(route('dashboard'))->assertDontSee(route('admin.audit.index'), false);
        $this->actingAs($super)->get(route('dashboard'))->assertSee(route('admin.audit.index'), false);
    }

    public function test_only_a_superadmin_creates_or_touches_a_superadmin(): void
    {
        $admin = User::factory()->admin()->create();
        $super = User::factory()->superAdmin()->create();
        $other = User::factory()->superAdmin()->create();

        // Administrador não dá o perfil, não edita nem redefine a verificação de um superadministrador
        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'X', 'email' => 'x@exemplo.test', 'role' => 'superadmin', 'password' => 'Senha-forte-123', 'password_confirmation' => 'Senha-forte-123', 'active' => '1',
        ])->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('users', ['email' => 'x@exemplo.test']);
        $this->actingAs($admin)->get(route('admin.users.edit', $super))->assertForbidden();
        $this->actingAs($admin)->put(route('admin.users.update', $super), ['name' => 'Y', 'email' => $super->email, 'role' => 'usuario', 'active' => '1'])->assertForbidden();
        $this->actingAs($admin)->get(route('admin.users.index'))->assertSee('🔒');
        $this->assertSame(Role::SuperAdmin, $super->fresh()->role);

        // Superadministrador promove e rebaixa
        $this->actingAs($super)->put(route('admin.users.update', $admin), ['name' => $admin->name, 'email' => $admin->email, 'role' => 'superadmin', 'active' => '1'])->assertRedirect();
        $this->assertSame(Role::SuperAdmin, $admin->fresh()->role);
        $this->actingAs($super)->put(route('admin.users.update', $other), ['name' => $other->name, 'email' => $other->email, 'role' => 'admin', 'active' => '1'])->assertRedirect();
        $this->assertSame(Role::Admin, $other->fresh()->role);
    }

    public function test_the_last_superadmin_cannot_be_removed(): void
    {
        $super = User::factory()->superAdmin()->create();
        $second = User::factory()->superAdmin()->create(['active' => false]);

        // O único ativo não pode ser rebaixado (nem por outro, nem por ele mesmo)
        $this->actingAs($super)->put(route('admin.users.update', $super), ['name' => $super->name, 'email' => $super->email, 'role' => 'admin', 'active' => '1'])
            ->assertSessionHasErrors('role');
        $this->assertSame(Role::SuperAdmin, $super->fresh()->role);
        $this->assertSame(Role::SuperAdmin, $second->fresh()->role);
    }

    public function test_admin_cannot_grant_or_remove_phones_on_a_sector(): void
    {
        $admin = User::factory()->admin()->create();
        $it = Sector::factory()->withPermissions([Permission::TicketsAttend, Permission::Phones])->create(['name' => 'TI']);
        $hr = Sector::factory()->withPermissions([Permission::TicketsOpen])->create(['name' => 'RH']);

        $this->actingAs($admin)->put(route('admin.sectors.save'), ['sectors' => [
            $it->id => ['name' => 'TI', 'permissions' => ['chamados.atender']],                 // tentou tirar os celulares
            $hr->id => ['name' => 'RH', 'permissions' => ['chamados.abrir', 'celulares']],          // tentou dar os celulares
        ]])->assertRedirect();

        $this->assertContains(Permission::Phones, $it->fresh()->permissionList());
        $this->assertNotContains(Permission::Phones, $hr->fresh()->permissionList());

        // O superadministrador pode
        $super = User::factory()->superAdmin()->create();
        $this->actingAs($super)->put(route('admin.sectors.save'), ['sectors' => [
            $it->id => ['name' => 'TI', 'permissions' => ['chamados.atender']],
            $hr->id => ['name' => 'RH', 'permissions' => ['chamados.abrir', 'celulares']],
        ]]);
        $this->assertNotContains(Permission::Phones, $it->fresh()->permissionList());
        $this->assertContains(Permission::Phones, $hr->fresh()->permissionList());
    }

    public function test_profile_command_changes_only_the_role(): void
    {
        $user = User::factory()->admin()->create(['email' => 'ti@exemplo.test']);
        $hash = $user->password;

        $this->artisan('usuarios:perfil', ['email' => 'ti@exemplo.test', 'perfil' => 'superadmin'])->assertSuccessful();
        $this->assertSame(Role::SuperAdmin, $user->fresh()->role);
        $this->assertSame($hash, $user->fresh()->password);
        $this->artisan('usuarios:perfil', ['email' => 'nao@existe.test', 'perfil' => 'admin'])->assertFailed();
    }
}
