<?php

namespace Tests\Feature;

use App\Http\Middleware\RequireVaultTwoFactor;
use App\Models\User;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    private function currentCode(string $secret = self::SECRET): string
    {
        return Totp::code($secret, Totp::step());
    }

    public function test_totp_matches_rfc_6238_reference_values(): void
    {
        $this->assertSame('287082', Totp::code(self::SECRET, Totp::step(59)));
        $this->assertSame('005924', Totp::code(self::SECRET, Totp::step(1234567890)));
        $this->assertSame('353130', Totp::code(self::SECRET, Totp::step(20000000000)));
    }

    public function test_user_sets_up_two_factor_from_the_profile(): void
    {
        $user = User::factory()->tecnico()->create();

        $this->actingAs($user)->post(route('two-factor.enable'))->assertRedirect();
        $user->refresh();
        $this->assertNotNull($user->two_factor_secret);
        $this->assertFalse($user->hasTwoFactor());
        $this->actingAs($user)->get(route('profile.edit'))->assertSee(Totp::formatSecret($user->two_factor_secret));

        $this->actingAs($user)->post(route('two-factor.confirm'), ['code' => '000000'])->assertSessionHasErrors('confirm_code');
        $this->assertFalse($user->fresh()->hasTwoFactor());

        $this->actingAs($user)->post(route('two-factor.confirm'), ['code' => $this->currentCode($user->two_factor_secret)])
            ->assertSessionHasNoErrors();
        $this->assertTrue($user->fresh()->hasTwoFactor());
    }

    public function test_secret_is_encrypted_at_rest(): void
    {
        $user = User::factory()->withTwoFactor(self::SECRET)->create();

        $raw = $user->getConnection()->table('users')->where('id', $user->id)->value('two_factor_secret');
        $this->assertNotSame(self::SECRET, $raw);
        $this->assertSame(self::SECRET, $user->fresh()->two_factor_secret);
    }

    public function test_correct_code_opens_the_vault_and_returns_to_the_requested_page(): void
    {
        $tech = User::factory()->tecnico()->withTwoFactor(self::SECRET)->create();

        $this->actingAs($tech)->get('/cofre/historico')->assertRedirect(route('vault.two-factor'));
        $this->actingAs($tech)->post(route('vault.two-factor.verify'), ['code' => $this->currentCode()])
            ->assertRedirect(url('/cofre/historico'))
            ->assertSessionHas(RequireVaultTwoFactor::SESSION_KEY);
    }

    public function test_a_code_cannot_be_used_twice(): void
    {
        $tech = User::factory()->tecnico()->withTwoFactor(self::SECRET)->create();
        $code = $this->currentCode();

        $this->actingAs($tech)->post(route('vault.two-factor.verify'), ['code' => $code])->assertSessionHasNoErrors();
        $this->flushSession();
        $this->actingAs($tech)->post(route('vault.two-factor.verify'), ['code' => $code])->assertSessionHasErrors('code');
    }

    public function test_wrong_codes_are_rate_limited(): void
    {
        $this->freezeTime(); // a mensagem cita os segundos restantes
        $tech = User::factory()->tecnico()->withTwoFactor(self::SECRET)->create();

        foreach (range(1, 5) as $_) {
            $this->actingAs($tech)->post(route('vault.two-factor.verify'), ['code' => '111111']);
        }

        $this->actingAs($tech)->post(route('vault.two-factor.verify'), ['code' => $this->currentCode()])
            ->assertSessionHasErrors(['code' => 'Muitas tentativas. Aguarde 60 segundos.']);
    }

    public function test_disabling_requires_password_and_code(): void
    {
        $user = User::factory()->withTwoFactor(self::SECRET)->create();

        $this->actingAs($user)->delete(route('two-factor.disable'), ['current_password' => 'errada', 'code' => $this->currentCode()])
            ->assertSessionHasErrorsIn('twoFactorDisable', 'current_password');
        $this->assertTrue($user->fresh()->hasTwoFactor());

        $this->actingAs($user)->delete(route('two-factor.disable'), ['current_password' => 'password', 'code' => $this->currentCode()])
            ->assertSessionHasNoErrors();
        $this->assertFalse($user->fresh()->hasTwoFactor());
    }

    public function test_admin_can_reset_someone_elses_two_factor(): void
    {
        $tech = User::factory()->tecnico()->withTwoFactor()->create();

        $this->actingAs(User::factory()->tecnico()->create())->delete(route('admin.users.two-factor.reset', $tech))->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->delete(route('admin.users.two-factor.reset', $tech))->assertRedirect();

        $this->assertNull($tech->fresh()->two_factor_secret);
    }
}
