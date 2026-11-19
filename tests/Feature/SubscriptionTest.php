<?php

namespace Tests\Feature;

use App\Models\Sector;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class SubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private const PAY = 'https://sandbox.asaas.com/i/abc123';

    private function subscription(array $options): void
    {
        $this->artisan('helpdesk:assinatura', $options)->assertSuccessful();
    }

    public function test_without_subscription_everything_works_without_banner(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/painel')->assertOk()
            ->assertDontSee('Pagamento pendente')->assertDontSee('somente leitura');
        $this->assertNull(Subscription::technicianLimit());
    }

    public function test_trial_and_pending_banners_are_shown_only_to_admins(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $this->subscription(['--situacao' => 'teste', '--teste-ate' => '2026-12-03']);
        $this->actingAs($admin)->get('/painel')->assertSee('Teste grátis até 03/12/2026');
        $this->actingAs($user)->get('/painel')->assertDontSee('Teste grátis');

        $this->subscription(['--situacao' => 'pendente', '--vencimento' => '2026-12-05', '--link-pagamento' => self::PAY]);
        $this->actingAs($admin)->get('/painel')->assertSee('Pagamento pendente desde 05/12/2026')->assertSee(self::PAY, false);
        $this->actingAs($user)->get('/painel')->assertDontSee('Pagamento pendente')->assertDontSee(self::PAY, false);

        // Pendente ainda deixa trabalhar
        $this->actingAs($user)->post('/chamados', [])->assertSessionHasErrors();
    }

    public function test_read_only_allows_reading_and_login_but_refuses_changes(): void
    {
        $user = User::factory()->create(['email' => 'maria@acme.test']);
        $this->subscription(['--situacao' => 'leitura']);

        $this->actingAs($user)->get('/painel')->assertOk()->assertSee('somente leitura')->assertSee('Fale com o administrador');
        $this->actingAs($user)->from('/chamados/novo')->post('/chamados', ['title' => 'Impressora', 'description' => 'Não imprime'])
            ->assertRedirect('/chamados/novo')
            ->assertSessionHas('error', fn (string $message) => str_contains($message, 'somente leitura'));
        $this->assertSame(0, Ticket::count());

        $this->post('/logout');
        $this->post('/login', ['email' => 'maria@acme.test', 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_blocked_shows_suspension_page_with_payment_link_only_for_admins(): void
    {
        $admin = User::factory()->admin()->create();
        $this->subscription(['--situacao' => 'bloqueada', '--link-pagamento' => self::PAY]);

        $this->get('/login')->assertStatus(402)->assertSee('Acesso suspenso')->assertDontSee(self::PAY, false);
        $this->actingAs(User::factory()->create())->get('/painel')->assertStatus(402)->assertSee('Fale com o administrador');
        $this->actingAs($admin)->get('/chamados')->assertStatus(402)->assertSee(self::PAY, false);
        $this->actingAs($admin)->post('/logout')->assertRedirect();
        $this->get('/saude')->assertJsonStructure(['status', 'verificacoes']);

        // Pagou: volta tudo, sem perder nada
        $this->subscription(['--situacao' => 'ativa', '--vencimento' => 'nenhum', '--link-pagamento' => 'nenhum']);
        $this->actingAs($admin)->get('/painel')->assertOk();
    }

    public function test_technician_limit_blocks_new_technicians_only(): void
    {
        $admin = User::factory()->admin()->create();  // administrador conta como técnico
        $ana = User::factory()->tecnico()->create();
        $it = $ana->sector;
        $this->subscription(['--tecnicos' => '2']);

        $form = ['email' => 'novo@acme.test', 'role' => 'usuario', 'password' => 'SenhaForte123!', 'password_confirmation' => 'SenhaForte123!', 'active' => '1'];

        $this->actingAs($admin)->post('/admin/usuarios', array_merge($form, ['name' => 'Novo Técnico', 'sector_id' => $it->id]))
            ->assertSessionHasErrors(['role' => 'O plano permite até 2 técnicos (pessoas que atendem chamados, incluindo administradores) e esta alteração deixaria 3. Nada foi salvo. Para ter mais técnicos, fale com o suporte para trocar de plano.']);
        $this->assertDatabaseMissing('users', ['email' => 'novo@acme.test']);

        // Quem não atende chamados entra normalmente
        $this->actingAs($admin)->post('/admin/usuarios', array_merge($form, ['name' => 'Novo Usuário', 'email' => 'usuario@acme.test', 'sector_id' => null]))->assertSessionHasNoErrors();

        // Importar planilha também respeita o limite
        $csv = UploadedFile::fake()->createWithContent('u.csv', "nome;email;perfil\nPaula;paula@acme.test;Administrador\n");
        $this->actingAs($admin)->post('/admin/usuarios/importar', ['file' => $csv])->assertSessionHasErrors('file');
        $this->assertDatabaseMissing('users', ['email' => 'paula@acme.test']);

        // Plano rebaixado com gente a mais: os atuais continuam e podem ser editados
        $this->subscription(['--tecnicos' => '1']);
        $this->actingAs($admin)->put("/admin/usuarios/{$ana->id}", ['name' => 'Ana Souza', 'email' => $ana->email, 'role' => 'usuario', 'sector_id' => $it->id, 'active' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Ana Souza', $ana->fresh()->name);

        // Sem limite: libera
        $this->subscription(['--tecnicos' => '0']);
        $this->assertNull(Subscription::technicianLimit());
        $this->actingAs($admin)->post('/admin/usuarios', array_merge($form, ['name' => 'Novo Técnico', 'email' => 'tec@acme.test', 'sector_id' => $it->id]))->assertSessionHasNoErrors();
        $this->assertSame(3, Subscription::technicianCount());
    }

    public function test_technician_limit_also_applies_when_a_sector_starts_attending_tickets(): void
    {
        $admin = User::factory()->admin()->create();
        $financeiro = Sector::factory()->withPermissions()->create(['name' => 'Financeiro']);
        User::factory()->create(['sector_id' => $financeiro->id]);
        $this->subscription(['--tecnicos' => '1']);

        $this->actingAs($admin)->put('/admin/setores', ['sectors' => [
            $financeiro->id => ['name' => 'Financeiro', 'permissions' => ['chamados.abrir', 'chamados.atender']],
        ]])->assertSessionHasErrors('tecnicos');

        $this->assertSame(1, Subscription::technicianCount());
    }

    public function test_command_validates_options(): void
    {
        $this->artisan('helpdesk:assinatura', ['--situacao' => 'cancelada'])->assertFailed();
        $this->artisan('helpdesk:assinatura', ['--tecnicos' => 'dez'])->assertFailed();
        $this->artisan('helpdesk:assinatura', ['--vencimento' => '05/12/2026'])->assertFailed();
        $this->artisan('helpdesk:assinatura', ['--link-pagamento' => 'http://inseguro.test'])->assertFailed();
        $this->assertNull(Setting::get(Subscription::STATUS_KEY));

        $this->artisan('helpdesk:assinatura', ['--situacao' => 'Pendente', '--plano' => 'Equipe', '--tecnicos' => '10'])
            ->expectsOutputToContain('Pagamento pendente · plano Equipe · técnicos 0 de 10')
            ->assertSuccessful();
        $this->assertSame(Sector::count(), 0);
    }
}
