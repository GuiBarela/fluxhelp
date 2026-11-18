<?php

namespace App\Http\Controllers;

use App\Http\Middleware\RequireVaultTwoFactor;
use App\Models\User;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Verificação em duas etapas: configurar no perfil e confirmar o código para abrir o cofre.
 */
class TwoFactorController extends Controller
{
    /** Gera uma chave nova (ainda não confirmada) para a pessoa cadastrar no aplicativo. */
    public function enable(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->hasTwoFactor(), 409);

        $user->forceFill([
            'two_factor_secret' => Totp::generateSecret(),
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();

        return redirect()->to(route('profile.edit').'#duas-etapas');
    }

    /** Primeiro código digitado: prova que o aplicativo foi configurado certo. */
    public function confirm(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string']]);
        $user = $request->user();
        abort_if($user->two_factor_secret === null || $user->hasTwoFactor(), 409);

        $this->attempt($request, $user, 'confirm_code');

        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        $request->session()->put(RequireVaultTwoFactor::SESSION_KEY, time());

        return redirect()->to(route('profile.edit').'#duas-etapas')->with('status', 'Verificação em duas etapas ativada.');
    }

    /** Desligar pede a senha atual e um código válido. */
    public function disable(Request $request): RedirectResponse
    {
        $request->validateWithBag('twoFactorDisable', [
            'current_password' => ['required', 'current_password'],
            'code' => ['required', 'string'],
        ]);
        $user = $request->user();

        $this->attempt($request, $user, 'code', 'twoFactorDisable');

        $user->disableTwoFactor();
        $request->session()->forget(RequireVaultTwoFactor::SESSION_KEY);

        return redirect()->to(route('profile.edit').'#duas-etapas')->with('status', 'Verificação em duas etapas desativada.');
    }

    /** Desiste de uma configuração que ainda não foi confirmada. */
    public function cancel(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! $user->hasTwoFactor()) {
            $user->disableTwoFactor();
        }

        return redirect()->to(route('profile.edit').'#duas-etapas');
    }

    public function challenge(): View
    {
        return view('vault.two-factor');
    }

    public function verify(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string']]);
        $user = $request->user();
        abort_unless($user->hasTwoFactor(), 409);

        $this->attempt($request, $user, 'code');

        $request->session()->regenerate();
        $request->session()->put(RequireVaultTwoFactor::SESSION_KEY, time());

        return redirect()->intended(route('vault.index'));
    }

    /** Confere o código com limite de 5 tentativas por minuto por pessoa. */
    private function attempt(Request $request, User $user, string $field, string $bag = 'default'): void
    {
        $key = "two-factor:{$user->id}";

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                $field => 'Muitas tentativas. Aguarde '.RateLimiter::availableIn($key).' segundos.',
            ])->errorBag($bag);
        }

        if (! $user->verifyTwoFactorCode((string) $request->input('code'))) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages([$field => 'Código inválido ou já usado. Confira o aplicativo e tente de novo.'])->errorBag($bag);
        }

        RateLimiter::clear($key);
    }
}
