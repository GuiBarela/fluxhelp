<?php

namespace App\Http\Middleware;

use App\Support\EmailAddress;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Todo campo de formulário chamado "email" ou terminado em "_email" (ex.: recovery_email) chega
 * normalizado: sem acento, sem o formato "xn--" que o navegador gera e em minúsculas.
 * (Na tela de login o e-mail também passa por aqui, então "Spsgestão" continua entrando.)
 */
class NormalizeEmailInputs
{
    public function handle(Request $request, Closure $next): Response
    {
        $changes = [];
        foreach ($request->all() as $key => $value) {
            if (is_string($value) && ($key === 'email' || str_ends_with((string) $key, '_email'))) {
                $changes[$key] = EmailAddress::normalize($value);
            }
        }

        if ($changes) {
            $request->merge($changes);
        }

        return $next($request);
    }
}
