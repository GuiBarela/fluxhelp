<?php

namespace App\Enums;

/**
 * Perfil da conta. O que cada pessoa acessa vem do SETOR dela (Admin → Setores);
 * o Administrador tem acesso a tudo e é o único que gerencia usuários e setores.
 */
enum Role: string
{
    case Usuario = 'usuario';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Usuario => 'Usuário',
            self::Admin => 'Administrador',
        };
    }
}
