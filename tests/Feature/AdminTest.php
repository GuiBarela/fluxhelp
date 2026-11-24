<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Category;
use App\Models\Sector;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_admins_cannot_access_admin_area(): void
    {
        foreach ([User::factory()->create(), User::factory()->tecnico()->create()] as $u) {
            $this->actingAs($u)->get('/admin/usuarios')->assertForbidden();
            $this->actingAs($u)->get('/admin/categorias')->assertForbidden();
        }
    }

    public function test_admin_can_create_and_edit_users(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $ti = Sector::factory()->it()->create();

        $this->actingAs($admin)->post('/admin/usuarios', [
            'name' => 'Novo Técnico',
            'email' => 'novo@empresa.test',
            'role' => 'usuario',
            'sector_id' => $ti->id,
            'active' => '1',
            'password' => 'senha-forte-123',
            'password_confirmation' => 'senha-forte-123',
        ])->assertRedirect('/admin/usuarios');

        $user = User::where('email', 'novo@empresa.test')->firstOrFail();
        $this->assertSame(Role::Usuario, $user->role);
        $this->assertTrue($user->isStaff()); // o setor TI atende chamados

        $this->actingAs($admin)->put("/admin/usuarios/{$user->id}", [
            'name' => 'Novo Técnico',
            'email' => 'novo@empresa.test',
            'role' => 'usuario',
            'sector_id' => $ti->id,
            'active' => '0',
        ])->assertRedirect();

        $this->assertFalse($user->fresh()->active);
    }

    public function test_admin_cannot_demote_or_deactivate_self(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->put("/admin/usuarios/{$admin->id}", [
            'name' => $admin->name,
            'email' => $admin->email,
            'role' => 'usuario',
            'active' => '1',
        ])->assertSessionHasErrors('role');

        $this->assertSame(Role::Admin, $admin->fresh()->role);
    }

    public function test_inactive_user_cannot_login_and_is_logged_out(): void
    {
        $user = User::factory()->inactive()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($user)->get('/painel')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_admin_manages_categories(): void
    {
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)->post('/admin/categorias', ['name' => 'Telefonia'])->assertRedirect();
        $category = Category::where('name', 'Telefonia')->firstOrFail();

        $this->actingAs($admin)->put('/admin/categorias', ['categories' => [
            $category->id => ['name' => 'Telefonia', 'active' => '0', 'assignment_mode' => 'manual'],
        ]])->assertSessionHas('status', '1 categoria(s) atualizada(s).');
        $this->assertFalse($category->fresh()->active);

        // Categoria inativa não pode ser usada em novos chamados.
        $this->actingAs($admin)->post('/chamados', [
            'title' => 'x', 'description' => 'y', 'priority' => 'baixa', 'category_id' => $category->id,
        ])->assertSessionHasErrors('category_id');
    }

    public function test_category_row_errors_show_under_the_field(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $category = Category::factory()->create(['name' => 'Impressora']);

        $this->actingAs($admin)->from('/admin/categorias')->followingRedirects()
            ->put('/admin/categorias', ['categories' => [
                $category->id => ['name' => '', 'active' => '1', 'assignment_mode' => 'manual'],
            ]])
            ->assertSee('O campo nome da categoria é obrigatório.')
            ->assertDontSee('class="mt-1" />', false); // código do componente vazando como texto
    }
}
