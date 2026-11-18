<?php

namespace Tests\Feature;

use App\Http\Middleware\RequireVaultTwoFactor;
use App\Models\EmailAccount;
use App\Models\User;
use App\Models\VaultLog;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VaultTest extends TestCase
{
    use RefreshDatabase;

    /** Simula o código do autenticador já confirmado (middleware vault.2fa). */
    private function asConfirmed(User $user): static
    {
        $user->forceFill(['two_factor_secret' => Totp::generateSecret(), 'two_factor_confirmed_at' => now()])->save();

        return $this->actingAs($user)->withSession([RequireVaultTwoFactor::SESSION_KEY => time()]);
    }

    public function test_non_it_users_are_blocked(): void
    {
        $account = EmailAccount::factory()->create();

        foreach ([User::factory()->create(), User::factory()->rh()->create()] as $u) {
            $this->asConfirmed($u)->get('/cofre')->assertForbidden();
            $this->asConfirmed($u)->postJson("/cofre/{$account->id}/revelar")->assertForbidden();
        }
    }

    public function test_vault_requires_two_factor_setup(): void
    {
        $tech = User::factory()->tecnico()->create();

        $this->actingAs($tech)->get('/cofre')
            ->assertRedirect(route('profile.edit').'#duas-etapas')
            ->assertSessionHas('error');
    }

    public function test_vault_asks_for_the_code_every_fifteen_minutes(): void
    {
        $tech = User::factory()->tecnico()->withTwoFactor()->create();
        $account = EmailAccount::factory()->create();

        $this->actingAs($tech)->get('/cofre')->assertRedirect(route('vault.two-factor'));
        $this->actingAs($tech)->postJson("/cofre/{$account->id}/revelar")->assertStatus(423);

        $this->actingAs($tech)->withSession([RequireVaultTwoFactor::SESSION_KEY => time() - 901])
            ->get('/cofre')->assertRedirect(route('vault.two-factor'));
        $this->actingAs($tech)->withSession([RequireVaultTwoFactor::SESSION_KEY => time() - 60])
            ->get('/cofre')->assertOk();
    }

    public function test_passwords_are_encrypted_and_never_in_listing_html(): void
    {
        $tech = User::factory()->tecnico()->create();
        $account = EmailAccount::factory()->create(['password' => 'Segredo#2026']);

        $raw = DB::table('email_accounts')->where('id', $account->id)->value('password');
        $this->assertNotSame('Segredo#2026', $raw);
        $this->assertStringNotContainsString('Segredo', $raw);
        $this->assertArrayNotHasKey('password', $account->toArray());

        $this->asConfirmed($tech)->get('/cofre')->assertOk()
            ->assertSee($account->email)
            ->assertDontSee('Segredo#2026');

        $this->asConfirmed($tech)->get("/cofre/{$account->id}/editar")->assertOk()->assertDontSee('Segredo#2026');
    }

    public function test_reveal_returns_password_and_is_audited(): void
    {
        $tech = User::factory()->tecnico()->create();
        $account = EmailAccount::factory()->create(['password' => 'Segredo#2026']);

        $this->asConfirmed($tech)->postJson("/cofre/{$account->id}/revelar")
            ->assertOk()
            ->assertJson(['password' => 'Segredo#2026'])
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private');

        $this->assertDatabaseHas('vault_logs', [
            'user_id' => $tech->id, 'email_account_id' => $account->id, 'action' => 'visualizou',
        ]);
    }

    public function test_create_update_delete_are_audited_and_blank_password_keeps_current(): void
    {
        $tech = User::factory()->tecnico()->create();

        $this->asConfirmed($tech)->post('/cofre', [
            'email' => 'joao@empresa.test', 'password' => 'Primeira#1',
        ])->assertRedirect('/cofre');

        $account = EmailAccount::firstOrFail();
        $this->assertSame('Primeira#1', $account->password);

        $this->asConfirmed($tech)->put("/cofre/{$account->id}", ['email' => 'joao@empresa.test', 'password' => '']);
        $this->assertSame('Primeira#1', $account->fresh()->password);

        $this->asConfirmed($tech)->put("/cofre/{$account->id}", ['email' => 'joao@empresa.test', 'password' => 'Segunda#2']);
        $this->assertSame('Segunda#2', $account->fresh()->password);

        $this->asConfirmed($tech)->delete("/cofre/{$account->id}")->assertRedirect('/cofre');
        $this->assertModelMissing($account);

        $this->assertSame(['criou', 'alterou', 'alterou', 'excluiu'], VaultLog::orderBy('id')->pluck('action')->all());
        // O log de exclusão continua mostrando qual conta era.
        $this->assertSame('joao@empresa.test', VaultLog::where('action', 'excluiu')->value('email'));

        $this->asConfirmed($tech)->get('/cofre/historico')->assertOk()->assertSee('joao@empresa.test');
    }
}
