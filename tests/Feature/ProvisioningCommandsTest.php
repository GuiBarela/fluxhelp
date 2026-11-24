<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProvisioningCommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_with_link_creates_admin_who_can_set_password_from_link(): void
    {
        $exitCode = Artisan::call('helpdesk:admin', ['--nome' => 'Paula Reis', '--email' => 'paula@empresa.test', '--link' => true]);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $user = User::where('email', 'paula@empresa.test')->firstOrFail();
        $this->assertSame(Role::SuperAdmin, $user->role);
        $this->assertTrue($user->active);

        $this->assertMatchesRegularExpression('#/reset-password/(\w+)\?email=paula%40empresa.test#', $output);
        preg_match('#/reset-password/(\w+)\?#', $output, $match);

        $this->post('/reset-password', [
            'token' => $match[1],
            'email' => 'paula@empresa.test',
            'password' => 'senha-forte-123',
            'password_confirmation' => 'senha-forte-123',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('senha-forte-123', $user->fresh()->password));
    }

    public function test_admin_with_link_promotes_existing_user_and_keeps_password(): void
    {
        $user = User::factory()->create(['email' => 'joao@empresa.test', 'password' => 'senha-antiga-1', 'active' => false]);

        $this->artisan('helpdesk:admin', ['--nome' => 'João Lima', '--email' => 'joao@empresa.test', '--link' => true])
            ->assertSuccessful();

        $user->refresh();
        $this->assertSame(Role::SuperAdmin, $user->role);
        $this->assertTrue($user->active);
        $this->assertSame('João Lima', $user->name);
        $this->assertTrue(Hash::check('senha-antiga-1', $user->password));
        $this->assertSame(1, User::count());
    }

    public function test_admin_without_link_asks_for_password(): void
    {
        $this->artisan('helpdesk:admin', ['--nome' => 'Ana', '--email' => 'ana@empresa.test'])
            ->expectsQuestion('Senha (mín. 8 caracteres)', 'senha-forte-123')
            ->assertSuccessful();

        $this->assertTrue(Hash::check('senha-forte-123', User::where('email', 'ana@empresa.test')->firstOrFail()->password));
    }

    public function test_admin_rejects_invalid_email(): void
    {
        $this->artisan('helpdesk:admin', ['--nome' => 'Ana', '--email' => 'nao-e-email', '--link' => true])
            ->assertFailed();

        $this->assertSame(0, User::count());
    }

    public function test_brand_command_sets_name_company_and_color(): void
    {
        $this->artisan('helpdesk:marca', ['--produto' => 'Central de TI', '--empresa' => 'Acme Ltda', '--cor' => '#0F766E'])
            ->assertSuccessful();

        $this->assertSame('Central de TI', Brand::name());
        $this->assertSame('Acme Ltda', Brand::company());
        $this->assertSame('#0f766e', Brand::color());

        // Só a opção informada muda
        $this->artisan('helpdesk:marca', ['--empresa' => 'Acme S.A.'])->assertSuccessful();
        $this->assertSame('Central de TI', Brand::name());
        $this->assertSame('Acme S.A.', Brand::company());
    }

    public function test_brand_command_rejects_invalid_color_and_empty_call(): void
    {
        $this->artisan('helpdesk:marca', ['--empresa' => 'Acme', '--cor' => 'laranja'])->assertFailed();
        $this->artisan('helpdesk:marca')->assertFailed();

        $this->assertNull(Setting::get('marca.empresa'));
    }

    public function test_credit_link_shows_by_default_and_command_hides_it(): void
    {
        config(['helpdesk.credit.url' => 'https://fluxhelp.com.br', 'helpdesk.credit.name' => 'Fluxhelp']);
        $user = User::factory()->create();

        $this->get('/login')->assertSee('Feito com Fluxhelp')->assertSee('https://fluxhelp.com.br?utm_source=sistema', false);
        $this->actingAs($user)->get('/painel')->assertSee('Feito com Fluxhelp');

        $this->artisan('helpdesk:marca', ['--credito' => 'não'])->assertSuccessful();
        $this->assertFalse(Brand::showsCredit());
        $this->actingAs($user)->get('/painel')->assertDontSee('Feito com Fluxhelp');

        $this->artisan('helpdesk:marca', ['--credito' => 'talvez'])->assertFailed();
        $this->artisan('helpdesk:marca', ['--credito' => 'sim'])->assertSuccessful();
        $this->assertTrue(Brand::showsCredit());
    }
}
