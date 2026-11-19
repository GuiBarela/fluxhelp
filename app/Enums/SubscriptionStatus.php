<?php

namespace App\Enums;

/**
 * Situação da assinatura do cliente, definida pelo painel central de cobrança
 * (php artisan helpdesk:assinatura --situacao=...). Sem nada definido, vale "Ativa".
 */
enum SubscriptionStatus: string
{
    case Ativa = 'ativa';
    case Teste = 'teste';
    case Pendente = 'pendente';
    case Leitura = 'leitura';
    case Bloqueada = 'bloqueada';

    public function label(): string
    {
        return match ($this) {
            self::Ativa => 'Ativa',
            self::Teste => 'Teste grátis',
            self::Pendente => 'Pagamento pendente',
            self::Leitura => 'Somente leitura',
            self::Bloqueada => 'Bloqueada',
        };
    }

    /** Usuários podem criar e alterar dados (chamados, cadastros...). */
    public function allowsChanges(): bool
    {
        return ! in_array($this, [self::Leitura, self::Bloqueada], true);
    }
}
