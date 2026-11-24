<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Uso nas rotas: ->middleware('role:admin') (administrador ou superadministrador)
 * ou ->middleware('role:superadmin') (só superadministrador).
 */
class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        // "admin" inclui o superadministrador (ele pode tudo o que o administrador pode).
        if (in_array('admin', $roles, true)) {
            $roles[] = 'superadmin';
        }

        abort_unless(
            $request->user() && in_array($request->user()->role->value, $roles, true),
            403,
            'Você não tem permissão para acessar esta área.'
        );

        return $next($request);
    }
}
