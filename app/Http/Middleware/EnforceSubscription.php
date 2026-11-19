<?php

namespace App\Http\Middleware;

use App\Enums\SubscriptionStatus;
use App\Support\Subscription;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Aplica a situação da assinatura: "somente leitura" recusa gravações e "bloqueada" mostra a tela de suspensão.
 * Entrar, sair e redefinir a senha continuam funcionando (menos na bloqueada, em que só sair funciona).
 */
class EnforceSubscription
{
    /** Caminhos que gravam algo, mas precisam funcionar em somente leitura: entrar, sair e redefinir a senha. */
    private const READ_ONLY_ALLOWED = ['login', 'logout', 'forgot-password', 'reset-password', 'saude'];

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $status = Subscription::status();

        if ($status === SubscriptionStatus::Ativa || $status === SubscriptionStatus::Teste) {
            return $next($request);
        }

        if ($status === SubscriptionStatus::Bloqueada && ! $request->is('logout', 'saude')) {
            return response()->view('subscription.blocked', [
                'paymentUrl' => $request->user()?->isAdmin() ? Subscription::paymentUrl() : null,
            ], 402);
        }

        if (! $status->allowsChanges() && ! $request->isMethodSafe() && ! $request->is(...self::READ_ONLY_ALLOWED)) {
            $message = 'O sistema está em modo somente leitura por pendência de pagamento: dá para consultar, mas não criar nem alterar nada.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 402)
                : back()->withInput()->with('error', $message);
        }

        return $next($request);
    }
}
