<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cofre: exige verificação em duas etapas. Quem ainda não configurou é levado ao perfil;
 * quem configurou digita o código do aplicativo a cada 15 min de uso (como o antigo
 * "confirmar senha", mas com algo que só a pessoa tem: o celular).
 */
class RequireVaultTwoFactor
{
    public const SESSION_KEY = 'vault.two_factor_at';

    public const TIMEOUT = 900;

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user->hasTwoFactor()) {
            return redirect()->to(route('profile.edit').'#duas-etapas')
                ->with('error', 'O cofre exige a verificação em duas etapas. Configure abaixo para continuar.');
        }

        $verifiedAt = (int) $request->session()->get(self::SESSION_KEY, 0);
        if (time() - $verifiedAt > self::TIMEOUT) {
            if ($request->isMethod('GET') && ! $request->expectsJson()) {
                $request->session()->put('url.intended', $request->fullUrl());
            }

            return $request->expectsJson()
                ? response()->json(['message' => 'Confirme o código do aplicativo autenticador.'], 423)
                : redirect()->route('vault.two-factor');
        }

        return $next($request);
    }
}
